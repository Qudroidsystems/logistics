<?php

namespace App\Modules\Insights\Learning;

use Illuminate\Support\Facades\DB;

/**
 * Spots unusual patterns the fixed fraud rules miss. Every night, for the last 30 days, it works out a few rates for
 * each driver and each customer and compares each person with everyone else (median and spread, so a few extreme
 * people can't hide others). Someone far outside the normal range on a rate, with enough activity to mean something,
 * is put in the risk review queue as "unusual_pattern", with the numbers that stood out. Nobody is blocked
 * automatically: staff decide.
 */
class AnomalyScanner
{
    public const THRESHOLD = 4.0;   // robust z-score that counts as unusual
    public const MIN_EVENTS = 8;    // ignore people with too little activity

    /** Pure: robust z-scores (median / MAD) for a map of id => value. */
    public static function zScores(array $values): array
    {
        if (count($values) < 5) {
            return array_map(fn () => 0.0, $values);
        }
        $v = array_values($values);
        $med = LearnerMath::median($v);
        $mad = LearnerMath::median(array_map(fn ($x) => abs($x - $med), $v));
        $scale = $mad > 0 ? 1.4826 * $mad : (LearnerMath::mean(array_map(fn ($x) => abs($x - $med), $v)) * 1.2533 ?: 0);

        return array_map(fn ($x) => $scale > 0 ? round(($x - $med) / $scale, 2) : ($x > $med ? 99.0 : 0.0), $values);
    }

    /**
     * Pure: who stands out. $metrics = [metric => [id => ['rate' => float, 'n' => int]]].
     * Only rates above normal count (a low cancellation rate is not suspicious).
     * @return array<int|string, array<string, array{rate: float, z: float, n: int, typical: float}>>
     */
    public static function outliers(array $metrics): array
    {
        $out = [];
        foreach ($metrics as $metric => $rows) {
            $eligible = array_filter($rows, fn ($r) => $r['n'] >= self::MIN_EVENTS);
            $rates = array_map(fn ($r) => (float) $r['rate'], $eligible);
            $z = self::zScores($rates);
            $typical = $rates ? LearnerMath::median(array_values($rates)) : 0.0;
            foreach ($z as $id => $score) {
                if ($score >= self::THRESHOLD) {
                    $out[$id][$metric] = ['rate' => round($rates[$id], 3), 'z' => $score, 'n' => $eligible[$id]['n'], 'typical' => round($typical, 3)];
                }
            }
        }

        return $out;
    }

    public function scan(): int
    {
        $since = now()->subDays(30);
        $driverMetrics = [
            // Offers declined or left to time out
            'declines' => $this->rates("SELECT driver_profile_id AS id, count(*) AS n, count(*) FILTER (WHERE response IN ('declined','timeout')) AS k
                FROM dispatch_offers WHERE offered_at >= ? AND response IS NOT NULL GROUP BY 1", [$since]),
            // Jobs accepted then dropped
            'dropped_jobs' => $this->rates("SELECT driver_profile_id AS id, count(*) AS n, count(*) FILTER (WHERE status = 'cancelled' OR status = 'reassigned') AS k
                FROM assignments WHERE created_at >= ? GROUP BY 1", [$since]),
            // Failed or returned deliveries
            'failed_deliveries' => $this->rates("SELECT a.driver_profile_id AS id, count(*) AS n, count(*) FILTER (WHERE s.status IN ('failed_attempt','returned','lost','damaged')) AS k
                FROM assignments a JOIN shipments s ON s.id = a.shipment_id WHERE a.created_at >= ? AND a.status = 'completed' GROUP BY 1", [$since]),
            // Cash collected but not handed in on time
            'cash_overdue' => $this->rates("SELECT driver_profile_id AS id, count(*) AS n, count(*) FILTER (WHERE status IN ('overdue','written_off')) AS k
                FROM cod_collections WHERE collected_at >= ? GROUP BY 1", [$since]),
        ];
        $customerMetrics = [
            'cancellations' => $this->rates("SELECT o.customer_id AS id, count(*) AS n, count(c.id) AS k
                FROM orders o LEFT JOIN cancellations c ON c.order_id = o.id AND c.requested_by = o.customer_id WHERE o.created_at >= ? GROUP BY 1", [$since]),
            'disputes' => $this->rates("SELECT a.customer_id AS id, count(*) AS n, count(d.id) AS k
                FROM agreements a LEFT JOIN disputes d ON d.agreement_id = a.id AND d.raised_by = a.customer_id WHERE a.created_at >= ? AND a.status <> 'draft' GROUP BY 1", [$since]),
            'refunds' => $this->rates("SELECT o.customer_id AS id, count(*) AS n, count(r.id) AS k
                FROM orders o LEFT JOIN refunds r ON r.order_id = o.id AND r.status <> 'rejected' WHERE o.created_at >= ? GROUP BY 1", [$since]),
        ];

        return $this->flag('driver', self::outliers($driverMetrics)) + $this->flag('user', self::outliers($customerMetrics));
    }

    private function rates(string $sql, array $bind): array
    {
        try {
            $out = [];
            foreach (DB::select($sql, $bind) as $r) {
                $out[(int) $r->id] = ['rate' => $r->n ? $r->k / $r->n : 0, 'n' => (int) $r->n];
            }

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    /** One open review per person: an existing open one is updated instead of piling up. */
    private function flag(string $subject, array $outliers): int
    {
        $n = 0;
        foreach ($outliers as $id => $what) {
            $severity = max(array_column($what, 'z')) >= 8 || count($what) >= 2 ? 'high' : 'medium';
            $evidence = json_encode(['window_days' => 30, 'stood_out' => $what, 'how' => 'Compared with everyone else over the last 30 days (robust z-score).']);
            $open = DB::table('risk_events')->where(['subject_type' => $subject, 'subject_id' => $id, 'type' => 'unusual_pattern', 'status' => 'open'])->value('id');
            $open
                ? DB::table('risk_events')->where('id', $open)->update(['evidence' => $evidence, 'severity' => $severity, 'updated_at' => now()])
                : DB::table('risk_events')->insert(['subject_type' => $subject, 'subject_id' => $id, 'type' => 'unusual_pattern', 'severity' => $severity,
                    'evidence' => $evidence, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
            $n++;
        }

        return $n;
    }
}
