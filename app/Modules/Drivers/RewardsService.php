<?php

namespace App\Modules\Drivers;

use App\Modules\Notifications\NotificationService;
use App\Modules\Payments\Ledger\AccountResolver;
use App\Modules\Payments\Ledger\LedgerPoster;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Driver rewards a company runs for its own drivers (incentive_campaigns / incentive_progress), plus badges and a
 * weekly leaderboard. Two kinds:
 *   quest     finish {target} jobs between the start and end: a one-off bonus.
 *   peak_hour every job finished in the chosen hours (and days) earns the bonus.
 * Bonuses are paid from the company's wallet into the driver's wallet, once each (idempotent), up to the budget.
 * The hourly run (rewards:run) works progress out from finished jobs, so nothing on the job path changes.
 */
class RewardsService
{
    public const TYPES = ['quest' => 'Quest: finish a number of jobs', 'peak_hour' => 'Busy hours: a bonus on every job in chosen hours'];

    /** Jobs finished in total → badge. */
    public const MILESTONES = [10 => 'First 10', 50 => '50 deliveries', 100 => 'Century', 250 => '250 club', 500 => '500 club', 1000 => 'Legend'];

    public function __construct(private LedgerPoster $ledger, private AccountResolver $accounts, private NotificationService $notifications) {}

