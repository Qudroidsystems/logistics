<?php

namespace App\Modules\Booking;

use App\Modules\DropOff\DropOffService;
use App\Modules\Marketplace\AgreementService;
use App\Modules\Partner\RouteEstimator;
use App\Modules\Pricing\NoPricingPlan;
use App\Modules\Pricing\QuoteService;
use App\Modules\Routing\RoutingEngine;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * A price on the spot, without signing in, and a booking at that price (config/booking.php).
 *
 *   quote()  pickup and drop-off, service (same-day, next-day, scheduled), item size, fragile and vehicle -> the price
 *            from the instant provider's price list, with each line explained. Saved as a quote for 10 minutes.
 *   book()   the signed-in customer adds contacts and what is being sent; an agreement at the quoted price is made and
 *            signed on both sides, and the customer goes straight to payment (card, e-Transfer or wallet).
 *
 * Everything after payment (order, dispatch, tracking) is the same as any other booking.
 */
class InstantQuoteService
{
    public const LINE_LABELS = [
        'base' => 'Base fare', 'per_km' => 'Distance', 'per_minute' => 'Time', 'per_kg' => 'Weight', 'per_stop' => 'Extra stops',
        'waiting' => 'Waiting', 'fragile' => 'Fragile handling', 'insurance' => 'Insurance', 'cod_fee' => 'Cash collection',
        'remote_area' => 'Outside the main area', 'night' => 'Night', 'peak_hour' => 'Busy hours', 'weekend' => 'Weekend',
        'rush' => 'Rush', 'fuel_surcharge' => 'Fuel surcharge', 'item_size' => 'Item size', 'vehicle' => 'Vehicle', 'store_dropoff' => 'Store drop-off saving', 'storage' => 'Storage at the store',
        'item_kind' => 'Furniture / marketplace pickup', 'helper' => 'Second person',
        'international' => 'International shipping', 'customs' => 'Customs handling', 'duties' => 'Duties and taxes (estimate)',
        'surge' => 'High demand', 'minimum_fee' => 'Minimum charge', 'maximum_fee' => 'Price cap', 'rounding' => 'Rounding',
    ];

    public function __construct(
        private QuoteService $quotes,
        private RouteEstimator $routes,
        private AgreementService $agreements,
        private DropOffService $dropoffs,
    ) {}

    // ---------------------------------------------------------------- options

    /** @return array<string, array{label:string, hint:string, weight_g:int}> */
    public static function sizes(): array
    {
        return (array) config('booking.sizes', []);
    }

    /** What the form offers, for the page, the widget and the apps. */
    public function options(): array
    {
        $services = DB::table('service_types')->where('active', true)->whereIn('code', array_keys((array) config('booking.services')))->pluck('id', 'code');
        $vehicles = DB::table('vehicle_types')->where('active', true)->whereIn('code', (array) config('booking.vehicles'))->get(['code', 'name', 'max_weight_g'])->keyBy('code');

        return [
            'enabled' => self::operatorId() !== null,
            'services' => collect((array) config('booking.services'))->filter(fn ($v, $k) => isset($services[$k]))
                ->map(fn ($v, $k) => ['code' => $k, 'label' => __($v['label']), 'hint' => __($v['hint'] ?? '')] + $v)->values()->all(),
            'sizes' => collect(self::sizes())->map(fn ($v, $k) => ['code' => $k, 'label' => __($v['label']), 'hint' => __($v['hint'])])->values()->all(),
            'item_kinds' => collect((array) config('booking.item_kinds', []))->map(fn ($v, $k) => ['code' => $k, 'label' => __($v['label']), 'hint' => __($v['hint'] ?? ''), 'vehicles' => $v['vehicles'] ?? null])->values()->all(),
            'vehicles' => collect((array) config('booking.vehicles'))->filter(fn ($c) => isset($vehicles[$c]))
                ->map(fn ($c) => ['code' => $c, 'name' => $vehicles[$c]->name, 'max_kg' => (int) round($vehicles[$c]->max_weight_g / 1000)])->values()->all(),
            'currency' => Money::forClient(),
            // Marketplace: the customer may ask providers to price the same trip instead (negotiation).
            'offers' => \App\Support\Platform::marketplace(),
            // Partner stores a sender can hand the parcel in at instead of waiting for a pickup.
            'centres' => $this->dropoffs->list(),
            // Countries we ship to, each from an export hub.
            'abroad' => self::operatorId() ? rescue(fn () => app(\App\Modules\CrossBorder\CrossBorderService::class)->destinations((int) self::operatorId()), [], false) : [],
        ];
    }

