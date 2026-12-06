<?php

namespace App\Modules\Eta;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Delivery time prediction that learns from your own trips.
 *
 * When a rider sets off for a stop, the road-time estimate is saved in eta_predictions. Once they arrive we know how
 * long it really took. Every night this compares the two over the last 60 days and stores a correction factor per city,
 * vehicle and part of the week (e.g. "Lagos, motorbike, weekday evening rush: real trips take 1.42 × the road time").
 * EtaService multiplies new estimates by it. Few trips → the factor stays close to 1 (shrinkage), so a handful of odd
 * trips can't skew it.
 */
class EtaLearner
{
    public const MODEL = 'learned-v1';
    public const WINDOW_DAYS = 60;
    public const SHRINK = 15;      // trips worth of "no correction" mixed in
    public const MIN_FACTOR = 0.7;
    public const MAX_FACTOR = 2.5;

    // ---------------------------------------------------------------- pure (unit tested)

    /** Part of the day, in local time: 0 night, 1 morning rush, 2 midday, 3 evening rush, 4 evening. */
    public static function band(int $hour): int
    {
        return match (true) {
            $hour < 6 => 0, $hour < 10 => 1, $hour < 15 => 2, $hour < 20 => 3, default => 4,
        };
    }

    public static function dayType(int $isoDow): int
    {
        return $isoDow >= 6 ? 1 : 0;
    }

    public static function median(array $xs): float
    {
        sort($xs);
        $n = count($xs);
        if (! $n) {
            return 1.0;
        }

        return $n % 2 ? (float) $xs[intdiv($n, 2)] : ($xs[$n / 2 - 1] + $xs[$n / 2]) / 2;
    }

    /**
     * Pure: the factor for a set of actual/estimate ratios. Outliers (a rider who stopped for lunch) are dropped, the
     * median is used, and it is pulled towards 1 when there are few trips.
     */
    public static function factor(array $ratios): array
    {
        $r = array_values(array_filter($ratios, fn ($x) => $x > 0.3 && $x < 5));
        $n = count($r);
        if (! $n) {
            return ['factor' => 1.0, 'samples' => 0, 'before' => null, 'after' => null];
        }
        $m = self::median($r);
        $f = max(self::MIN_FACTOR, min(self::MAX_FACTOR, ($n * $m + self::SHRINK) / ($n + self::SHRINK)));

        return [
            'factor' => round($f, 3), 'samples' => $n,
            'before' => round(self::median(array_map(fn ($x) => abs($x - 1), $r)), 3),
            'after' => round(self::median(array_map(fn ($x) => abs($x / $f - 1), $r)), 3),
        ];
    }

    // ---------------------------------------------------------------- recording and learning

    /** Saves the estimate made when the rider set off, so it can be compared with the real arrival later. */
    public function record(int $shipmentId, int $stopId, int $durationS, string $provider, string $profile, float $factor, ?int $cityId): void
    {
        DB::table('eta_predictions')->insert([
            'shipment_id' => $shipmentId, 'stop_id' => $stopId, 'predicted_at' => now(), 'predicted_arrival' => now()->addSeconds((int) round($durationS * $factor)),
            'model_version' => $factor === 1.0 ? 'routing' : self::MODEL,
            'inputs' => json_encode(['duration_s' => $durationS, 'provider' => $provider, 'profile' => $profile, 'factor' => $factor, 'city_id' => $cityId]),
        ]);
    }

