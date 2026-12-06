<?php

namespace App\Modules\Warehouse;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Warehouses and the stock in them. Every change goes through move(), which locks the stock row, checks the
 * numbers (apply()) and writes an inventory_movements row, so the movement log always explains the shelf count.
 *
 *   on_hand   units physically in the warehouse
 *   reserved  units promised to deliveries that the driver has not collected yet
 *   available on_hand - reserved: what a new order can take
 */
class InventoryService
{
    public const KINDS = ['receive', 'adjust', 'reserve', 'release', 'pick', 'transfer_out', 'transfer_in', 'return'];

    public const KIND_LABELS = ['receive' => 'Received', 'adjust' => 'Stock count', 'reserve' => 'Reserved for a delivery', 'release' => 'Delivery cancelled',
        'pick' => 'Collected by driver', 'transfer_out' => 'Sent to another warehouse', 'transfer_in' => 'From another warehouse', 'return' => 'Returned to stock'];

    /**
     * Pure: the new [on_hand, reserved] after a movement. $qty is always positive here; the kind says which way.
     * Throws when the warehouse would hand out units it does not have.
     */
    public static function apply(int $onHand, int $reserved, string $kind, int $qty): array
    {
        if ($qty < 0 || ($qty === 0 && $kind !== 'adjust')) {
            throw new RuntimeException('Quantity must be more than zero.');
        }
        $available = $onHand - $reserved;
        switch ($kind) {
            case 'receive':
            case 'transfer_in':
            case 'return':
                return [$onHand + $qty, $reserved];
            case 'adjust': // $qty is the counted total
                if ($qty < $reserved) {
                    throw new RuntimeException("You counted {$qty}, but {$reserved} are promised to deliveries. Cancel those deliveries first, or recount.");
                }

                return [$qty, $reserved];
            case 'reserve':
                if ($qty > $available) {
                    throw new RuntimeException("Only {$available} available.");
                }

                return [$onHand, $reserved + $qty];
            case 'release':
                return [$onHand, max(0, $reserved - $qty)];
            case 'pick': // reserved units leave the building
                $fromReserved = min($qty, $reserved);
                if ($qty - $fromReserved > $available) {
                    throw new RuntimeException("Only {$onHand} on the shelf.");
                }

                return [$onHand - $qty, $reserved - $fromReserved];
            case 'transfer_out':
                if ($qty > $available) {
                    throw new RuntimeException("Only {$available} available to send.");
                }

                return [$onHand - $qty, $reserved];
        }
        throw new RuntimeException("Unknown stock movement {$kind}.");
    }

    /** Pure: units still reserved for a delivery, per "item:warehouse", from its movements. */
    public static function netReserved(iterable $movements): array
    {
        $net = [];
        foreach ($movements as $m) {
            $m = (object) $m;
            $k = $m->item_id.':'.$m->warehouse_id;
            $net[$k] = ($net[$k] ?? 0) + (int) $m->reserved_change;
        }

        return array_filter($net, fn ($v) => $v > 0);
    }

    // ------------------------------------------------------------------ warehouses

    public function warehouses(int $operatorId, bool $activeOnly = false)
    {
        return DB::table('warehouses')->where('operator_id', $operatorId)->when($activeOnly, fn ($q) => $q->where('active', true))->orderBy('name')->get();
    }