    public static function operatorId(): ?int
    {
        $id = (int) config('booking.operator_id');
        if ($id < 1) {
            return null;
        }

        return DB::table('operators')->where('id', $id)->where('status', 'active')->exists() ? $id : null;
    }

    // ---------------------------------------------------------------- quote

    /**
     * @param  array{pickup:array{lat:float,lng:float,line1?:string}, dropoff:array{lat:float,lng:float,line1?:string}, service:string,
     *               size:string, fragile?:bool, vehicle?:?string, pickup_at?:?string}  $d
     */
    public function quote(array $d, ?int $customerId = null): array
    {
        $operatorId = self::operatorId();
        if (! $operatorId) {
            throw new RuntimeException('Instant prices are not set up yet. Ask for a quote instead.');
        }
        $sizes = self::sizes();
        if (! isset($sizes[$d['size'] ?? ''])) {
            throw new RuntimeException('Choose the item size.');
        }
        if (! isset(((array) config('booking.services'))[$d['service'] ?? ''])) {
            throw new RuntimeException('Choose a service.');
        }
        $serviceTypeId = DB::table('service_types')->where('code', $d['service'])->where('active', true)->value('id');
        if (! $serviceTypeId) {
            throw new RuntimeException('That service is not offered.');
        }
        $vehicle = null;
        if (! empty($d['vehicle'])) {
            if (! in_array($d['vehicle'], (array) config('booking.vehicles'), true)) {
                throw new RuntimeException('Choose one of the vehicles offered.');
            }
            $vehicle = DB::table('vehicle_types')->where('code', $d['vehicle'])->where('active', true)->first(['id', 'code', 'max_weight_g']);
        }
        // The kind of job: parcel, furniture & appliances (needs a bigger vehicle), or a Marketplace/Kijiji pickup.
        $kind = (string) ($d['item_kind'] ?? 'parcel');
        $kinds = (array) config('booking.item_kinds', []);
        if ($kinds && ! isset($kinds[$kind])) {
            throw new RuntimeException('Choose what kind of item it is.');
        }
        if ($vehicle && ! empty($kinds[$kind]['vehicles']) && ! in_array($vehicle->code, (array) $kinds[$kind]['vehicles'], true)) {
            throw new RuntimeException($kinds[$kind]['label'].' need an SUV or a van. Pick a bigger vehicle.');
        }
        if (! empty($d['dropoff_centre']) && $kind !== 'parcel') {
            throw new RuntimeException('Partner stores take parcels and documents only. Choose "We pick it up" for this item.');
        }
        $weight = (int) $sizes[$d['size']]['weight_g'];
        if ($vehicle && $vehicle->max_weight_g && $weight > (int) $vehicle->max_weight_g) {
            throw new RuntimeException('That item is too big for the vehicle you chose. Pick a bigger vehicle.');
        }
        // "I'll drop it at a store": the trip starts at the partner store.
        $centre = ! empty($d['dropoff_centre']) ? $this->dropoffs->active((string) $d['dropoff_centre']) : null;
        $storageDays = 0;
        if ($centre) {
            self::checkStoreItem($d);
            $storageDays = self::storageDays($centre, (int) ($d['storage_days'] ?? 0));
            $d['pickup'] = ['lat' => (float) $centre->lat, 'lng' => (float) $centre->lng, 'line1' => $centre->name.', '.$centre->line1];
        }
        if (empty($d['pickup']['lat']) || empty($d['pickup']['lng'])) {
            throw new RuntimeException('Choose the pickup address or a store to drop it at.');
        }
        // Abroad: the local trip runs to the lane's export hub; the lane adds shipping, customs and maybe duties.
        $abroad = null;
        if (! empty($d['abroad'])) {
            if (! empty($d['stops'])) {
                throw new RuntimeException('A parcel going abroad has one drop-off. Remove the extra stops.');
            }
            if (isset($d['abroad']['declared'])) {
                $d['abroad']['value'] = (int) (Money::toMinor((string) $d['abroad']['declared']) ?? 0);
            }
            if (! empty($d['abroad']['weight_kg'])) {
                $weight = max($weight, (int) round((float) $d['abroad']['weight_kg'] * 1000));
            }
            $abroad = app(\App\Modules\CrossBorder\CrossBorderService::class)->prepare($operatorId, (array) $d['abroad'], $weight);
            $d['dropoff'] = $abroad['hub'];
            $abroad['summary']['request']['weight_kg'] = round($weight / 1000, 2);
        }
        if (empty($d['dropoff']['lat']) || empty($d['dropoff']['lng'])) {
            throw new RuntimeException('Choose the drop-off address from the list.');
        }
        [$lat1, $lng1, $lat2, $lng2] = [(float) $d['pickup']['lat'], (float) $d['pickup']['lng'], (float) $d['dropoff']['lat'], (float) $d['dropoff']['lng']];
        $city = $this->cityFor($lat1, $lng1);
        $pickupAt = self::pickupAt((string) $d['service'], $d['pickup_at'] ?? null, CarbonImmutable::now(config('app.timezone')));
        // Extra drop-offs on the way: the route runs pickup → each in order → the last drop-off, and each adds a stop charge.
        $extra = array_map(fn ($s) => ['type' => 'dropoff', 'lat' => (float) $s['lat'], 'lng' => (float) $s['lng'], 'line1' => mb_substr(trim((string) ($s['line1'] ?? '')), 0, 200)],
            array_slice(array_values(array_filter((array) ($d['stops'] ?? []), fn ($s) => isset($s['lat'], $s['lng']))), 0, 3));
        $route = $extra
            ? app(\App\Modules\Booking\StopList::class)->route(\App\Modules\Booking\StopList::ordered(['pickup' => ['lat' => $lat1, 'lng' => $lng1], 'extra' => $extra, 'dropoff' => ['lat' => $lat2, 'lng' => $lng2]]))
            : $this->routes->estimate($lat1, $lng1, $lat2, $lng2, RoutingEngine::profileFor($vehicle->code ?? null));
        if ($route['distance_m'] < 100) {
            throw new RuntimeException('The pickup and drop-off are the same place.');
        }

        $request = [
            'operator_id' => $operatorId, 'service_type_id' => (int) $serviceTypeId, 'city_id' => (int) $city->id, 'customer_id' => $customerId,
            'vehicle_type_id' => $vehicle ? (int) $vehicle->id : null, 'weight_g' => $weight, 'size' => $d['size'], 'fragile' => (bool) ($d['fragile'] ?? false),
            'store_dropoff' => $centre !== null, 'item_kind' => $kind, 'helpers' => $kind === 'furniture' && ! empty($d['helpers']),
            'extras' => array_merge($storageDays ? [['label' => 'storage', 'amount' => $storageDays * (int) $centre->storage_daily_rate]] : [],
                array_map(fn ($k, $v) => ['label' => $k, 'amount' => $v], array_keys($abroad['charges'] ?? []), $abroad['charges'] ?? [])),
            'stops' => array_merge([['type' => 'pickup']], array_map(fn () => ['type' => 'dropoff'], $extra), [['type' => 'dropoff']]), 'scheduled_for' => $pickupAt?->toIso8601String(),
            // Kept with the quote so the booking is made from exactly what was priced.
            'instant' => [
                'service' => $d['service'], 'size' => $d['size'], 'vehicle' => $vehicle->code ?? null, 'pickup_at' => $pickupAt?->toIso8601String(),
                'dropoff_centre' => $centre?->public_id, 'package_type' => $centre ? ($d['package_type'] ?? 'parcel') : null, 'storage_days' => $storageDays ?: null,
                'pickup' => ['lat' => $lat1, 'lng' => $lng1, 'line1' => mb_substr(trim((string) ($d['pickup']['line1'] ?? '')), 0, 200)],
                'dropoff' => ['lat' => $lat2, 'lng' => $lng2, 'line1' => mb_substr(trim((string) ($d['dropoff']['line1'] ?? '')), 0, 200)],
                'extra' => $extra ?: null, 'item_kind' => $kind, 'helpers' => $kind === 'furniture' && ! empty($d['helpers']),
                'abroad' => $abroad['summary'] ?? null,
            ],
        ] + $route;
        try {
            $q = $this->quotes->quote($request);
        } catch (NoPricingPlan) {
            throw new RuntimeException('We do not have a price for this service in '.$city->name.' yet. Ask for a quote instead.');
        }

        return $this->present((int) $q['quote_id']);
    }

