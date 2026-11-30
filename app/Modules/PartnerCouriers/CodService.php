<?php

namespace App\Modules\PartnerCouriers;

use App\Modules\Payments\Ledger\AccountResolver;
use App\Modules\Payments\Ledger\InsufficientFunds;
use App\Modules\Payments\Ledger\LedgerPoster;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Cash on delivery: money a rider collects at the door (goods on pay-on-delivery orders, and the delivery fee
 * when the receiver pays it).
 *
 *   collected   recorded when the drop-off is completed; the courier company owes it, due within 24 hours
 *   settled     from the company's wallet automatically (at drop-off and every 15 minutes), or by a bank
 *               transfer that staff confirm. Either way the full amount goes to the wallet of whoever placed
 *               the order (for partner-API orders: the merchant's account)
 *   overdue     past the deadline: the company gets no new cash-on-delivery jobs until it settles (its riders'
 *               "accepts cash" switch is turned off, and turned back on once everything is paid)
 *
 * Everything runs from sweep() (php artisan cod:sweep, every minute), so the delivery and dispatch code is untouched.
 *
 * Ledger (kobo, balanced, idempotent per collection):
 *   wallet deduction   debit operator_wallet (company)   credit customer wallet (order owner)
 *   bank deposit       debit cod_clearing (cash in bank) credit customer wallet (order owner)
 */
class CodService
{
    public const REMIT_HOURS = 24;

    private const OPEN = ['collected', 'overdue'];

    public function __construct(private AccountResolver $accounts, private LedgerPoster $ledger)
    {
    }

    /** Called when the drop-off is completed. Safe to call twice. Returns the collection id, or null when there is no cash. */
    public function recordCollection(int $shipmentId, int $driverProfileId): ?int
    {
        $s = DB::table('shipments')->where('id', $shipmentId)->first(['id', 'operator_id', 'requires_cod', 'cod_amount']);
        if (! $s || ! $s->requires_cod || (int) $s->cod_amount <= 0) {
            return null;
        }
        $existing = DB::table('cod_collections')->where('shipment_id', $shipmentId)->value('id');
        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('cod_collections')->insertGetId([
            'shipment_id' => $shipmentId, 'driver_profile_id' => $driverProfileId, 'operator_id' => (int) $s->operator_id,
            'amount' => (int) $s->cod_amount, 'collected_at' => now(), 'remit_due_at' => now()->addHours(self::REMIT_HOURS),
            'status' => 'collected', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Settle from the courier company's wallet. False (and nothing changes) when the wallet is short. */
    public function settleFromWallet(int $collectionId): bool
    {
        try {
            return DB::transaction(function () use ($collectionId) {
                $c = DB::table('cod_collections')->where('id', $collectionId)->lockForUpdate()->first();
                if (! $c || ! in_array($c->status, self::OPEN, true)) {
                    return false;
                }
                $companyWallet = $this->accounts->wallet('operator', (int) $c->operator_id, (int) $c->operator_id);
                if ((int) DB::table('ledger_accounts')->where('id', $companyWallet)->value('balance') < (int) $c->amount) {
                    return false;
                }
                $this->post($c, $companyWallet, 'wallet_deduction');
                $this->markRemitted($c, 'wallet_deduction');

                return true;
            });
        } catch (InsufficientFunds) {
            return false;
        }
    }

    /** Staff confirm the company paid the cash into the platform's bank account. */
    public function confirmBankDeposit(int $collectionId, int $staffId, ?string $proof = null): void
    {
        DB::transaction(function () use ($collectionId, $staffId, $proof) {
            $c = DB::table('cod_collections')->where('id', $collectionId)->lockForUpdate()->first();
            if (! $c) {
                throw new RuntimeException('Cash collection not found.');
            }
            if (! in_array($c->status, self::OPEN, true)) {
                throw new RuntimeException("This cash collection is already {$c->status}.");
            }
            $this->post($c, $this->accounts->platform('cod_clearing'), 'bank_deposit', $staffId);
            $this->markRemitted($c, 'bank_deposit', $proof);
        });
    }

    /** Platform setting holding the riders switched off per overdue company: {"<operator_id>": [driver_profile_id, …]}. */
    private const BLOCK_KEY = 'cod.blocked_drivers';

    /**
     * Every minute. Each step is independent and safe to repeat.
     *
     * @return array{marked:int, recorded:int, settled:int, overdue:int, blocked:int, unblocked:int}
     */
    public function sweep(): array
    {
        $r = ['marked' => 0, 'recorded' => 0, 'settled' => 0, 'overdue' => 0, 'blocked' => 0, 'unblocked' => 0];
        foreach (['markCashJobs' => 'marked', 'recordDelivered' => 'recorded', 'settleOpen' => 'settled', 'markOverdue' => 'overdue'] as $step => $key) {
            try {
                $r[$key] = $this->{$step}();
            } catch (Throwable $e) {
                Log::error("cod:sweep {$step} failed: {$e->getMessage()}");
            }
        }
        try {
            [$r['blocked'], $r['unblocked']] = $this->refreshBlocks();
        } catch (Throwable $e) {
            Log::error("cod:sweep refreshBlocks failed: {$e->getMessage()}");
        }

        return $r;
    }

    /** Partner orders paid later (payment link) get their cash amount once the shipment exists. */
    public function markCashJobs(): int
    {
        $rows = DB::table('shipments as s')->join('orders as o', 'o.id', '=', 's.order_id')->join('agreements as a', 'a.id', '=', 'o.agreement_id')
            ->where('s.requires_cod', false)->whereNotIn('s.status', ['delivered', 'cancelled', 'returned'])
            ->whereNotNull('o.merchant_id')->whereRaw("COALESCE((a.terms->>'cod_collect')::bigint, 0) > 0")
            ->limit(500)->get(['s.id', 's.order_id', DB::raw("(a.terms->>'cod_collect')::bigint AS collect")]);
        foreach ($rows as $row) {
            DB::table('shipments')->where('id', $row->id)->update(['requires_cod' => true, 'cod_amount' => (int) $row->collect, 'updated_at' => now()]);
            DB::table('orders')->where('id', $row->order_id)->update(['cod_amount' => (int) $row->collect, 'updated_at' => now()]);
        }

        return $rows->count();
    }

    /** Delivered cash jobs without a collection record: record what the rider collected. */
    public function recordDelivered(): int
    {
        $n = 0;
        $rows = DB::table('shipments as s')->where('s.status', 'delivered')->where('s.requires_cod', true)->where('s.cod_amount', '>', 0)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('cod_collections as c')->whereColumn('c.shipment_id', 's.id'))
            ->limit(500)->pluck('s.id');
        foreach ($rows as $shipmentId) {
            $driver = DB::table('assignments')->where('shipment_id', $shipmentId)
                ->orderByRaw("CASE WHEN status = 'completed' THEN 0 ELSE 1 END")->orderByDesc('id')->value('driver_profile_id');
            if ($driver && $this->recordCollection((int) $shipmentId, (int) $driver)) {
                $n++;
            }
        }

        return $n;
    }

    public function settleOpen(): int
    {
        $settled = 0;
        foreach (DB::table('cod_collections')->whereIn('status', self::OPEN)->orderBy('remit_due_at')->limit(500)->pluck('id') as $id) {
            if ($this->settleFromWallet((int) $id)) {
                $settled++;
            }
        }

        return $settled;
    }

    public function markOverdue(): int
    {
        return DB::table('cod_collections')->where('status', 'collected')->where('remit_due_at', '<', now())
            ->update(['status' => 'overdue', 'updated_at' => now()]);
    }

    /**
     * Overdue companies: switch off "accepts cash" on their riders (dispatch already skips riders who don't take cash),
     * remembering who was switched off. Once a company has nothing overdue, switch exactly those riders back on.
     *
     * @return array{0:int, 1:int} riders blocked, riders unblocked
     */
    public function refreshBlocks(): array
    {
        return DB::transaction(function () {
            $row = DB::table('platform_settings')->whereNull('operator_id')->where('key', self::BLOCK_KEY)->lockForUpdate()->first();
            $blocked = $row ? (json_decode((string) $row->value, true) ?: []) : [];
            $overdue = DB::table('cod_collections')->where('status', 'overdue')->distinct()->pluck('operator_id')->map(fn ($i) => (string) $i)->all();
            $on = $off = 0;

            foreach ($overdue as $op) {
                $ids = DB::table('driver_profiles')->where('operator_id', (int) $op)->where('accepts_cod', true)->pluck('id')->map(fn ($i) => (int) $i)->all();
                if ($ids) {
                    DB::table('driver_profiles')->whereIn('id', $ids)->update(['accepts_cod' => false, 'updated_at' => now()]);
                    $blocked[$op] = array_values(array_unique(array_merge($blocked[$op] ?? [], $ids)));
                    $off += count($ids);
                }
            }
            foreach (array_keys($blocked) as $op) {
                if (! in_array((string) $op, $overdue, true)) {
                    $on += DB::table('driver_profiles')->whereIn('id', $blocked[$op])->update(['accepts_cod' => true, 'updated_at' => now()]);
                    unset($blocked[$op]);
                }
            }

            if ($off || $on) {
                $value = json_encode((object) $blocked);
                $row
                    ? DB::table('platform_settings')->where('id', $row->id)->update(['value' => $value, 'updated_at' => now()])
                    : DB::table('platform_settings')->insert(['operator_id' => null, 'scope' => 'global', 'key' => self::BLOCK_KEY, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
            }

            return [$off, $on];
        });
    }

    /** A company with overdue cash gets no new cash-on-delivery jobs. */
    public function hasOverdue(int $operatorId): bool
    {
        return DB::table('cod_collections')->where('operator_id', $operatorId)->where('status', 'overdue')->exists();
    }

    /** @return int[] companies with overdue cash, among the given ones (one query) */
    public function overdueOperators(array $operatorIds): array
    {
        if (! $operatorIds) {
            return [];
        }

        return DB::table('cod_collections')->whereIn('operator_id', $operatorIds)->where('status', 'overdue')
            ->distinct()->pluck('operator_id')->map(fn ($i) => (int) $i)->all();
    }

    // ── Internals ────────────────────────────────────────────────────────────

    private function post(object $c, int $fromAccount, string $method, ?int $staffId = null): void
    {
        $order = DB::table('shipments as s')->join('orders as o', 'o.id', '=', 's.order_id')
            ->where('s.id', $c->shipment_id)->first(['o.id', 'o.customer_id', 'o.order_number']);
        if (! $order || ! $order->customer_id) {
            throw new RuntimeException("No order owner to credit for cash collection {$c->id}.");
        }

        $this->ledger->post("cod-remit-{$c->id}", [
            'operator_id' => (int) $c->operator_id,
            'kind' => 'cod_remitted',
            'reference_type' => 'cod_collection',
            'reference_id' => (int) $c->id,
            'description' => "Cash on delivery for order {$order->order_number} ({$method})",
            'posted_by' => $staffId,
        ], [
            ['account_id' => $fromAccount, 'direction' => 'debit', 'amount' => (int) $c->amount],
            ['account_id' => $this->accounts->wallet('customer', (int) $order->customer_id, 1), 'direction' => 'credit', 'amount' => (int) $c->amount],
        ]);
    }

    private function markRemitted(object $c, string $method, ?string $proof = null): void
    {
        DB::table('cod_collections')->where('id', $c->id)->update(array_filter([
            'status' => 'remitted', 'remitted_at' => now(), 'remit_method' => $method, 'cash_proof' => $proof, 'updated_at' => now(),
        ], fn ($v) => $v !== null));
    }
}
