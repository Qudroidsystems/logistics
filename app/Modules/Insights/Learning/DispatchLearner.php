<?php

namespace App\Modules\Insights\Learning;

use Illuminate\Support\Facades\DB;

/**
 * Learns which drivers accept a job offer, from past offers (last 90 days): distance to the pickup, rating, acceptance
 * rate and idle time, the same four things the dispatch rules already weigh. Once trained on enough offers, dispatch
 * blends the rule score with the learned chance of acceptance, so offers go first to drivers who are likely to say yes.
 */
class DispatchLearner
{
    public const MODEL = 'dispatch_accept';
    public const MIN_SAMPLES = 300;
    public const BLEND = 0.5; // share of the final score taken from the model once it is trusted

    /** Pure: the model's inputs, from a candidate's score breakdown (each part scaled to 0–1). */
    public static function features(array $parts): array
    {
        return [
            (float) ($parts['distance'] ?? 0) / 50, (float) ($parts['rating'] ?? 0) / 20,
            (float) ($parts['acceptance'] ?? 0) / 20, (float) ($parts['idle'] ?? 0) / 10,
        ];
    }

    /** Pure: rule score (0–100) blended with the learned chance of acceptance. */
    public static function blend(float $ruleScore, ?float $chance): float
    {
        return $chance === null ? $ruleScore : round((1 - self::BLEND) * $ruleScore + self::BLEND * 100 * $chance, 3);
    }

    /** The learned chance this driver accepts, or null while the model has too little data. */
    public function chance(array $parts): ?float
    {
        $m = LearnedModels::get(self::MODEL);
        if (! $m || $m['samples'] < self::MIN_SAMPLES) {
            return null;
        }

        return round(Logistic::predict($m['weights'], self::features($parts)), 3);
    }

    public function train(): array
    {
        $rows = [];
        DB::table('dispatch_offers as o')
            ->join('dispatch_candidates as c', fn ($j) => $j->on('c.run_id', '=', 'o.run_id')->on('c.driver_profile_id', '=', 'o.driver_profile_id'))
            ->where('o.offered_at', '>=', now()->subDays(90))->whereIn('o.response', ['accepted', 'declined', 'timeout'])
            ->whereNotNull('c.score_breakdown')
            ->orderBy('o.id')->select(['o.id', 'o.response', 'c.score_breakdown'])
            ->chunk(5000, function ($chunk) use (&$rows) {
                foreach ($chunk as $r) {
                    $parts = json_decode((string) $r->score_breakdown, true) ?: [];
                    $rows[] = [self::features($parts), $r->response === 'accepted' ? 1 : 0];
                }
            });
        if (count($rows) < 50) {
            return ['samples' => count($rows), 'trained' => false];
        }
        $w = Logistic::train($rows);
        $metrics = ['auc' => Logistic::auc($w, $rows), 'accept_rate' => round(array_sum(array_column($rows, 1)) / count($rows), 3),
            'features' => ['distance', 'rating', 'acceptance', 'idle']];
        LearnedModels::save(self::MODEL, $w, count($rows), $metrics);

        return ['samples' => count($rows), 'trained' => true] + $metrics;
    }
}