    /** Pure: the form fields that priced a saved quote, to price exactly the same trip again (expired, or a new time). */
    public static function requoteParams(array $i, array $r, ?string $newTime = null): array
    {
        return array_filter([
            'pickup' => $i['pickup'], 'dropoff' => $i['dropoff'], 'service' => $i['service'], 'size' => $i['size'],
            'fragile' => (bool) ($r['fragile'] ?? false), 'vehicle' => $i['vehicle'] ?? null, 'pickup_at' => $newTime ?? ($i['pickup_at'] ?? null),
            'dropoff_centre' => $i['dropoff_centre'] ?? null, 'package_type' => $i['package_type'] ?? null, 'storage_days' => $i['storage_days'] ?? null,
            // A store booking was already checked against the store's item rules when first priced.
            'items_ok' => ! empty($i['dropoff_centre']) ? true : null,
            'stops' => $i['extra'] ?? null, 'item_kind' => $i['item_kind'] ?? null, 'helpers' => ! empty($i['helpers']) ? true : null,
            'abroad' => $i['abroad']['request'] ?? null,
        ], fn ($v) => $v !== null);
    }

    /** A saved quote as the form shows it. */
    public function present(int $quoteId): array
    {
        $q = DB::table('quotes')->where('id', $quoteId)->first();
        $r = json_decode($q->request, true);
        $b = json_decode($q->breakdown, true);
        $lines = [];
        foreach ((array) ($b['lines'] ?? []) as $l) {
            $label = self::LINE_LABELS[$l['label']] ?? ucfirst(str_replace('_', ' ', (string) $l['label']));
            $lines[$label] = ($lines[$label] ?? 0) + (int) $l['amount'];
        }
        $tax = \App\Support\Region::taxFor(DB::table('cities')->where('id', $r['city_id'])->value('region'));

        return [
            'quote' => $q->public_id, 'expires_at' => \Illuminate\Support\Carbon::parse($q->expires_at)->toIso8601String(),
            'total' => (int) $q->total, 'subtotal' => (int) $q->subtotal, 'tax' => (int) $q->tax, 'discount' => (int) $q->discount,
            'total_text' => Money::format((int) $q->total, true), 'tax_name' => $tax['name'],
            'lines' => collect($lines)->map(fn ($amount, $label) => ['label' => __($label), 'amount' => $amount, 'text' => Money::format($amount, true)])->values()->all(),
            'distance_km' => round(((int) $q->route_distance_m) / 1000, 1), 'duration_min' => (int) ceil(((int) $q->route_duration_s) / 60),
            'service' => $r['instant']['service'] ?? null, 'size' => $r['instant']['size'] ?? null, 'vehicle' => $r['instant']['vehicle'] ?? null,
            'fragile' => (bool) ($r['fragile'] ?? false), 'pickup_at' => $r['instant']['pickup_at'] ?? null,
            'pickup' => $r['instant']['pickup'] ?? null, 'dropoff' => $r['instant']['dropoff'] ?? null, 'extra' => $r['instant']['extra'] ?? [],
            'item_kind' => $r['instant']['item_kind'] ?? 'parcel', 'helpers' => (bool) ($r['instant']['helpers'] ?? false),
            'abroad' => $r['instant']['abroad'] ?? null,
            'centre' => ! empty($r['instant']['dropoff_centre'])
                ? (array) DB::table('dropoff_centres')->where('public_id', $r['instant']['dropoff_centre'])->first(['public_id as id', 'name', 'line1 as address', 'opening_hours as hours'])
                : null,
            'city' => DB::table('cities')->where('id', $r['city_id'])->value('name'),
            'booked' => $q->accepted_order_id !== null,
        ];
    }