    /** Nightly: rebuild every factor from the last WINDOW_DAYS of trips. Returns how many groups were learned. */
    public function learn(): int
    {
        $tz = config('app.timezone');
        $rows = DB::select(
            "SELECT DISTINCT ON (e.stop_id) e.stop_id, e.predicted_at, e.inputs, st.arrived_at
               FROM eta_predictions e JOIN shipment_stops st ON st.id = e.stop_id
              WHERE e.predicted_at >= ? AND st.arrived_at IS NOT NULL AND st.arrived_at > e.predicted_at
              ORDER BY e.stop_id, e.predicted_at",
            [now()->subDays(self::WINDOW_DAYS)]
        );
        $groups = [];
        foreach ($rows as $r) {
            $in = json_decode((string) $r->inputs, true) ?: [];
            $est = (int) ($in['duration_s'] ?? 0);
            if ($est < 120 || ($in['provider'] ?? '') === 'straight') {
                continue; // very short hops and straight-line guesses teach nothing about traffic
            }
            $at = CarbonImmutable::parse($r->predicted_at)->setTimezone($tz);
            $ratio = (CarbonImmutable::parse($r->arrived_at)->getTimestamp() - $at->getTimestamp()) / $est;
            $profile = (string) ($in['profile'] ?? 'car');
            $key = [(int) ($in['city_id'] ?? 0), $profile, self::dayType($at->dayOfWeekIso), self::band($at->hour)];
            $groups[implode('|', $key)][] = $ratio;
            // Also an all-cities row, used where a city has too few trips of its own.
            $groups[implode('|', [0, $profile, $key[2], $key[3]])][] = $ratio;
        }
        $n = 0;
        foreach ($groups as $k => $ratios) {
            [$city, $profile, $day, $band] = explode('|', $k);
            $f = self::factor($ratios);
            DB::table('eta_factors')->upsert([[
                'city_id' => (int) $city, 'profile' => $profile, 'day_type' => (int) $day, 'band' => (int) $band, 'factor' => $f['factor'],
                'samples' => $f['samples'], 'error_before' => $f['before'], 'error_after' => $f['after'], 'updated_at' => now(),
            ]], ['city_id', 'profile', 'day_type', 'band'], ['factor', 'samples', 'error_before', 'error_after', 'updated_at']);
            $n++;
        }
        Cache::forget('eta_factors');

        return $n;
    }

    /** The correction for a trip starting now: the city's own if it has 20+ trips, else all cities', else none. */
    public function factorFor(?int $cityId, string $profile, ?CarbonImmutable $at = null): float
    {
        $at = ($at ?? CarbonImmutable::now())->setTimezone(config('app.timezone'));
        try {
            $all = Cache::remember('eta_factors', 3600, fn () => DB::table('eta_factors')->get()
                ->mapWithKeys(fn ($r) => ["{$r->city_id}|{$r->profile}|{$r->day_type}|{$r->band}" => [(float) $r->factor, (int) $r->samples]])->all());
        } catch (\Throwable) {
            return 1.0;
        }
        $tail = '|'.$profile.'|'.self::dayType($at->dayOfWeekIso).'|'.self::band($at->hour);
        if ($cityId && isset($all[$cityId.$tail]) && $all[$cityId.$tail][1] >= 20) {
            return $all[$cityId.$tail][0];
        }

        return $all['0'.$tail][0] ?? 1.0;
    }

    /** The city nearest a point (cached per stop). */
    public static function cityFor(int $stopId): ?int
    {
        return Cache::remember("eta_city_{$stopId}", 86400, function () use ($stopId) {
            try {
                $r = DB::selectOne('SELECT c.id FROM shipment_stops st JOIN LATERAL (SELECT id FROM cities ORDER BY ST_Distance(cities.centre, st.point) LIMIT 1) c ON true WHERE st.id = ?', [$stopId]);

                return $r ? (int) $r->id : null;
            } catch (\Throwable) {
                return null;
            }
        });
    }

    /** For Ops: how well the learned times fit, per city. */
    public function report()
    {
        return DB::table('eta_factors as f')->leftJoin('cities as c', 'c.id', '=', 'f.city_id')
            ->orderBy('f.city_id')->orderBy('f.profile')->orderBy('f.day_type')->orderBy('f.band')
            ->get(['f.*', 'c.name as city']);
    }
}
