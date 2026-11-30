<?php

namespace App\Modules\PartnerCouriers;

use App\Modules\Dispatch\DispatchService;
use App\Modules\Marketplace\AgreementService;
use App\Modules\Marketplace\OrderFromAgreement;
use App\Modules\Partner\RouteEstimator;
use App\Modules\Partner\ShipmentEvents;
use App\Modules\Payments\Escrow\EscrowService;
use App\Modules\Payments\PaymentService;
use App\Modules\Pricing\NoPricingPlan;
use App\Modules\Pricing\QuoteService;
use App\Modules\Tracking\TrackingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A merchant's store asks for deliveries over the partner API (courier choice, status, live tracking, replies).
 * Lives in its own module so it adds to the platform without replacing app/Modules/Partner files.
 *
 *   options   CourierOptionsService lists every eligible provider × service with a price (one stored quote each)
 *   create    books the option the merchant's customer chose (re-priced; refused above max_price),
 *             or, without an option, the cheapest eligible provider. Safe to retry: external_order_id is the
 *             idempotency key, guarded by a Postgres advisory lock and a unique index.
 *   status    / tracking / reply   for the merchant's order page, live map and "I'm ready" messages
 */
class CourierDeliveryService
{
    /** Platform shipment status → the public delivery_status merchants see (stable vocabulary). */
    public const PUBLIC_STATUS = [
        'created' => 'awaiting_dispatch',
        'awaiting_dropoff' => 'awaiting_dispatch',
        'awaiting_dispatch' => 'awaiting_dispatch',
        'offered' => 'offered',
        'assigned' => 'assigned',
        'heading_to_pickup' => 'heading_to_pickup',
        'at_pickup' => 'heading_to_pickup',
        'picked_up' => 'in_transit',
        'in_transit' => 'in_transit',
        'at_dropoff' => 'in_transit',
        'delivered' => 'delivered',
        'failed_attempt' => 'failed_attempt',
        'cancelled' => 'cancelled',
        'returned' => 'returned',
    ];

    /** Messages a recipient can send the rider from the merchant's app. */
    public const REPLIES = [
        'ready' => "I'm ready",
        'call_on_arrival' => 'Call me when you arrive',
        'running_late' => "I'm a few minutes away, please wait",
        'leave_with_security' => 'Leave it with security / reception',
    ];

    private const LIVE_STATUSES = ['assigned', 'heading_to_pickup', 'at_pickup', 'picked_up', 'in_transit', 'at_dropoff'];

    public function __construct(
        private QuoteService $quotes,
        private RouteEstimator $routes,
        private AgreementService $agreements,
        private EscrowService $escrow,
        private OrderFromAgreement $orders,
        private DispatchService $dispatch,
        private PaymentService $payments,
        private CourierOptionsService $courierOptions,
        private TrackingService $tracking,
        private ShipmentEvents $events,
    ) {
    }

    /** Price a delivery with the best eligible provider without committing to anything. */
    public function quote(object $client, array $d): array
    {
        $merchant = $this->merchant($client);
        $route = $this->routes->estimate($d['pickup']['lat'], $d['pickup']['lng'], $d['dropoff']['lat'], $d['dropoff']['lng']);
        $d['city_id'] ??= $this->courierOptions->resolveCity((float) $d['pickup']['lat'], (float) $d['pickup']['lng']);
        $d['service_type_id'] ??= (int) DB::table('service_types')->where('code', 'same_day')->value('id');
        $pref = DB::table('merchant_provider_preferences')->where('merchant_id', $merchant->id)->first();

        $best = null;
        foreach ($this->candidateOperators($merchant, $pref, (int) $d['service_type_id']) as $operatorId) {
            try {
                $q = $this->quotes->quote([
                    'operator_id' => $operatorId, 'service_type_id' => $d['service_type_id'], 'city_id' => $d['city_id'],
                    'vehicle_type_id' => $d['vehicle_type_id'] ?? null, 'weight_g' => $d['weight_g'] ?? 0, 'fragile' => $d['fragile'] ?? false,
                    'declared_value' => $d['declared_value'] ?? 0, 'cod_amount' => $d['cod_amount'] ?? 0,
                    'merchant_id' => $merchant->id, 'is_test' => $client->environment !== 'live',
                ] + $route);
            } catch (NoPricingPlan) {
                continue;
            }
            if ($pref && $pref->max_price !== null && $q['total'] > $pref->max_price) {
                continue;
            }
            if (! $best || $q['total'] < $best['total']) {
                $best = $q + ['operator_id' => $operatorId, 'route' => $route, 'service_type_id' => (int) $d['service_type_id'], 'city_id' => (int) $d['city_id']];
            }
        }
        if (! $best) {
            throw new RuntimeException('No provider can serve this delivery right now.');
        }

        return $best;
    }