    // ---------------------------------------------------------------- book

    /**
     * Books a quote for a signed-in customer and returns the agreement's public id (the pay page takes it from there).
     * An expired quote is priced again; if the price changed, PriceChanged carries the new quote for the customer to see.
     *
     * @param  array{pickup_name:string, pickup_phone:string, dropoff_name:string, dropoff_phone:string, description:string,
     *               pickup_instructions?:?string, dropoff_instructions?:?string, pickup_at?:?string}  $d
     */
    public function book(int $customerId, string $quotePublicId, array $d): string
    {
        $q = DB::table('quotes')->where('public_id', $quotePublicId)->first();
        if (! $q || ! ($r = json_decode($q->request, true)) || empty($r['instant'])) {
            throw new RuntimeException('That price is not available any more. Get a new one.');
        }
        if ($q->customer_id && (int) $q->customer_id !== $customerId) {
            throw new RuntimeException('That price belongs to someone else. Get a new one.');
        }
        if ($q->accepted_order_id) {
            throw new RuntimeException('That price has already been booked.');
        }
        // Booking the same price twice (a double tap, the back button) returns the booking already made.
        $made = DB::table('agreements')->where('customer_id', $customerId)->whereIn('status', ['draft', 'locked'])
            ->whereRaw("(terms->>'quote_id') = ?", [(string) $q->id])->value('public_id');
        if ($made) {
            return (string) $made;
        }
        $i = $r['instant'];
        // A scheduled time the customer changes on the details page, or an expired quote: price it again.
        $newTime = ($i['service'] === 'scheduled' && ! empty($d['pickup_at'])) ? $d['pickup_at'] : null;
        if (CarbonImmutable::parse($q->expires_at)->isPast() || ($newTime && ! self::sameTime($newTime, $i['pickup_at'] ?? null))) {
            $fresh = $this->quote(self::requoteParams($i, $r, $newTime), $customerId);
            if ($fresh['total'] !== (int) $q->total) {
                throw new PriceChanged($fresh);
            }

            return $this->book($customerId, $fresh['quote'], $d);
        }

        $phone = fn (string $p) => \App\Support\Phone::store($p) ?? throw new RuntimeException('Check the phone number '.$p.'. For example: '.config('region.phone_example').'.');
        $stop = fn (array $point, string $name, string $tel, ?string $notes) => array_filter([
            'line1' => $point['line1'] ?: 'Pinned location', 'lat' => (float) $point['lat'], 'lng' => (float) $point['lng'],
            'contact_name' => mb_substr(trim($name), 0, 120), 'contact_phone' => $phone($tel), 'instructions' => $notes ? mb_substr(trim($notes), 0, 300) : null,
        ], fn ($v) => $v !== null && $v !== '');

        // From a partner store, the driver deals with the store; the sender's name goes in the note for the counter.
        $centre = ! empty($i['dropoff_centre']) ? DB::table('dropoff_centres')->where('public_id', $i['dropoff_centre'])->first(['id', 'name', 'phone', 'status']) : null;
        if (! empty($i['dropoff_centre']) && (! $centre || $centre->status !== 'active')) {
            throw new RuntimeException('That store is not taking parcels right now. Get a new price with another store.');
        }
        if (! $centre && (trim((string) ($d['pickup_name'] ?? '')) === '' || trim((string) ($d['pickup_phone'] ?? '')) === '')) {
            throw new RuntimeException('Add the pickup contact name and phone.');
        }
        // Abroad: the local leg ends at the export hub; the real receiver and the customs form go with the booking.
        $abroad = $i['abroad'] ?? null;
        $customs = null;
        if ($abroad) {
            $rec = (array) ($d['abroad_receiver'] ?? []);
            if (trim((string) ($rec['name'] ?? '')) === '' || trim((string) ($rec['phone'] ?? '')) === '') {
                throw new RuntimeException('Add the name and phone of the person receiving it in '.$abroad['country_name'].'.');
            }
            $items = array_map(fn ($it) => ['unit_value' => (int) (Money::toMinor((string) ($it['unit_value'] ?? '0')) ?? 0)] + (array) $it, (array) ($d['customs']['items'] ?? []));
            $reason = (string) ($d['customs']['reason'] ?? 'sale');
            $lane = DB::table('cross_border_lanes')->find($abroad['request']['lane']);
            \App\Modules\CrossBorder\CrossBorderService::declaration($items, $reason, (int) ($lane->max_value ?? 0)); // fail early, before anything is saved
            $hub = DB::table('warehouses')->where('id', $lane->hub_warehouse_id ?? 0)->first(['name', 'contact_name', 'contact_phone']);
            $customs = ['receiver' => ['name' => mb_substr(trim($rec['name']), 0, 120), 'phone' => mb_substr(trim($rec['phone']), 0, 24), 'email' => $rec['email'] ?? null],
                'items' => $items, 'reason' => $reason];
            $d['dropoff_name'] = $hub->contact_name ?: ($hub->name ?? 'Export hub');
            $d['dropoff_phone'] = $hub->contact_phone ?: (string) config('booking.contact_phone');
            $d['dropoff_instructions'] = 'Export parcel for '.$abroad['country_name'].'. Hand it to the cross-border desk.';
        } elseif (trim((string) ($d['dropoff_name'] ?? '')) === '' || trim((string) ($d['dropoff_phone'] ?? '')) === '') {
            throw new RuntimeException('Add the receiver\'s name and phone.');
        }
        foreach (array_keys((array) ($i['extra'] ?? [])) as $k) {
            if (trim((string) ($d['extra'][$k]['name'] ?? '')) === '' || trim((string) ($d['extra'][$k]['phone'] ?? '')) === '') {
                throw new RuntimeException('Add the receiver\'s name and phone for drop-off '.($k + 1).' on the way.');
            }
        }
        $pickupStop = $centre
            ? array_filter([
                'line1' => $i['pickup']['line1'], 'lat' => (float) $i['pickup']['lat'], 'lng' => (float) $i['pickup']['lng'],
                'contact_name' => $centre->name, 'contact_phone' => $centre->phone,
                'instructions' => 'Collect from the counter. Sender: '.mb_substr(trim((string) (($d['pickup_name'] ?? '') ?: 'the customer')), 0, 120).'.',
            ])
            : $stop($i['pickup'], $d['pickup_name'], $d['pickup_phone'], $d['pickup_instructions'] ?? null);

        $agreementId = DB::transaction(function () use ($customerId, $q, $r, $i, $d, $stop, $pickupStop, $centre, $abroad, $customs) {
            $id = $this->agreements->propose($customerId, (int) $q->operator_id, [
                'terms' => array_filter([
                    'pickup' => $pickupStop,
                    'dropoff_centre_id' => $centre?->id, 'storage_days' => ! empty($i['storage_days']) ? (int) $i['storage_days'] : null,
                    'dropoff' => $stop($i['dropoff'], $d['dropoff_name'], $d['dropoff_phone'], $d['dropoff_instructions'] ?? null),
                    // Drop-offs on the way, each with its own receiver.
                    'stops' => ! empty($i['extra']) ? array_map(fn ($x, $k) => ['type' => 'dropoff'] + $stop($x, (string) ($d['extra'][$k]['name'] ?? ''), (string) ($d['extra'][$k]['phone'] ?? ''), $d['extra'][$k]['instructions'] ?? null),
                        $i['extra'], array_keys($i['extra'])) : null,
                    'packages' => [array_filter(['description' => mb_substr(trim($d['description']).(! empty($i['helpers']) ? ' (two people needed)' : '').(($i['item_kind'] ?? '') === 'marketplace' ? ' (marketplace pickup from the seller)' : ''), 0, 200), 'weight_g' => (int) $r['weight_g'], 'fragile' => (bool) ($r['fragile'] ?? false), 'size' => $i['size'],
                        'kind' => $i['package_type'] ?? (($i['item_kind'] ?? 'parcel') !== 'parcel' ? $i['item_kind'] : null)], fn ($v) => $v !== null)],
                    'item_kind' => ($i['item_kind'] ?? 'parcel') !== 'parcel' ? $i['item_kind'] : null, 'helpers' => ! empty($i['helpers']) ? true : null,
                    'vehicle_type_id' => $r['vehicle_type_id'] ?? null, 'quote_id' => (int) $q->id, 'channel' => 'instant',
                    'pickup_at' => $i['pickup_at'] ?? null, 'size' => $i['size'], 'instant_service' => $i['service'],
                ], fn ($v) => $v !== null),
                'price' => (int) $q->total, 'distance_m' => (int) $q->route_distance_m,
                'service_type_id' => (int) $q->service_type_id, 'city_id' => (int) $r['city_id'],
            ], $customerId);
            $v = (int) DB::table('agreements')->where('id', $id)->value('terms_version');
            // The provider accepted these terms in advance by publishing the price list.
            $this->agreements->accept($id, 'customer', $v);
            $this->agreements->accept($id, 'provider', $v);
            DB::table('quotes')->where('id', $q->id)->update(['customer_id' => $customerId, 'updated_at' => now()]);
            if ($abroad) {
                app(\App\Modules\CrossBorder\CrossBorderService::class)->create($id, $abroad, $customs['receiver'], $customs['items'], $customs['reason'], (int) $r['weight_g']);
            }

            return $id;
        });

        return (string) DB::table('agreements')->where('id', $agreementId)->value('public_id');
    }

