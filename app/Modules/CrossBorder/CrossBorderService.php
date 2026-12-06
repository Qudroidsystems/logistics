<?php

namespace App\Modules\CrossBorder;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Deliveries abroad. A lane is one destination country served from an export hub (a warehouse). The customer books
 * like any delivery: the local leg runs to the hub, and the lane adds international shipping, customs handling and,
 * when the sender pays duties, an estimate of them. At the hub, staff move the parcel through the stages below.
 */
class CrossBorderService
{
    public const STAGES = [
        'booked' => 'Booked', 'at_hub' => 'At the export hub', 'export_cleared' => 'Cleared for export', 'in_transit' => 'On its way abroad',
        'customs_hold' => 'Held at customs', 'import_cleared' => 'Cleared customs', 'out_for_delivery' => 'Out for delivery', 'delivered' => 'Delivered abroad',
        'returned' => 'Returned to sender',
    ];

    /** Stages staff can move a parcel to from each stage. */
    public const NEXT = [
        'booked' => ['at_hub', 'returned'], 'at_hub' => ['export_cleared', 'returned'], 'export_cleared' => ['in_transit', 'returned'],
        'in_transit' => ['customs_hold', 'import_cleared', 'returned'], 'customs_hold' => ['import_cleared', 'returned'],
        'import_cleared' => ['out_for_delivery', 'delivered', 'returned'], 'out_for_delivery' => ['delivered', 'returned'], 'delivered' => [], 'returned' => [],
    ];

    public const REASONS = ['sale' => 'Sale of goods', 'gift' => 'Gift', 'documents' => 'Documents', 'sample' => 'Commercial sample', 'return' => 'Returned goods'];

    public const MODES = ['road' => 'Our trucks (road)', 'air' => 'Air freight', 'partner' => 'Partner carrier'];

    // ------------------------------------------------------------------ pure rules

    /** Pure: what the lane adds to a booking, in minor units. Weight is charged per started kilogram. */
    public static function charges(object $lane, int $weightG, int $declaredValue): array
    {
        $kg = max(1, (int) ceil($weightG / 1000));

        return array_filter([
            'international' => (int) $lane->base_fee + (int) $lane->per_kg_fee * $kg,
            'customs' => (int) $lane->customs_fee,
            'duties' => $lane->duties_paid_by === 'sender' ? intdiv($declaredValue * (int) $lane->duty_rate_bp, 10000) : 0,
        ]);
    }