    public function saveWarehouse(int $operatorId, array $d, ?int $id = null): int
    {
        $row = ['name' => $d['name'], 'code' => strtoupper($d['code']), 'line1' => $d['line1'], 'lat' => $d['lat'], 'lng' => $d['lng'],
            'contact_name' => $d['contact_name'] ?? null, 'contact_phone' => $d['contact_phone'] ?? null, 'hours' => $d['hours'] ?? null,
            'active' => (bool) ($d['active'] ?? true), 'updated_at' => now()];
        $dupe = DB::table('warehouses')->where('operator_id', $operatorId)->where('code', $row['code'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists();
        if ($dupe) {
            throw new RuntimeException("Another warehouse already uses code {$row['code']}.");
        }
        if ($id) {
            DB::table('warehouses')->where('operator_id', $operatorId)->where('id', $id)->update($row);

            return $id;
        }

        return DB::table('warehouses')->insertGetId($row + ['public_id' => (string) Str::ulid(), 'operator_id' => $operatorId, 'created_at' => now()]);
    }

    // ------------------------------------------------------------------ items

    /** Find or create an item by SKU for this company (and merchant). */
    public function item(int $operatorId, ?int $merchantId, string $sku, ?array $create = null): ?object
    {
        $sku = trim($sku);
        $q = DB::table('inventory_items')->where('operator_id', $operatorId)->where('sku', $sku);
        $merchantId ? $q->where('merchant_id', $merchantId) : $q->whereNull('merchant_id');
        $item = $q->first();
        if (! $item && $create) {
            $id = DB::table('inventory_items')->insertGetId(['public_id' => (string) Str::ulid(), 'operator_id' => $operatorId, 'merchant_id' => $merchantId,
                'sku' => $sku, 'name' => $create['name'] ?? $sku, 'barcode' => $create['barcode'] ?? null, 'weight_g' => $create['weight_g'] ?? null,
                'reorder_level' => (int) ($create['reorder_level'] ?? 0), 'created_at' => now(), 'updated_at' => now()]);
            $item = DB::table('inventory_items')->find($id);
        }

        return $item;
    }

    public function updateItem(int $operatorId, int $itemId, array $d): void
    {
        DB::table('inventory_items')->where('operator_id', $operatorId)->where('id', $itemId)->update(array_intersect_key($d, array_flip(['name', 'barcode', 'weight_g', 'reorder_level', 'active'])) + ['updated_at' => now()]);
    }

    /** Stock lines, one per item per warehouse, newest activity first. Filter by warehouse, merchant and text. */
    public function stock(int $operatorId, ?int $warehouseId = null, ?int $merchantId = null, ?string $search = null, bool $ownerOnly = false)
    {
        return DB::table('inventory_items as i')
            ->leftJoin('inventory_stock as s', 's.item_id', '=', 'i.id')
            ->leftJoin('warehouses as w', 'w.id', '=', 's.warehouse_id')
            ->leftJoin('merchants as m', 'm.id', '=', 'i.merchant_id')
            ->where('i.operator_id', $operatorId)->where('i.active', true)
            ->when($warehouseId, fn ($q) => $q->where('s.warehouse_id', $warehouseId))
            ->when($merchantId || $ownerOnly, fn ($q) => $q->where('i.merchant_id', $merchantId))
            ->when($search, fn ($q) => $q->where(fn ($w) => $w->where('i.sku', 'ilike', "%{$search}%")->orWhere('i.name', 'ilike', "%{$search}%")->orWhere('i.barcode', $search)))
            ->orderBy('i.name')->orderBy('w.name')
            ->limit(500)
            ->get(['i.id as item_id', 'i.public_id', 'i.sku', 'i.name', 'i.barcode', 'i.reorder_level', 'i.weight_g', 'm.display_name as merchant',
                'w.id as warehouse_id', 'w.name as warehouse', 'w.code as warehouse_code', 's.on_hand', 's.reserved', 's.bin']);
    }

    /** Items whose available units across all warehouses are at or below their reorder level. */
    public function lowStock(int $operatorId, ?int $merchantId = null, bool $merchantOnly = false)
    {
        return DB::table('inventory_items as i')->leftJoin('inventory_stock as s', 's.item_id', '=', 'i.id')
            ->where('i.operator_id', $operatorId)->where('i.active', true)->where('i.reorder_level', '>', 0)
            ->when($merchantOnly, fn ($q) => $q->where('i.merchant_id', $merchantId))
            ->groupBy('i.id', 'i.sku', 'i.name', 'i.reorder_level', 'i.merchant_id')
            ->havingRaw('COALESCE(SUM(s.on_hand - s.reserved), 0) <= i.reorder_level')
            ->orderBy('i.name')
            ->get(['i.id', 'i.sku', 'i.name', 'i.reorder_level', 'i.merchant_id', DB::raw('COALESCE(SUM(s.on_hand - s.reserved), 0) as available')]);
    }

    public function movements(int $operatorId, ?int $warehouseId = null, ?int $itemId = null, int $limit = 100)
    {
        return DB::table('inventory_movements as v')->join('inventory_items as i', 'i.id', '=', 'v.item_id')->join('warehouses as w', 'w.id', '=', 'v.warehouse_id')
            ->leftJoin('users as u', 'u.id', '=', 'v.user_id')
            ->where('i.operator_id', $operatorId)
            ->when($warehouseId, fn ($q) => $q->where('v.warehouse_id', $warehouseId))
            ->when($itemId, fn ($q) => $q->where('v.item_id', $itemId))
            ->orderByDesc('v.id')->limit($limit)
            ->get(['v.*', 'i.sku', 'i.name as item', 'w.code as warehouse_code', 'u.name as by']);
    }

    // ------------------------------------------------------------------ movements

    /** One stock change, locked and logged. Returns the new [on_hand, reserved]. */
    public function move(int $itemId, int $warehouseId, string $kind, int $qty, array $meta = []): array
    {
        return DB::transaction(function () use ($itemId, $warehouseId, $kind, $qty, $meta) {
            DB::table('inventory_stock')->insertOrIgnore(['item_id' => $itemId, 'warehouse_id' => $warehouseId, 'on_hand' => 0, 'reserved' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('inventory_stock')->where('item_id', $itemId)->where('warehouse_id', $warehouseId)->lockForUpdate()->first();
            [$onHand, $reserved] = self::apply((int) $row->on_hand, (int) $row->reserved, $kind, $qty);
            DB::table('inventory_stock')->where('id', $row->id)->update(['on_hand' => $onHand, 'reserved' => $reserved, 'updated_at' => now()]
                + (array_key_exists('bin', $meta) && $meta['bin'] !== null ? ['bin' => $meta['bin']] : []));
            DB::table('inventory_movements')->insert([
                'item_id' => $itemId, 'warehouse_id' => $warehouseId, 'kind' => $kind,
                'qty' => $onHand - (int) $row->on_hand, 'reserved_change' => $reserved - (int) $row->reserved,
                'agreement_id' => $meta['agreement_id'] ?? null, 'reference' => $meta['reference'] ?? null, 'note' => $meta['note'] ?? null,
                'user_id' => $meta['user_id'] ?? null, 'created_at' => now(),
            ]);

            return [$onHand, $reserved];
        });
    }

    public function transfer(int $itemId, int $from, int $to, int $qty, ?int $userId, ?string $note = null): void
    {
        if ($from === $to) {
            throw new RuntimeException('Pick two different warehouses.');
        }
        DB::transaction(function () use ($itemId, $from, $to, $qty, $userId, $note) {
            $ref = 'TR-'.strtoupper(Str::random(6));
            $this->move($itemId, $from, 'transfer_out', $qty, ['user_id' => $userId, 'reference' => $ref, 'note' => $note]);
            $this->move($itemId, $to, 'transfer_in', $qty, ['user_id' => $userId, 'reference' => $ref, 'note' => $note]);
        });
    }

    // ------------------------------------------------------------------ deliveries from stock

    /**
     * Resolve a merchant's "ship from stock" request: the warehouse and the SKU lines.
     * @param array<int, array{sku:string, qty:int}> $lines
     * @return array{warehouse: object, lines: array<int, array{item_id:int, qty:int, sku:string}>, weight_g:int}
     */
    public function resolve(string $warehouseRef, ?int $merchantId, array $lines): array
    {
        $w = DB::table('warehouses')->where('active', true)->where(fn ($q) => $q->where('public_id', $warehouseRef)->orWhere('code', strtoupper($warehouseRef)))->first();
        if (! $w) {
            throw new RuntimeException("No warehouse {$warehouseRef}.");
        }
        $out = [];
        $weight = 0;
        foreach ($lines as $l) {
            $item = $this->item((int) $w->operator_id, $merchantId, (string) $l['sku']);
            if (! $item || ! $item->active) {
                throw new RuntimeException("Unknown SKU {$l['sku']} at {$w->code}.");
            }
            $out[] = ['item_id' => (int) $item->id, 'qty' => (int) $l['qty'], 'sku' => $item->sku];
            $weight += (int) $item->weight_g * (int) $l['qty'];
        }

        return ['warehouse' => $w, 'lines' => $out, 'weight_g' => $weight];
    }

    /** Hold the units for a delivery. Call inside the transaction that creates it, so a shortage stops the booking. */
    public function reserve(int $agreementId, int $warehouseId, array $lines, ?string $reference = null): void
    {
        $before = $this->available(array_column($lines, 'item_id'));
        foreach ($lines as $l) {
            try {
                $this->move($l['item_id'], $warehouseId, 'reserve', $l['qty'], ['agreement_id' => $agreementId, 'reference' => $reference]);
            } catch (RuntimeException $e) {
                throw new RuntimeException('Not enough stock of '.($l['sku'] ?? 'an item').': '.$e->getMessage());
            }
        }
        $this->warnLow($before);
    }

    /** The driver collected the parcel: reserved units leave the shelf. Safe to call twice. */
    public function pickFor(int $agreementId, ?string $reference = null): void
    {
        $this->settle($agreementId, 'pick', $reference);
    }

    /** The delivery was cancelled before collection: the units go back to available. Safe to call twice. */
    public function releaseFor(int $agreementId, ?string $reference = null): void
    {
        $this->settle($agreementId, 'release', $reference);
    }

    /**
     * Give back stock held for bookings that will never ship: cancelled, or left unpaid for a day.
     * Runs every 15 minutes (routes/console.php).
     */
    public function releaseStale(): int
    {
        $held = DB::table('inventory_movements')->whereNotNull('agreement_id')->groupBy('agreement_id')->havingRaw('SUM(reserved_change) > 0')->pluck('agreement_id');
        $n = 0;
        foreach ($held as $agreementId) {
            $a = DB::table('agreements')->where('id', $agreementId)->first(['status', 'created_at']);
            $hasOrder = DB::table('orders')->where('agreement_id', $agreementId)->exists();
            $stale = ! $a || $a->status === 'cancelled' || (! $hasOrder && \Illuminate\Support\Carbon::parse($a->created_at)->lt(now()->subDay()));
            if ($stale) {
                $this->releaseFor((int) $agreementId, 'unpaid or cancelled');
                $n++;
            }
        }

        return $n;
    }

    private function settle(int $agreementId, string $kind, ?string $reference): void
    {
        $rows = DB::table('inventory_movements')->where('agreement_id', $agreementId)->get(['item_id', 'warehouse_id', 'reserved_change']);
        foreach (self::netReserved($rows) as $key => $qty) {
            [$item, $warehouse] = array_map('intval', explode(':', $key));
            $this->move($item, $warehouse, $kind, $qty, ['agreement_id' => $agreementId, 'reference' => $reference]);
        }
    }

    /** item_id => units available across all warehouses. */
    public function available(array $itemIds): array
    {
        return DB::table('inventory_stock')->whereIn('item_id', $itemIds)->groupBy('item_id')
            ->selectRaw('item_id, SUM(on_hand - reserved) as available')->pluck('available', 'item_id')->map(fn ($v) => (int) $v)->all() + array_fill_keys($itemIds, 0);
    }

    /** Tell the merchant (or the company, for its own goods) when an item has just dropped to its reorder level. */
    private function warnLow(array $before): void
    {
        $items = DB::table('inventory_items as i')->leftJoin('inventory_stock as s', 's.item_id', '=', 'i.id')->whereIn('i.id', array_keys($before))->where('i.reorder_level', '>', 0)
            ->groupBy('i.id', 'i.sku', 'i.name', 'i.reorder_level', 'i.merchant_id', 'i.operator_id')
            ->havingRaw('COALESCE(SUM(s.on_hand - s.reserved), 0) <= i.reorder_level')
            ->get(['i.id', 'i.sku', 'i.name', 'i.merchant_id', 'i.operator_id', DB::raw('COALESCE(SUM(s.on_hand - s.reserved), 0) as available')]);
        foreach ($items as $i) {
            if (($before[$i->id] ?? 0) <= $i->reorder_level) {
                continue; // already low before this order: warned then
            }
            $op = $i->merchant_id ? DB::table('merchants')->where('id', $i->merchant_id)->value('operator_id') : $i->operator_id;
            $users = DB::table('operator_members')->where('operator_id', $op)->whereIn('role', ['owner', 'admin'])->where('status', 'active')->pluck('user_id');
            foreach ($users as $u) {
                try {
                    app(\App\Modules\Notifications\NotificationService::class)->notify((int) $u, 'inventory.low_stock', ['sku' => $i->sku, 'name' => $i->name, 'available' => (int) $i->available]);
                } catch (\Throwable) {
                }
            }
        }
    }
}