    /**
     * "Get offers from providers instead": the same trip becomes a request that providers price themselves
     * (negotiation). The instant price goes with it as the going rate. Returns the request's public id.
     *
     * @param  array{pickup_name?:?string, pickup_phone?:?string, dropoff_name:string, dropoff_phone:string, description:string, pickup_instructions?:?string, dropoff_instructions?:?string}  $d
     */
    public function askProviders(int $customerId, string $quotePublicId, array $d): string
    {
        if (! \App\Support\Platform::marketplace()) {
            throw new RuntimeException('Offers from providers are not available here. Book at the instant price.');
        }
        $q = DB::table('quotes')->where('public_id', $quotePublicId)->first();
        if (! $q || ! ($r = json_decode($q->request, true)) || empty($r['instant'])) {
            throw new RuntimeException('That price is not available any more. Get a new one.');
        }
        if ($q->customer_id && (int) $q->customer_id !== $customerId) {
            throw new RuntimeException('That price belongs to someone else. Get a new one.');
        }
        $i = $r['instant'];
        if (! empty($i['dropoff_centre'])) {
            throw new RuntimeException('Drop-off at a partner store works with the instant price only.');
        }
        if (! empty($i['abroad'])) {
            throw new RuntimeException('Deliveries abroad are booked at the instant price.');
        }
        if (trim((string) ($d['pickup_name'] ?? '')) === '' || trim((string) ($d['pickup_phone'] ?? '')) === '') {
            throw new RuntimeException('Add the pickup contact name and phone.');
        }
        $phone = fn (string $p) => \App\Support\Phone::store($p) ?? throw new RuntimeException('Check the phone number '.$p.'. For example: '.config('region.phone_example').'.');
        $stop = fn (array $point, string $name, string $tel, ?string $notes) => array_filter([
            'line1' => $point['line1'] ?: 'Pinned location', 'lat' => (float) $point['lat'], 'lng' => (float) $point['lng'],
            'contact_name' => mb_substr(trim($name), 0, 120), 'contact_phone' => $phone($tel), 'instructions' => $notes ? mb_substr(trim($notes), 0, 300) : null,
        ], fn ($v) => $v !== null && $v !== '');

        $id = app(\App\Modules\Marketplace\NegotiationService::class)->createRequest($customerId, [
            'type' => 'parcel', 'service_type_id' => (int) $q->service_type_id, 'city_id' => (int) $r['city_id'], 'vehicle_type_id' => $r['vehicle_type_id'] ?? null,
            'pickup' => $stop($i['pickup'], (string) $d['pickup_name'], (string) $d['pickup_phone'], $d['pickup_instructions'] ?? null),
            'dropoff' => $stop($i['dropoff'], (string) $d['dropoff_name'], (string) $d['dropoff_phone'], $d['dropoff_instructions'] ?? null),
            'packages' => [array_filter(['description' => mb_substr(trim($d['description']), 0, 200), 'weight_g' => (int) ($r['weight_g'] ?? 0),
                'fragile' => (bool) ($r['fragile'] ?? false), 'size' => $i['size'] ?? null], fn ($v) => $v !== null)],
            'pickup_at' => $i['pickup_at'] ?? null, 'visibility' => 'open', 'origin' => 'instant',
            'stops' => array_map(fn ($x, $k) => ['type' => 'dropoff'] + $stop($x, (string) ($d['extra'][$k]['name'] ?? 'Receiver'), (string) ($d['extra'][$k]['phone'] ?? ($d['dropoff_phone'] ?? '')), $d['extra'][$k]['instructions'] ?? null),
                (array) ($i['extra'] ?? []), array_keys((array) ($i['extra'] ?? []))),
        ]);

        return (string) DB::table('service_requests')->where('id', $id)->value('public_id');
    }