    /** Courier choices for the merchant's checkout. */
    public function options(object $client, array $d): array
    {
        $merchant = $this->merchant($client);
        $res = $this->courierOptions->options($client, $merchant, $d);

        return ['marketplace' => $this->marketplace($merchant)] + $res;
    }

    /**
     * Create the delivery. Safe to retry: the same external_order_id always returns the first delivery.
     * With option_id the chosen provider and service are re-priced and booked (refused when above max_price).
     */
    public function create(object $client, array $d): array
    {
        $merchant = $this->merchant($client);
        $owner = DB::table('operator_members')->where('operator_id', $merchant->operator_id)->where('role', 'owner')->value('user_id');
        if (! $owner) {
            throw new RuntimeException('Merchant has no owner account.');
        }
        // A retry of a booked order returns that booking without re-pricing it.
        $known = DB::table('agreements')->where('merchant_id', $merchant->id)
            ->whereRaw("terms->>'external_order_id' = ?", [$d['external_order_id']])->first();
        if ($known) {
            return $this->present($known, null);
        }
        $q = $this->choose($client, $merchant, $d);

        $feePayer = ($d['fee_payer'] ?? 'merchant') === 'receiver' ? 'receiver' : 'merchant';
        $goodsCod = max(0, (int) ($d['cod_amount'] ?? 0));
        // What the rider collects at the door: goods money (pay on delivery) plus the delivery fee when the receiver pays it.
        $collect = $goodsCod + ($feePayer === 'receiver' ? (int) $q['total'] : 0);

        [$agreementId, $existing] = DB::transaction(function () use ($d, $q, $merchant, $owner, $client, $feePayer, $goodsCod, $collect) {
            // One booking per merchant order, even when two retries arrive at the same moment.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["partner:{$merchant->id}:{$d['external_order_id']}"]);
            $dupe = DB::table('agreements')->where('merchant_id', $merchant->id)
                ->whereRaw("terms->>'external_order_id' = ?", [$d['external_order_id']])->value('id');
            if ($dupe) {
                return [(int) $dupe, true];
            }

            $id = $this->agreements->propose($owner, $q['operator_id'], [
                'terms' => [
                    'external_order_id' => $d['external_order_id'], 'pickup' => $d['pickup'], 'dropoff' => $d['dropoff'],
                    'packages' => $d['packages'] ?? [], 'vehicle_type_id' => $d['vehicle_type_id'] ?? null, 'quote_id' => $q['quote_id'],
                    'option_id' => $d['option_id'] ?? null, 'fee_payer' => $feePayer, 'cod_amount' => $goodsCod, 'cod_collect' => $collect,
                    'weight_g' => $d['weight_g'] ?? null, 'fragile' => (bool) ($d['fragile'] ?? false),
                ],
                'price' => $q['total'], 'distance_m' => $q['route']['distance_m'],
                'service_type_id' => $q['service_type_id'], 'city_id' => $q['city_id'],
            ], $owner);
            DB::table('agreements')->where('id', $id)->update(['merchant_id' => $merchant->id, 'is_test' => $client->environment !== 'live']);
            // The merchant's contract with the platform pre-authorises provider terms, so both sides sign now.
            $v = (int) DB::table('agreements')->where('id', $id)->value('terms_version');
            $this->agreements->accept($id, 'customer', $v);
            $this->agreements->accept($id, 'provider', $v);

            return [$id, false];
        });

        if ($existing) {
            return $this->present(DB::table('agreements')->find($agreementId), null);
        }

        if ($merchant->settlement_mode === 'prepaid_wallet') {
            $this->escrow->hold($agreementId, 'wallet', $owner);
            $made = $this->orders->create($agreementId);
            // Cash to collect at the door goes on the shipment before dispatch, so only cash-accepting riders get it.
            DB::table('shipments')->where('id', $made['shipment_id'])->update(array_merge(
                ['status' => 'awaiting_dispatch', 'updated_at' => now()],
                $collect > 0 ? ['requires_cod' => true, 'cod_amount' => $collect] : []
            ));
            if ($collect > 0) {
                DB::table('orders')->where('id', $made['order_id'])->update(['cod_amount' => $collect, 'updated_at' => now()]);
            }
            $this->dispatch->start($made['shipment_id']);

            return $this->present(DB::table('agreements')->find($agreementId), null);
        }

        return $this->present(DB::table('agreements')->find($agreementId), $this->payments->initiateForAgreement($agreementId, $owner)['authorization_url']);
    }

