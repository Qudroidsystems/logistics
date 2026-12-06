<?php

namespace App\Modules\Drivers;

use App\Modules\Notifications\NotificationService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Each driver's weekly earnings statement (Monday to Sunday, local time): the jobs they finished and what each paid,
 * money withdrawn that week, and the wallet balance now. Emailed every Monday and kept in the app and on the web.
 */
class DriverStatements
{
    public function __construct(private NotificationService $notifications) {}

    /** [start, end) of the week holding $day, local Monday 00:00, as UTC instants. */
    public static function week(CarbonImmutable|string $day): array
    {
        $d = (is_string($day) ? CarbonImmutable::parse($day, config('app.timezone')) : $day)->setTimezone(config('app.timezone'))->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();

        return [$d->utc(), $d->addWeek()->utc()];
    }

    /** @return array{week:string, label:string, jobs:array, count:int, earned:int, withdrawn:int, wallet:int} */
    public function build(int $driverId, string $weekStart): array
    {
        [$from, $to] = self::week($weekStart);
        $jobs = DB::table('assignments as a')->join('shipments as s', 's.id', '=', 'a.shipment_id')->join('orders as o', 'o.id', '=', 's.order_id')
            ->where('a.driver_profile_id', $driverId)->where('a.status', 'completed')->where('a.completed_at', '>=', $from)->where('a.completed_at', '<', $to)
            ->orderBy('a.completed_at')->get(['o.order_number', 's.tracking_code', 'a.completed_at', 'a.payout_amount']);
        $userId = (int) DB::table('driver_profiles')->where('id', $driverId)->value('user_id');
        $withdrawn = (int) DB::table('payout_requests as p')->join('wallets as w', 'w.id', '=', 'p.wallet_id')
            ->where(['w.owner_type' => 'customer', 'w.owner_id' => $userId])->where('p.status', 'paid')
            ->where('p.updated_at', '>=', $from)->where('p.updated_at', '<', $to)->sum('p.amount');
        $local = $from->setTimezone(config('app.timezone'));

        return [
            'week' => $local->format('Y-m-d'), 'label' => $local->format('j M').' – '.$local->addDays(6)->format('j M Y'),
            'jobs' => $jobs->all(), 'count' => $jobs->count(), 'earned' => (int) $jobs->sum('payout_amount'), 'withdrawn' => $withdrawn,
            'wallet' => $userId ? (int) app(\App\Modules\Payments\WalletService::class)->balance($userId) : 0,
        ];
    }

    /** The last $n weeks with jobs, newest first: [{week, label, count, earned}]. */
    public function recent(int $driverId, int $n = 12): array
    {
        $out = [];
        $start = self::week(CarbonImmutable::now())[0];
        for ($i = 0; $i < $n; $i++) {
            $from = $start->subWeeks($i);
            $row = DB::table('assignments')->where('driver_profile_id', $driverId)->where('status', 'completed')
                ->where('completed_at', '>=', $from)->where('completed_at', '<', $from->addWeek())->selectRaw('count(*) n, coalesce(sum(payout_amount),0) s')->first();
            if ((int) $row->n > 0) {
                $l = $from->setTimezone(config('app.timezone'));
                $out[] = ['week' => $l->format('Y-m-d'), 'label' => $l->format('j M').' – '.$l->addDays(6)->format('j M'), 'count' => (int) $row->n, 'earned' => (int) $row->s,
                    'earned_text' => Money::format((int) $row->s, true)];
            }
        }

        return $out;
    }

    /** Monday morning: email last week's statement to every driver who finished a job. Returns how many. */
    public function sendLastWeek(): int
    {
        $last = CarbonImmutable::now(config('app.timezone'))->subWeek();
        [$from, $to] = self::week($last);
        $drivers = DB::table('assignments')->where('status', 'completed')->where('completed_at', '>=', $from)->where('completed_at', '<', $to)->distinct()->pluck('driver_profile_id');
        $n = 0;
        foreach ($drivers as $id) {
            $s = $this->build((int) $id, $last->format('Y-m-d'));
            $userId = (int) DB::table('driver_profiles')->where('id', $id)->value('user_id');
            if (! $userId || ! $s['count']) {
                continue;
            }
            $this->notifications->notify($userId, 'driver.weekly_statement', ['week' => $s['label'], 'jobs' => $s['count'], 'earned' => Money::format($s['earned'], true),
                'wallet' => Money::format($s['wallet'], true)], '/driver/statements/'.$s['week']);
            $n++;
        }

        return $n;
    }
}