    // ---------------------------------------------------------------- rules

    /** Pure: the storage days asked for, checked against what the store offers (0 = none). */
    public static function storageDays(object $centre, int $asked): int
    {
        if ($asked <= 0) {
            return 0;
        }
        if (empty($centre->storage_daily_rate)) {
            throw new RuntimeException('This store does not keep parcels. Choose another store, or no storage.');
        }
        $max = max(1, (int) ($centre->storage_max_days ?? 30));
        if ($asked > $max) {
            throw new RuntimeException("This store keeps parcels for up to {$max} days.");
        }

        return $asked;
    }

    /** What partner stores won't take (shown on the form and the FAQ). */
    public const STORE_REFUSED = ['groceries', 'furniture', 'liquids'];

    /** Pure: a store drop-off must be a document or a parcel the store accepts; a document is a small envelope. */
    public static function checkStoreItem(array $d): void
    {
        if (! in_array($d['package_type'] ?? 'parcel', ['parcel', 'document'], true)) {
            throw new RuntimeException('Choose Parcel or Document.');
        }
        if (empty($d['items_ok'])) {
            throw new RuntimeException('Partner stores don\'t accept groceries, furniture or liquids. Confirm your item is none of these, or choose "We pick it up".');
        }
        if (($d['package_type'] ?? 'parcel') === 'document' && ($d['size'] ?? '') !== 'small') {
            throw new RuntimeException('A document goes as a small item. Choose Small, or Parcel for anything bigger.');
        }
    }