    /**
     * Pure: check and tidy a customs declaration. Items: description, hs_code (optional, 6-10 digits), qty, unit_value
     * (minor units), origin (country code). Returns [items, total value].
     */
    public static function declaration(array $items, string $reason, int $maxValue = 0): array
    {
        if (! isset(self::REASONS[$reason])) {
            throw new RuntimeException('Choose why you are sending it (sale, gift, documents, sample or return).');
        }
        $items = array_values(array_filter($items, fn ($i) => trim((string) ($i['description'] ?? '')) !== ''));
        if (! $items) {
            throw new RuntimeException('List what is in the parcel for customs.');
        }
        if (count($items) > 10) {
            throw new RuntimeException('Up to 10 lines on the customs form. Group similar items together.');
        }
        $out = [];
        $total = 0;
        foreach ($items as $n => $i) {
            $desc = mb_substr(trim((string) $i['description']), 0, 120);
            if (mb_strlen($desc) < 3 || in_array(mb_strtolower($desc), ['stuff', 'items', 'goods', 'gift', 'parcel', 'things'], true)) {
                throw new RuntimeException('Line '.($n + 1).': customs need a real description, e.g. "cotton T-shirts" not "goods".');
            }
            $hs = preg_replace('/\D/', '', (string) ($i['hs_code'] ?? ''));
            if ($hs !== '' && (strlen($hs) < 6 || strlen($hs) > 10)) {
                throw new RuntimeException('Line '.($n + 1).': an HS code has 6 to 10 digits.');
            }
            $qty = (int) ($i['qty'] ?? 0);
            if ($qty < 1 || $qty > 10000) {
                throw new RuntimeException('Line '.($n + 1).': enter how many.');
            }
            $value = (int) ($i['unit_value'] ?? -1);
            if ($value < 0 || ($value === 0 && $reason !== 'documents')) {
                throw new RuntimeException('Line '.($n + 1).': enter the value of one item.');
            }
            $origin = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string) ($i['origin'] ?? '')), 0, 2)) ?: strtoupper((string) config('region.country'));
            $out[] = ['description' => $desc, 'hs_code' => $hs ?: null, 'qty' => $qty, 'unit_value' => $value, 'origin' => $origin];
            $total += $qty * $value;
        }
        if ($maxValue > 0 && $total > $maxValue) {
            throw new RuntimeException('The declared value is over the limit for this destination. Contact us to send it.');
        }

        return [$out, $total];
    }

    // ------------------------------------------------------------------ lanes

    public function lanes(int $operatorId, bool $activeOnly = true)
    {
        return DB::table('cross_border_lanes as l')->join('warehouses as w', 'w.id', '=', 'l.hub_warehouse_id')
            ->where('l.operator_id', $operatorId)->when($activeOnly, fn ($q) => $q->where('l.active', true)->where('w.active', true))
            ->orderBy('l.destination_name')->get(['l.*', 'w.name as hub_name', 'w.code as hub_code', 'w.line1 as hub_line1', 'w.lat as hub_lat', 'w.lng as hub_lng',
                'w.contact_name as hub_contact', 'w.contact_phone as hub_phone']);
    }

    /** For the price form: the destinations on offer. */
    public function destinations(int $operatorId): array
    {
        return $this->lanes($operatorId)->map(fn ($l) => ['id' => $l->id, 'country' => $l->destination_country, 'name' => $l->destination_name,
            'days' => $l->transit_days_min === $l->transit_days_max ? (string) $l->transit_days_min : $l->transit_days_min.'–'.$l->transit_days_max,
            'duties' => $l->duties_paid_by, 'max_kg' => round($l->max_weight_g / 1000, 1), 'not_allowed' => $l->not_allowed])->values()->all();
    }

    public function saveLane(int $operatorId, array $d, ?int $id = null): void
    {
        $hub = DB::table('warehouses')->where('operator_id', $operatorId)->where('id', $d['hub_warehouse_id'])->first();
        if (! $hub) {
            throw new RuntimeException('Pick one of your warehouses as the export hub.');
        }
        if (! $hub->contact_phone) {
            throw new RuntimeException('Add a contact phone to '.$hub->name.' first: drivers call it when they bring parcels in.');
        }
        $row = array_intersect_key($d, array_flip(['destination_country', 'destination_name', 'hub_warehouse_id', 'mode', 'carrier_name', 'transit_days_min',
            'transit_days_max', 'base_fee', 'per_kg_fee', 'customs_fee', 'duties_paid_by', 'duty_rate_bp', 'max_weight_g', 'max_value', 'not_allowed', 'active'])) + ['updated_at' => now()];
        $row['destination_country'] = strtoupper($row['destination_country']);
        $id ? DB::table('cross_border_lanes')->where('operator_id', $operatorId)->where('id', $id)->update($row)
            : DB::table('cross_border_lanes')->insert($row + ['operator_id' => $operatorId, 'created_at' => now()]);
    }

    /**
     * For a quote: the lane, the hub to drive to, and the extra charges.
     * @param array{lane:int, line1:string, city:string, postal_code?:string, value:int} $a  value in minor units
     */
    public function prepare(int $operatorId, array $a, int $weightG): array
    {
        $lane = $this->lanes($operatorId)->firstWhere('id', (int) ($a['lane'] ?? 0));
        if (! $lane) {
            throw new RuntimeException('We do not ship to that country right now.');
        }
        if ($weightG > (int) $lane->max_weight_g) {
            throw new RuntimeException('Parcels to '.$lane->destination_name.' can weigh up to '.round($lane->max_weight_g / 1000, 1).' kg.');
        }
        if (trim((string) ($a['line1'] ?? '')) === '' || trim((string) ($a['city'] ?? '')) === '') {
            throw new RuntimeException('Enter the address and city abroad.');
        }
        $value = max(0, (int) ($a['value'] ?? 0));
        if ((int) $lane->max_value > 0 && $value > (int) $lane->max_value) {
            throw new RuntimeException('The declared value is over the limit for '.$lane->destination_name.'. Contact us to send it.');
        }

        return [
            'lane' => $lane,
            'hub' => ['lat' => (float) $lane->hub_lat, 'lng' => (float) $lane->hub_lng, 'line1' => $lane->hub_name.', '.$lane->hub_line1],
            'charges' => self::charges($lane, $weightG, $value),
            'summary' => [
                'request' => ['lane' => (int) $lane->id, 'line1' => mb_substr(trim($a['line1']), 0, 200), 'city' => mb_substr(trim($a['city']), 0, 80),
                    'postal_code' => mb_substr(trim((string) ($a['postal_code'] ?? '')), 0, 16), 'value' => $value],
                'country' => $lane->destination_country, 'country_name' => $lane->destination_name, 'carrier' => $lane->carrier_name,
                'days' => [$lane->transit_days_min, $lane->transit_days_max], 'duties_paid_by' => $lane->duties_paid_by, 'hub' => $lane->hub_name,
            ],
        ];
    }

    // ------------------------------------------------------------------ shipments

    public function create(int $agreementId, array $abroad, array $receiver, array $items, string $reason, int $weightG): int
    {
        $lane = DB::table('cross_border_lanes')->find($abroad['request']['lane']) ?? throw new RuntimeException('That destination is no longer offered.');
        [$lines, $total] = self::declaration($items, $reason, (int) $lane->max_value);

        return DB::table('cross_border_shipments')->insertGetId([
            'public_id' => (string) Str::ulid(), 'lane_id' => $lane->id, 'agreement_id' => $agreementId, 'stage' => 'booked',
            'receiver' => json_encode($receiver + ['line1' => $abroad['request']['line1'], 'city' => $abroad['request']['city'],
                'postal_code' => $abroad['request']['postal_code'] ?? null, 'country' => $lane->destination_country]),
            'declaration' => json_encode($lines), 'reason' => $reason, 'declared_value' => $total, 'weight_g' => $weightG,
            'stage_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public static function isAbroad(int $shipmentId): bool
    {
        try {
            return DB::table('shipments as s')->join('orders as o', 'o.id', '=', 's.order_id')
                ->join('cross_border_shipments as x', 'x.agreement_id', '=', 'o.agreement_id')->where('s.id', $shipmentId)->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    /** The local leg reached the hub. Called from ShipmentEvents when the local delivery is marked delivered. */
    public function arrivedAtHub(int $shipmentId): void
    {
        $x = DB::table('shipments as s')->join('orders as o', 'o.id', '=', 's.order_id')->join('cross_border_shipments as x', 'x.agreement_id', '=', 'o.agreement_id')
            ->where('s.id', $shipmentId)->where('x.stage', 'booked')->first(['x.id', 'o.id as order_id']);
        if ($x) {
            DB::table('cross_border_shipments')->where('id', $x->id)->update(['stage' => 'at_hub', 'order_id' => $x->order_id, 'stage_at' => now(), 'updated_at' => now()]);
        }
    }

    /** Hub staff move a parcel on. Tells the customer. */
    public function advance(int $operatorId, int $id, string $stage, ?string $note, ?string $tracking): void
    {
        $x = DB::table('cross_border_shipments as x')->join('cross_border_lanes as l', 'l.id', '=', 'x.lane_id')->where('l.operator_id', $operatorId)
            ->where('x.id', $id)->first(['x.*', 'l.destination_name', 'l.carrier_name']) ?? throw new RuntimeException('No such parcel.');
        if (! in_array($stage, self::NEXT[$x->stage] ?? [], true)) {
            throw new RuntimeException('It can\'t go from "'.self::STAGES[$x->stage].'" to "'.(self::STAGES[$stage] ?? $stage).'".');
        }
        if ($stage === 'customs_hold' && trim((string) $note) === '') {
            throw new RuntimeException('Say why customs are holding it, so the customer knows what to do.');
        }
        if ($stage === 'in_transit' && $x->carrier_tracking === null && trim((string) $tracking) === '' && $x->carrier_name) {
            throw new RuntimeException('Add the '.$x->carrier_name.' tracking number.');
        }
        DB::table('cross_border_shipments')->where('id', $id)->update(array_filter([
            'stage' => $stage, 'note' => $note ? mb_substr(trim($note), 0, 255) : null, 'carrier_tracking' => $tracking ? mb_substr(trim($tracking), 0, 60) : null,
        ], fn ($v) => $v !== null) + ['stage_at' => now(), 'updated_at' => now()]);

        $order = DB::table('agreements as a')->leftJoin('orders as o', 'o.agreement_id', '=', 'a.id')->leftJoin('shipments as s', 's.order_id', '=', 'o.id')
            ->where('a.id', $x->agreement_id)->first(['a.customer_id', 'o.order_number', 's.public_id']);
        if ($order?->customer_id) {
            try {
                app(\App\Modules\Notifications\NotificationService::class)->notify((int) $order->customer_id, 'crossborder.update', [
                    'order' => $order->order_number, 'country' => $x->destination_name, 'stage' => __(self::STAGES[$stage]),
                    'note' => $note ? trim($note) : '', 'tracking' => $tracking ?: $x->carrier_tracking ?: '',
                ], $order->public_id ? "/orders/{$order->public_id}" : null);
            } catch (\Throwable) {
            }
        }
    }

    /** For the customer's order page and the app: where the parcel abroad is. Null for local deliveries. */
    public static function forShipment(int $shipmentId): ?array
    {
        try {
            $x = DB::table('shipments as s')->join('orders as o', 'o.id', '=', 's.order_id')->join('cross_border_shipments as x', 'x.agreement_id', '=', 'o.agreement_id')
                ->join('cross_border_lanes as l', 'l.id', '=', 'x.lane_id')->where('s.id', $shipmentId)
                ->first(['x.stage', 'x.stage_at', 'x.note', 'x.carrier_tracking', 'x.receiver', 'l.destination_name', 'l.carrier_name', 'l.transit_days_min', 'l.transit_days_max']);
        } catch (\Throwable) {
            return null;
        }
        if (! $x) {
            return null;
        }
        $r = json_decode($x->receiver, true) ?: [];
        $order = array_keys(self::STAGES);

        return ['stage' => $x->stage, 'stage_label' => __(self::STAGES[$x->stage] ?? $x->stage), 'at' => $x->stage_at, 'note' => $x->note,
            'country' => $x->destination_name, 'carrier' => $x->carrier_name, 'tracking' => $x->carrier_tracking,
            'receiver' => trim(($r['name'] ?? '').', '.($r['city'] ?? ''), ', '), 'days' => [$x->transit_days_min, $x->transit_days_max],
            'steps' => array_map(fn ($k) => ['key' => $k, 'label' => __(self::STAGES[$k]), 'done' => $x->stage !== 'returned' && array_search($k, $order, true) <= array_search($x->stage, $order, true)],
                ['booked', 'at_hub', 'export_cleared', 'in_transit', 'import_cleared', 'delivered'])];
    }

    /** The hub board: parcels abroad that are not finished, oldest stage first. */
    public function board(int $operatorId, ?string $stage = null)
    {
        return DB::table('cross_border_shipments as x')->join('cross_border_lanes as l', 'l.id', '=', 'x.lane_id')
            ->join('agreements as a', 'a.id', '=', 'x.agreement_id')
            ->leftJoin('orders as o', 'o.agreement_id', '=', 'a.id')->leftJoin('shipments as s', 's.order_id', '=', 'o.id')
            ->leftJoin('users as u', 'u.id', '=', 'a.customer_id')
            ->where('l.operator_id', $operatorId)
            ->when($stage, fn ($q) => $q->where('x.stage', $stage), fn ($q) => $q->whereNotIn('x.stage', ['delivered', 'returned']))
            ->orderBy('x.stage_at')->limit(200)
            ->get(['x.*', 'l.destination_name', 'l.carrier_name', 'l.duties_paid_by', 'o.order_number', 's.status as local_status', 's.tracking_code', 'u.name as sender', 'a.status as agreement_status']);
    }

    /** Everything the commercial invoice needs. */
    public function invoice(int $id): ?array
    {
        $x = DB::table('cross_border_shipments as x')->join('cross_border_lanes as l', 'l.id', '=', 'x.lane_id')->join('agreements as a', 'a.id', '=', 'x.agreement_id')
            ->leftJoin('orders as o', 'o.agreement_id', '=', 'a.id')->leftJoin('users as u', 'u.id', '=', 'a.customer_id')
            ->where('x.id', $id)->first(['x.*', 'l.destination_name', 'l.carrier_name', 'l.duties_paid_by', 'l.operator_id', 'o.order_number', 'a.terms', 'a.customer_id', 'u.name as sender_name', 'u.email as sender_email']);
        if (! $x) {
            return null;
        }
        $terms = json_decode((string) $x->terms, true) ?: [];

        return ['x' => $x, 'receiver' => json_decode($x->receiver, true), 'items' => json_decode($x->declaration, true),
            'sender' => ['name' => $terms['pickup']['contact_name'] ?? $x->sender_name, 'line1' => $terms['pickup']['line1'] ?? '', 'phone' => $terms['pickup']['contact_phone'] ?? '', 'email' => $x->sender_email]];
    }
}
