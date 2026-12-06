<?php

namespace App\Modules\Franchise;

use Illuminate\Support\Facades\DB;

/**
 * Franchises: operators of type "franchise" that run deliveries under the brand in their own territory (a city).
 * This builds the side-by-side numbers Ops compares them on, and the settings Ops can change.
 */
class FranchiseReport
{
    /** Share of delivered jobs a franchise should hit; below this the row is flagged. */
    public const SUCCESS_TARGET = 0.95;

    /** One row per franchise for the last $days days. */
    public function rows(int $days = 30): array
    {
        $since = now()->subDays($days);
        $ops = DB::table('operators as o')->leftJoin('cities as c', 'c.id', '=', 'o.home_city_id')
            ->where('o.type', 'franchise')->whereNull('o.deleted_at')
            ->orderBy('o.display_name')
            ->get(['o.id', 'o.public_id', 'o.display_name', 'o.legal_name', 'o.status', 'o.commission_bp', 'o.payout_schedule',
                'o.home_city_id', 'o.default_currency', 'c.name as city']);
        if ($ops->isEmpty()) {
            return [];
        }
        $ids = $ops->pluck('id')->all();

        $jobs = DB::table('shipments')->whereIn('operator_id', $ids)->where('created_at', '>=', $since)->where('is_test', false)
            ->groupBy('operator_id')
            ->selectRaw("operator_id,
                count(*) filter (where status = 'delivered') as delivered,
                count(*) filter (where status in ('failed_attempt','returned','lost','damaged')) as failed,
                count(*) filter (where status = 'delivered' and deliver_by is not null and delivered_at <= deliver_by) as on_time,
                count(*) filter (where status = 'delivered' and deliver_by is not null) as timed")
            ->get()->keyBy('operator_id');

        $money = DB::table('orders')->whereIn('operator_id', $ids)->where('created_at', '>=', $since)
            ->whereNotIn('status', ['cancelled', 'draft'])
            ->groupBy('operator_id')->selectRaw('operator_id, sum(total) as gross, count(*) as orders')
            ->get()->keyBy('operator_id');

        $drivers = DB::table('driver_profiles')->whereIn('operator_id', $ids)->where('status', 'active')
            ->groupBy('operator_id')->selectRaw("operator_id, count(*) as total, count(*) filter (where availability in ('online','on_job')) as online")
            ->get()->keyBy('operator_id');

        return $ops->map(function ($o) use ($jobs, $money, $drivers) {
            $j = $jobs[$o->id] ?? null;
            $m = $money[$o->id] ?? null;
            $d = $drivers[$o->id] ?? null;

            return self::row($o, [
                'delivered' => (int) ($j->delivered ?? 0), 'failed' => (int) ($j->failed ?? 0),
                'on_time' => (int) ($j->on_time ?? 0), 'timed' => (int) ($j->timed ?? 0),
                'gross' => (int) ($m->gross ?? 0), 'orders' => (int) ($m->orders ?? 0),
                'drivers' => (int) ($d->total ?? 0), 'online' => (int) ($d->online ?? 0),
            ]);
        })->all();
    }

    /** Pure maths for one row, kept separate so it can be tested without a database. */
    public static function row(object $o, array $n): array
    {
        $done = $n['delivered'] + $n['failed'];
        $success = $done ? $n['delivered'] / $done : null;

        return [
            'id' => $o->id, 'public_id' => $o->public_id, 'name' => $o->display_name, 'legal_name' => $o->legal_name,
            'status' => $o->status, 'city' => $o->city ?? null, 'city_id' => $o->home_city_id,
            'commission_bp' => (int) $o->commission_bp, 'payout_schedule' => $o->payout_schedule, 'currency' => $o->default_currency,
            'orders' => $n['orders'], 'delivered' => $n['delivered'], 'failed' => $n['failed'],
            'success' => $success, 'on_time' => $n['timed'] ? $n['on_time'] / $n['timed'] : null,
            'gross' => $n['gross'], 'royalty' => self::royalty($n['gross'], (int) $o->commission_bp),
            'drivers' => $n['drivers'], 'online' => $n['online'],
            'flag' => $success !== null && $done >= 10 && $success < self::SUCCESS_TARGET,
        ];
    }

    /** The brand's share of a franchise's takings: commission in basis points (1000 = 10%). */
    public static function royalty(int $gross, int $bp): int
    {
        return intdiv($gross * $bp, 10000);
    }

    /** Totals across all franchises. */
    public static function totals(array $rows): array
    {
        $c = collect($rows);
        $delivered = $c->sum('delivered');
        $failed = $c->sum('failed');

        return ['count' => $c->count(), 'active' => $c->where('status', 'active')->count(), 'orders' => $c->sum('orders'),
            'gross' => $c->sum('gross'), 'royalty' => $c->sum('royalty'), 'drivers' => $c->sum('drivers'),
            'success' => $delivered + $failed ? $delivered / ($delivered + $failed) : null];
    }

    /** Ops changes a franchise's territory, royalty and payout schedule. One franchise per city. */
    public function update(int $operatorId, array $data): void
    {
        $taken = $data['city_id'] ? DB::table('operators')->where('type', 'franchise')->whereNull('deleted_at')
            ->where('home_city_id', $data['city_id'])->where('id', '!=', $operatorId)->value('display_name') : null;
        if ($taken) {
            throw \Illuminate\Validation\ValidationException::withMessages(['city_id' => "{$taken} already runs that city."]);
        }
        DB::table('operators')->where('id', $operatorId)->where('type', 'franchise')->update([
            'home_city_id' => $data['city_id'] ?: null, 'commission_bp' => (int) $data['commission_bp'],
            'payout_schedule' => $data['payout_schedule'], 'updated_at' => now(),
        ]);
    }

    /** Turn an existing company provider into a franchise (or back). */
    public function setFranchise(int $operatorId, bool $on): void
    {
        DB::table('operators')->where('id', $operatorId)->whereIn('type', $on ? ['company'] : ['franchise'])
            ->update(['type' => $on ? 'franchise' : 'company', 'updated_at' => now()]);
    }

    /** Companies that could be made franchises. */
    public function candidates()
    {
        return DB::table('operators')->where('type', 'company')->whereNull('deleted_at')->whereIn('status', ['active', 'pending'])
            ->orderBy('display_name')->pluck('display_name', 'id');
    }
}