    /** GET /deliveries/{externalOrderId} — where the delivery is now. */
    public function status(object $client, string $externalOrderId): array
    {
        [$agreement, $order, $shipment] = $this->find($client, $externalOrderId);

        return $this->present($agreement, null, $order, $shipment);
    }

    /** GET /deliveries/{externalOrderId}/tracking — the rider on the map, the delivery code and reply options. */
    public function tracking(object $client, string $externalOrderId): array
    {
        [$agreement, $order, $shipment] = $this->find($client, $externalOrderId);
        $base = $this->present($agreement, null, $order, $shipment);
        if (! $shipment) {
            return $base + ['driver' => null, 'stops' => [], 'delivery_code' => null, 'reply' => null, 'can_reply' => false, 'reply_options' => (object) [], 'poll_after_seconds' => 30];
        }

        $token = DB::table('tracking_links')->where('shipment_id', $shipment->id)->where('audience', 'customer')->whereNull('revoked_at')->value('token');
        $snap = $token ? $this->tracking->snapshot($token) : null;
        $stops = $snap['stops'] ?? [];
        $next = collect($stops)->first(fn ($s) => ($s['status'] ?? null) !== 'completed');

        $driver = null;
        if ($snap && $snap['driver']) {
            $d = $snap['driver'];
            $since = $d['seconds_since_update'] !== null ? (int) abs($d['seconds_since_update']) : null;
            $driver = [
                'first_name' => $d['first_name'], 'vehicle' => $d['vehicle'],
                'rating' => $d['rating'] !== null ? round((float) $d['rating'], 1) : null,
                'lat' => $d['lat'], 'lng' => $d['lng'], 'seconds_since_update' => $since,
                'eta' => $d['eta_minutes'] !== null ? [
                    'minutes' => (int) $d['eta_minutes'],
                    'label' => 'About '.(int) $d['eta_minutes'].' min',
                    'to' => $next['type'] ?? null,
                    'stale' => $since !== null && $since > 120,
                ] : null,
            ];
        }

        $last = DB::table('shipment_events')->where('shipment_id', $shipment->id)->where('type', 'customer_reply')->orderByDesc('seq')->first();
        $lastMeta = $last ? (json_decode((string) $last->meta, true) ?: []) : null;
        $canReply = in_array($shipment->status, self::LIVE_STATUSES, true);

        return $base + [
            'driver' => $driver,
            'stops' => array_map(fn ($s) => ['type' => $s['type'], 'lat' => $s['lat'], 'lng' => $s['lng'], 'address' => $s['address'], 'status' => $s['status']], $stops),
            // Given to the rider at the door; the merchant shows it to its customer in their app.
            'delivery_code' => in_array($shipment->status, ['delivered', 'cancelled', 'returned'], true) ? null : $this->tracking->deliveryCode($shipment->public_id),
            'reply' => $lastMeta ? ['reply' => $lastMeta['reply'] ?? null, 'code' => $lastMeta['reply'] ?? null, 'label' => self::REPLIES[$lastMeta['reply'] ?? ''] ?? null, 'note' => $lastMeta['note'] ?? null, 'at' => $last->created_at] : null,
            'can_reply' => $canReply,
            // code => label (a JSON object), as the merchant apps read it.
            'reply_options' => $canReply ? (object) self::REPLIES : (object) [],
            'poll_after_seconds' => (int) ($snap['poll_after_seconds'] ?? 15),
        ];
    }

