<?php

namespace App\Modules\Insights\Learning;

use Illuminate\Support\Facades\DB;

/**
 * Smart price suggestions. From past negotiations (last 180 days) it learns how the chance of winning a job falls as a
 * provider prices above the cost-based suggestion. The estimate then shows the price with the best expected profit:
 * (price − running cost) × chance of winning, never below cost.
 */
class PriceLearner
{
    public const MODEL = 'price_win';
    public const MIN_SAMPLES = 60;

    /** Pure: model inputs for an offer of $price where the cost-based suggestion was $suggested. */
    public static function features(int $price, int $suggested): array
    {
        $ratio = $suggested > 0 ? $price / $suggested : 1.0;

        return [$ratio - 1, ($ratio - 1) ** 2];
    }

    /**
     * Pure: the best price on a grid of 0.8× to 1.6× the suggestion, given a win-chance function.
     * @param callable(int $price): float $win
     * @return array{price:int, chance:float, expected:int}
     */
    public static function best(int $suggested, int $cost, callable $win): array
    {
        $best = ['price' => $suggested, 'chance' => $win($suggested), 'expected' => 0];
        $best['expected'] = (int) round(($suggested - $cost) * $best['chance']);
        for ($m = 0.80; $m <= 1.6001; $m += 0.05) {
            $p = (int) (round($suggested * $m / 100) * 100); // round to a whole currency unit
            if ($p < $cost || $p <= 0) {
                continue;
            }
            $c = $win($p);
            $e = (int) round(($p - $cost) * $c);
            if ($e > $best['expected']) {
                $best = ['price' => $p, 'chance' => round($c, 3), 'expected' => $e];
            }
        }
        $best['chance'] = round($best['chance'], 3);

        return $best;
    }

    /** For an estimate: the learned best price and the chance of winning at the plain suggestion. Null until trained. */
    public function suggest(int $suggested, int $cost): ?array
    {
        $m = LearnedModels::get(self::MODEL);
        if (! $m || $m['samples'] < self::MIN_SAMPLES || $suggested <= 0) {
            return null;
        }
        $win = fn (int $price) => Logistic::predict($m['weights'], self::features($price, $suggested));
        $best = self::best($suggested, $cost, $win);

        return $best + ['chance_at_suggested' => round($win($suggested), 3), 'based_on' => $m['samples']];
    }

    public function train(): array
    {
        // Each finished negotiation: the provider's last offer, the cost-based suggestion they had, and whether it won.
        $rows = [];
        $threads = DB::select(<<<'SQL'
            SELECT t.status, e.suggested_price,
                   (SELECT (m.terms->>'price')::bigint FROM negotiation_messages m
                     WHERE m.thread_id = t.id AND m.kind = 'counter_offer' AND m.sender_id <> t.customer_id ORDER BY m.id DESC LIMIT 1) AS price
              FROM negotiation_threads t
              JOIN LATERAL (SELECT suggested_price FROM provider_estimates pe WHERE pe.request_id = t.request_id AND pe.operator_id = t.operator_id
                            ORDER BY pe.id DESC LIMIT 1) e ON true
             WHERE t.status IN ('agreed', 'closed') AND t.updated_at >= now() - interval '180 days'
        SQL);
        foreach ($threads as $t) {
            if (! $t->price || ! $t->suggested_price) {
                continue;
            }
            $rows[] = [self::features((int) $t->price, (int) $t->suggested_price), $t->status === 'agreed' ? 1 : 0];
        }
        if (count($rows) < 20) {
            return ['samples' => count($rows), 'trained' => false];
        }
        $w = Logistic::train($rows);
        $metrics = ['auc' => Logistic::auc($w, $rows), 'win_rate' => round(array_sum(array_column($rows, 1)) / count($rows), 3)];
        LearnedModels::save(self::MODEL, $w, count($rows), $metrics);

        return ['samples' => count($rows), 'trained' => true] + $metrics;
    }
}