    public function create(int $operatorId, array $d): int
    {
        if (! isset(self::TYPES[$d['type'] ?? ''])) {
            throw new RuntimeException('Choose the kind of reward.');
        }
        $from = CarbonImmutable::parse($d['valid_from'], config('app.timezone'))->startOfDay();
        $to = CarbonImmutable::parse($d['valid_to'], config('app.timezone'))->endOfDay();
        if ($to->lessThanOrEqualTo($from)) {
            throw new RuntimeException('The end must be after the start.');
        }
        $reward = (int) $d['reward'];
        if ($reward <= 0) {
            throw new RuntimeException('Set the bonus amount.');
        }
        $criteria = $d['type'] === 'quest'
            ? ['target' => max(1, (int) ($d['target'] ?? 0))]
            : ['hours' => array_values(array_unique(array_map('intval', (array) ($d['hours'] ?? [])))), 'days' => array_values(array_map('intval', (array) ($d['days'] ?? [1, 2, 3, 4, 5, 6, 7])))];
        if ($d['type'] === 'peak_hour' && ! $criteria['hours']) {
            throw new RuntimeException('Pick the hours the bonus applies to.');
        }

        return (int) DB::table('incentive_campaigns')->insertGetId([
            'operator_id' => $operatorId, 'type' => $d['type'], 'name' => mb_substr(trim((string) $d['name']), 0, 120), 'criteria' => json_encode($criteria),
            'reward' => $reward, 'budget' => ! empty($d['budget']) ? (int) $d['budget'] : null, 'zone_ids' => null,
            'valid_from' => $from->utc(), 'valid_to' => $to->utc(), 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function end(int $operatorId, int $campaignId): void
    {
        DB::table('incentive_campaigns')->where(['id' => $campaignId, 'operator_id' => $operatorId])->update(['active' => false, 'valid_to' => now(), 'updated_at' => now()]);
    }

    /** The company's rewards with totals, newest first. */
    public function list(int $operatorId): array
    {
        return DB::table('incentive_campaigns as c')->where('c.operator_id', $operatorId)->orderByDesc('c.id')->limit(50)
            ->get()->map(function ($c) {
                $p = DB::table('incentive_progress')->where('campaign_id', $c->id)->selectRaw('count(*) n, coalesce(sum(earned),0) earned, count(*) filter (where earned > 0) winners')->first();

                return array_merge((array) $c, ['criteria' => json_decode($c->criteria, true) ?: [], 'drivers' => (int) $p->n, 'paid' => (int) $p->earned, 'winners' => (int) $p->winners,
                    'running' => $c->active && now()->between($c->valid_from, $c->valid_to)]);
            })->all();
    }

    /** Pure: does a job finished at $at (local time) fall in a busy-hours reward? */
    public static function inHours(CarbonImmutable $at, array $criteria): bool
    {
        $l = $at->setTimezone(config('app.timezone'));

        return in_array((int) $l->format('G'), (array) ($criteria['hours'] ?? []), true) && in_array((int) $l->format('N'), (array) ($criteria['days'] ?? [1, 2, 3, 4, 5, 6, 7]), true);
    }

    /** Hourly: progress from finished jobs, and bonuses paid. Returns the number of bonuses paid this run. */
    public function run(): int
    {
        $paid = 0;
        $campaigns = DB::table('incentive_campaigns')->where('active', true)->where('valid_from', '<=', now())->where('valid_to', '>=', now()->subDay())->get();
        foreach ($campaigns as $c) {
            $criteria = json_decode($c->criteria, true) ?: [];
            $jobs = DB::table('assignments as a')->join('driver_profiles as d', 'd.id', '=', 'a.driver_profile_id')
                ->where('d.operator_id', $c->operator_id)->where('a.status', 'completed')
                ->where('a.completed_at', '>=', $c->valid_from)->where('a.completed_at', '<=', $c->valid_to)
                ->get(['a.id', 'a.driver_profile_id', 'a.completed_at', 'd.user_id']);
            foreach ($jobs->groupBy('driver_profile_id') as $driverId => $rows) {
                $userId = (int) $rows->first()->user_id;
                if ($c->type === 'quest') {
                    $progress = $rows->count();
                    $this->progress((int) $c->id, (int) $driverId, $progress);
                    if ($progress >= (int) ($criteria['target'] ?? PHP_INT_MAX) && $this->pay($c, (int) $driverId, $userId, "incentive-{$c->id}-{$driverId}", (int) $c->reward)) {
                        $paid++;
                    }
                } else {
                    $hits = $rows->filter(fn ($r) => self::inHours(CarbonImmutable::parse($r->completed_at), $criteria));
                    $this->progress((int) $c->id, (int) $driverId, $hits->count());
                    foreach ($hits as $r) {
                        if ($this->pay($c, (int) $driverId, $userId, "incentive-{$c->id}-a{$r->id}", (int) $c->reward)) {
                            $paid++;
                        }
                    }
                }
            }
        }

        return $paid;
    }

    private function progress(int $campaignId, int $driverId, int $progress): void
    {
        DB::table('incentive_progress')->upsert([['campaign_id' => $campaignId, 'driver_profile_id' => $driverId, 'progress' => $progress, 'created_at' => now(), 'updated_at' => now()]],
            ['campaign_id', 'driver_profile_id'], ['progress', 'updated_at']);
    }

    /** Pays one bonus once; false when already paid, over budget, or the company's wallet can't cover it (tried again next hour). */
    private function pay(object $c, int $driverId, int $userId, string $key, int $amount): bool
    {
        if (DB::table('ledger_transactions')->where('idempotency_key', $key)->exists()) {
            return false;
        }
        $spent = (int) DB::table('incentive_progress')->where('campaign_id', $c->id)->sum('earned');
        if ($c->budget !== null && $spent + $amount > (int) $c->budget) {
            return false;
        }
        try {
            DB::transaction(function () use ($c, $driverId, $userId, $key, $amount) {
                $this->ledger->post($key, ['operator_id' => (int) $c->operator_id, 'kind' => 'driver_incentive', 'reference_type' => 'incentive_campaign', 'reference_id' => (int) $c->id,
                    'description' => 'Driver reward: '.$c->name], [
                    ['account_id' => $this->accounts->wallet('operator', (int) $c->operator_id, (int) $c->operator_id), 'direction' => 'debit', 'amount' => $amount],
                    ['account_id' => $this->accounts->wallet('customer', $userId, 1), 'direction' => 'credit', 'amount' => $amount],
                ]);
                DB::table('incentive_progress')->where(['campaign_id' => $c->id, 'driver_profile_id' => $driverId])->increment('earned', $amount, ['updated_at' => now()]);
            });
        } catch (Throwable $e) {
            Log::warning("Reward {$key} not paid yet: {$e->getMessage()}");

            return false;
        }
        $this->notifications->notify($userId, 'driver.reward', ['name' => $c->name, 'amount' => Money::format($amount, true)], '/driver');

        return true;
    }

    /** What a driver sees: running rewards with progress, badges and this week's leaderboard. */
    public function forDriver(int $driverId): array
    {
        $d = DB::table('driver_profiles')->where('id', $driverId)->first(['operator_id', 'rating_avg', 'user_id']);
        $goals = DB::table('incentive_campaigns as c')->leftJoin('incentive_progress as p', fn ($j) => $j->on('p.campaign_id', '=', 'c.id')->where('p.driver_profile_id', $driverId))
            ->where('c.operator_id', $d->operator_id ?? 0)->where('c.active', true)->where('c.valid_from', '<=', now())->where('c.valid_to', '>=', now())
            ->orderBy('c.valid_to')->get(['c.id', 'c.type', 'c.name', 'c.criteria', 'c.reward', 'c.valid_to', 'p.progress', 'p.earned'])
            ->map(function ($c) {
                $cr = json_decode($c->criteria, true) ?: [];

                return ['name' => $c->name, 'type' => $c->type, 'reward' => (int) $c->reward, 'reward_text' => Money::format((int) $c->reward, true),
                    'progress' => (int) ($c->progress ?? 0), 'target' => $c->type === 'quest' ? (int) ($cr['target'] ?? 0) : null,
                    'hours' => $c->type === 'peak_hour' ? self::hoursLabel((array) ($cr['hours'] ?? [])) : null,
                    'earned' => (int) ($c->earned ?? 0), 'ends_at' => CarbonImmutable::parse($c->valid_to)->toIso8601String()];
            })->all();

        return ['goals' => $goals, 'badges' => $this->badges($driverId, $d), 'leaderboard' => $this->leaderboard((int) ($d->operator_id ?? 0), $driverId)];
    }

    /** Pure: "7–9 am, 4–7 pm" from a list of hours. */
    public static function hoursLabel(array $hours): string
    {
        sort($hours);
        $runs = [];
        foreach ($hours as $h) {
            if ($runs && end($runs)[1] === $h - 1) {
                $runs[count($runs) - 1][1] = $h;
            } else {
                $runs[] = [$h, $h];
            }
        }
        $fmt = fn ($h) => ($h % 12 ?: 12).($h < 12 ? ' am' : ' pm');

        return implode(', ', array_map(fn ($r) => $fmt($r[0]).'–'.$fmt(($r[1] + 1) % 24), $runs));
    }

    private function badges(int $driverId, ?object $d): array
    {
        $done = (int) DB::table('assignments')->where('driver_profile_id', $driverId)->where('status', 'completed')->count();
        $out = [];
        foreach (self::MILESTONES as $n => $name) {
            $out[] = ['name' => $name, 'earned' => $done >= $n, 'hint' => "{$n} deliveries"];
        }
        $out[] = ['name' => 'Top rated', 'earned' => $done >= 20 && (float) ($d->rating_avg ?? 0) >= 4.8, 'hint' => '4.8★ or better over 20+ jobs'];

        return ['jobs' => $done, 'list' => $out];
    }

    /** This week's top drivers in the company by jobs finished (first name and initial only). */
    public function leaderboard(int $operatorId, ?int $meId = null, int $limit = 10): array
    {
        [$from] = DriverStatements::week(CarbonImmutable::now());
        $rows = DB::table('assignments as a')->join('driver_profiles as d', 'd.id', '=', 'a.driver_profile_id')->join('users as u', 'u.id', '=', 'd.user_id')
            ->where('d.operator_id', $operatorId)->where('a.status', 'completed')->where('a.completed_at', '>=', $from)
            ->groupBy('d.id', 'u.name')->selectRaw('d.id, u.name, count(*) as jobs')->orderByDesc('jobs')->limit($limit)->get();

        return $rows->values()->map(fn ($r, $i) => ['rank' => $i + 1, 'name' => self::shortName((string) $r->name), 'jobs' => (int) $r->jobs, 'me' => (int) $r->id === $meId])->all();
    }

    public static function shortName(string $name): string
    {
        $p = preg_split('/\s+/', trim($name)) ?: [''];

        return $p[0].(count($p) > 1 ? ' '.mb_substr(end($p), 0, 1).'.' : '');
    }
}