    /** POST /deliveries/{externalOrderId}/reply — the recipient answers the rider ("I'm ready"). */
    public function reply(object $client, string $externalOrderId, string $reply, ?string $note = null): array
    {
        [, , $shipment] = $this->find($client, $externalOrderId);
        if (! $shipment || ! in_array($shipment->status, self::LIVE_STATUSES, true)) {
            throw new RuntimeException('This delivery is not on its way yet.');
        }
        if (! isset(self::REPLIES[$reply])) {
            throw new RuntimeException('Unknown reply. Use one of: '.implode(', ', array_keys(self::REPLIES)).'.');
        }
        $this->events->record((int) $shipment->id, 'customer_reply', $shipment->status, $shipment->status, 'merchant', (int) $client->merchant_id,
            array_filter(['reply' => $reply, 'note' => $note ? Str::limit(strip_tags($note), 200, '') : null]));

        return ['message' => 'The rider has been told: '.self::REPLIES[$reply].'.'];
    }

    /** The platform currency (the newer PlatformSettings when the server has it). */
    public static function currency(): string
    {
        return class_exists(\App\Modules\Tenancy\PlatformSettings::class) && method_exists(\App\Modules\Tenancy\PlatformSettings::class, 'currency')
            ? (string) \App\Modules\Tenancy\PlatformSettings::currency() : 'NGN';
    }

    // ── Internals ────────────────────────────────────────────────────────────

    /**
     * The quote to book: the chosen option re-priced, the merchant's own team at its own fee, or the cheapest provider.
     *
     * @return array{quote_id: ?int, total: int, operator_id: int, service_type_id: int, city_id: int, route: array}
     */
    private function choose(object $client, object $merchant, array $d): array
    {
        if (($d['provider'] ?? null) === 'own') {
            return $this->ownTeam($client, $merchant, $d);
        }
        if (! empty($d['option_id'])) {
            $r = $this->courierOptions->reprice($client, $merchant, $d['option_id'], $d);
            $total = (int) $r['quote']['total'];
            if (isset($d['max_price']) && $d['max_price'] !== null && $total > (int) $d['max_price']) {
                throw new PriceIncreased($total, (int) $d['max_price']);
            }

            return ['quote_id' => $r['quote']['quote_id'], 'total' => $total, 'operator_id' => $r['operator_id'],
                'service_type_id' => $r['service_type_id'], 'city_id' => $r['city_id'], 'route' => $r['route']];
        }

        $best = $this->quote($client, $d);
        if (isset($d['max_price']) && $d['max_price'] !== null && $best['total'] > (int) $d['max_price']) {
            throw new PriceIncreased((int) $best['total'], (int) $d['max_price']);
        }

        return ['quote_id' => $best['quote_id'], 'total' => (int) $best['total'], 'operator_id' => $best['operator_id'],
            'service_type_id' => $best['service_type_id'], 'city_id' => $best['city_id'], 'route' => $best['route']];
    }

    /** The merchant's own delivery team (its operator on the platform): its price list, or the fee the merchant sends. */
    private function ownTeam(object $client, object $merchant, array $d): array
    {
        $route = $this->routes->estimate($d['pickup']['lat'], $d['pickup']['lng'], $d['dropoff']['lat'], $d['dropoff']['lng']);
        $cityId = (int) ($d['city_id'] ?? $this->courierOptions->resolveCity((float) $d['pickup']['lat'], (float) $d['pickup']['lng']));
        $serviceId = (int) ($d['service_type_id'] ?? DB::table('service_types')->where('code', 'same_day')->value('id'));
        $op = (int) $merchant->operator_id;

        if (isset($d['price']) && $d['price'] !== null) {
            return ['quote_id' => null, 'total' => max(0, (int) $d['price']), 'operator_id' => $op, 'service_type_id' => $serviceId, 'city_id' => $cityId, 'route' => $route];
        }
        try {
            $q = $this->quotes->quote([
                'operator_id' => $op, 'service_type_id' => $serviceId, 'city_id' => $cityId, 'weight_g' => $d['weight_g'] ?? 0,
                'merchant_id' => $merchant->id, 'is_test' => $client->environment !== 'live',
            ] + $route);
        } catch (NoPricingPlan) {
            throw new RuntimeException('Your delivery team has no price list for this service. Send "price" with the booking or add a price list.');
        }

        return ['quote_id' => $q['quote_id'], 'total' => (int) $q['total'], 'operator_id' => $op, 'service_type_id' => $serviceId, 'city_id' => $cityId, 'route' => $route];
    }