    /** Pure: when the pickup is, by service. Same-day = now (null); next-day = tomorrow at the set hour; scheduled = the chosen time. */
    public static function pickupAt(string $service, ?string $chosen, CarbonImmutable $now): ?CarbonImmutable
    {
        return match ($service) {
            'next_day' => $now->addDay()->setTime((int) config('booking.next_day_hour', 9), 0),
            'scheduled' => (function () use ($chosen, $now) {
                if (! $chosen) {
                    throw new RuntimeException('Choose the pickup date and time.');
                }
                $t = CarbonImmutable::parse($chosen, $now->getTimezone());
                if ($t->lt($now->addMinutes(60))) {
                    throw new RuntimeException('A scheduled pickup must be at least an hour from now.');
                }
                if ($t->gt($now->addDays(30))) {
                    throw new RuntimeException('You can book up to 30 days ahead.');
                }

                return $t;
            })(),
            default => null,
        };
    }

    private static function sameTime(?string $a, ?string $b): bool
    {
        return $a && $b && CarbonImmutable::parse($a, config('app.timezone'))->equalTo(CarbonImmutable::parse($b));
    }

    /** The live city nearest the pickup, within the service radius. */
    private function cityFor(float $lat, float $lng): object
    {
        $c = DB::selectOne(
            "SELECT id, name, ST_Distance(centre, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography) AS d FROM cities
             WHERE launch_status IN ('live', 'beta') ORDER BY d LIMIT 1",
            [$lng, $lat]
        );
        if (! $c || $c->d > ((int) config('booking.max_city_km', 80)) * 1000) {
            throw new RuntimeException('We do not deliver from there yet.');
        }

        return $c;
    }
}
