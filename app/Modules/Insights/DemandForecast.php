<?php

namespace App\Modules\Insights;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Orders expected per city and hour for the next 7 days, so the office can plan how many drivers to have online.
 *
 * Seasonal model: each hour of the week is the weighted average of the same hour over the last four weeks (the
 * most recent counts most: 4, 3, 2, 1), scaled by the recent trend (the last two weeks against the two before,
 * kept between 0.7 and 1.5). Written to demand_forecasts every night (h3_8 = 0: whole city).
 */
class DemandForecast
{
    public const MODEL = 'seasonal-v1';

    /** How many deliveries one driver finishes in an hour, for "drivers needed". */
    public const JOBS_PER_DRIVER_HOUR = 2.0;

    /**
     * Pure: one hour's forecast.
     *
     * @param  array<int, int>  $lastWeeks  the same hour 1, 2, 3 and 4 weeks ago (index 0 = last week)
     */
    public static function predict(array $lastWeeks, float $trend = 1.0): int
    {
        $weights = [4, 3, 2, 1];
        $sum = 0;
        $w = 0;
        foreach ($weights as $i => $wt) {
            if (array_key_exists($i, $lastWeeks)) {
                $sum += $wt * max(0, (int) $lastWeeks[$i]);
                $w += $wt;
            }
        }

        return $w ? (int) round(($sum / $w) * max(0.7, min(1.5, $trend))) : 0;
    }

    /** Pure: recent trend from weekly totals (index 0 = last week). */
    public static function trend(array $weeklyTotals): float
    {
        $recent = ($weeklyTotals[0] ?? 0) + ($weeklyTotals[1] ?? 0);
        $before = ($weeklyTotals[2] ?? 0) + ($weeklyTotals[3] ?? 0);

        return $before > 0 ? $recent / $before : 1.0;
    }

    /** Nightly: rebuild the next 7 days for every live city. Returns rows written. */
    public function run(?CarbonImmutable $now = null): int
    {
        $tz = (string) config('app.timezone');
        $now = ($now ?? CarbonImmutable::now())->setTimezone($tz)->startOfHour();
        $from = $now->subWeeks(4)->startOfDay();
        // Orders by city (the city whose centre is nearest the pickup) and local hour.
        $rows = DB::select(
            "SELECT c.id AS city_id, date_trunc('hour', s.created_at AT TIME ZONE ?) AS h, count(*) AS n
               FROM shipments s
               JOIN LATERAL (SELECT point FROM shipment_stops st WHERE st.shipment_id = s.id AND st.type = 'pickup' ORDER BY st.seq LIMIT 1) p ON true
               JOIN LATERAL (SELECT id FROM cities ORDER BY ST_Distance(cities.centre, p.point) LIMIT 1) c ON true
              WHERE s.created_at >= ? AND s.status <> 'cancelled'
              GROUP BY 1, 2",
            [$tz, $from->utc()]
        );
        $counts = [];
        foreach ($rows as $r) {
            $counts[(int) $r->city_id][CarbonImmutable::parse($r->h, $tz)->format('Y-m-d H')] = (int) $r->n;
        }
        $written = 0;
        foreach (DB::table('cities')->where('launch_status', 'live')->pluck('id') as $cityId) {
            $c = $counts[(int) $cityId] ?? [];
            $weekly = [];
            for ($w = 0; $w < 4; $w++) {
                $weekly[$w] = 0;
                for ($h = 1; $h <= 168; $h++) {
                    $weekly[$w] += $c[$now->subWeeks($w)->subHours($h)->format('Y-m-d H')] ?? 0;
                }
            }
            $trend = self::trend($weekly);
            $batch = [];
            for ($h = 0; $h < 168; $h++) {
                $at = $now->addHours($h);
                $past = array_map(fn ($w) => $c[$at->subWeeks($w)->format('Y-m-d H')] ?? 0, [1, 2, 3, 4]);
                $batch[] = ['city_id' => (int) $cityId, 'h3_8' => 0, 'hour' => $at->utc(), 'predicted_orders' => self::predict($past, $trend), 'model_version' => self::MODEL];
            }
            DB::table('demand_forecasts')->upsert($batch, ['city_id', 'h3_8', 'hour'], ['predicted_orders', 'model_version']);
            $written += count($batch);
        }
        DB::table('demand_forecasts')->where('hour', '<', $now->subDays(2)->utc())->delete();

        return $written;
    }

    /** For the page: city → 7 days × 24 hours of expected orders, and the busiest hours. */
    public function forCity(int $cityId): array
    {
        $tz = (string) config('app.timezone');
        $rows = DB::table('demand_forecasts')->where('city_id', $cityId)->where('h3_8', 0)->where('hour', '>=', now()->startOfHour())
            ->orderBy('hour')->limit(168)->get(['hour', 'predicted_orders']);
        $grid = [];
        foreach ($rows as $r) {
            $l = CarbonImmutable::parse($r->hour)->setTimezone($tz);
            $grid[$l->format('Y-m-d')]['label'] = $l->format('D j M');
            $grid[$l->format('Y-m-d')]['hours'][(int) $l->format('G')] = (int) $r->predicted_orders;
        }
        $peak = $rows->sortByDesc('predicted_orders')->take(5)->map(fn ($r) => ['at' => CarbonImmutable::parse($r->hour)->setTimezone($tz)->format('D g a'), 'orders' => (int) $r->predicted_orders,
            'drivers' => (int) ceil($r->predicted_orders / self::JOBS_PER_DRIVER_HOUR)])->values()->all();

        return ['days' => array_values($grid), 'total' => (int) $rows->sum('predicted_orders'), 'peak' => $peak, 'max' => (int) $rows->max('predicted_orders')];
    }
}