    /** @return array{0: object, 1: ?object, 2: ?object} agreement, order, shipment for this merchant order (404 when unknown) */
    private function find(object $client, string $externalOrderId): array
    {
        $agreement = DB::table('agreements')->where('merchant_id', $client->merchant_id)
            ->whereRaw("terms->>'external_order_id' = ?", [$externalOrderId])->orderByDesc('id')->first();
        abort_unless($agreement, 404, 'No delivery with that order id.');
        $order = DB::table('orders')->where('agreement_id', $agreement->id)->first();
        $shipment = $order ? DB::table('shipments')->where('order_id', $order->id)->orderBy('id')->first() : null;

        return [$agreement, $order, $shipment];
    }

    private function present(object $a, ?string $payUrl, ?object $order = null, ?object $shipment = null): array
    {
        $order ??= DB::table('orders')->where('agreement_id', $a->id)->first();
        $shipment ??= $order ? DB::table('shipments')->where('order_id', $order->id)->orderBy('id')->first() : null;
        $track = $shipment ? DB::table('tracking_links')->where('shipment_id', $shipment->id)->where('audience', 'customer')->whereNull('revoked_at')->value('token') : null;
        $op = DB::table('operators')->where('id', $a->provider_operator_id)->first(['id', 'display_name']);
        $terms = json_decode((string) $a->terms, true) ?: [];
        $public = $shipment ? (self::PUBLIC_STATUS[$shipment->status] ?? $shipment->status) : (in_array($a->status, ['cancelled', 'expired'], true) ? 'cancelled' : 'awaiting_payment');

        return [
            'external_order_id' => $terms['external_order_id'] ?? null,
            'agreement' => $a->number, 'status' => $shipment->status ?? $a->status, 'delivery_status' => $public,
            'price' => (int) $a->price, 'currency' => self::currency(),
            'fee_payer' => $terms['fee_payer'] ?? 'merchant', 'cod_collect' => (int) ($terms['cod_collect'] ?? 0),
            'provider' => $op ? ['id' => (int) $op->id, 'name' => $op->display_name] : null,
            'payment_url' => $payUrl, 'order' => $order->order_number ?? null,
            'tracking_code' => $shipment->tracking_code ?? null,
            'tracking_url' => $track ? url("/track/{$track}") : null,
            'eta' => $shipment && $shipment->eta_at ? ['at' => (string) $shipment->eta_at, 'label' => 'By '.\Carbon\Carbon::parse($shipment->eta_at)->timezone(config('app.timezone'))->format('g:i A')] : null,
            'delivered_at' => $shipment->delivered_at ?? null,
        ];
    }

    private function marketplace(object $merchant): array
    {
        $b = DB::table('merchant_branding')->where('merchant_id', $merchant->id)->first();

        return ['name' => $b->marketplace_display_name ?? config('app.name'), 'badge_text' => $b->badge_text ?? null, 'badge_logo' => $b->badge_logo ?? null];
    }

    private function merchant(object $client): object
    {
        $m = $client->merchant_id ? DB::table('merchants')->find($client->merchant_id) : null;
        if (! $m || $m->status !== 'verified') {
            throw new RuntimeException('Merchant is not verified.');
        }

        return $m;
    }

    /** @return int[] */
    private function candidateOperators(object $merchant, ?object $pref, int $serviceTypeId): array
    {
        $exclude = $pref && $pref->exclude_operator_ids ? (json_decode($pref->exclude_operator_ids, true) ?: []) : [];
        $list = $pref && in_array($pref->mode, ['preferred_list', 'contracted'], true) && $pref->preferred_operator_ids ? (json_decode($pref->preferred_operator_ids, true) ?: []) : [];
        if ($list) {
            return array_values(array_diff($list, $exclude));
        }

        return DB::table('operators')->where('status', 'active')->whereIn('type', ['company', 'franchise', 'independent_driver'])
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('pricing_plans')->whereColumn('pricing_plans.operator_id', 'operators.id')
                ->where('pricing_plans.service_type_id', $serviceTypeId)->where('pricing_plans.status', 'active'))
            ->whereNotIn('id', $exclude)->limit(20)->pluck('id')->map(fn ($i) => (int) $i)->all();
    }
}
