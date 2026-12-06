<?php

namespace Tests\Unit;

use App\Modules\Insights\Learning\AnomalyScanner;
use App\Modules\Insights\Learning\DispatchLearner;
use App\Modules\Insights\Learning\Logistic;
use App\Modules\Insights\Learning\PriceLearner;
use PHPUnit\Framework\TestCase;

class LearningTest extends TestCase
{
    public function test_logistic_learns_a_simple_pattern(): void
    {
        mt_srand(7);
        $rows = [];
        for ($i = 0; $i < 400; $i++) {
            $x = mt_rand(0, 1000) / 1000;
            $rows[] = [[$x], $x > 0.6 ? 1 : 0];
        }
        $w = Logistic::train($rows, 600, 1.0);
        $this->assertGreaterThan(0, $w[1], 'more x, more likely yes');
        $this->assertGreaterThan(0.8, Logistic::predict($w, [0.95]));
        $this->assertLessThan(0.2, Logistic::predict($w, [0.1]));
        $this->assertGreaterThan(0.95, Logistic::auc($w, $rows));
    }

    public function test_auc_handles_one_class_and_ties(): void
    {
        $this->assertNull(Logistic::auc([0.0, 1.0], [[[1], 1], [[2], 1]]));
        $this->assertSame(0.5, Logistic::auc([0.0, 0.0], [[[1], 1], [[2], 0]]));
        $this->assertEqualsWithDelta(0.5, Logistic::sigmoid(0), 1e-9);
        $this->assertLessThan(1e-6, Logistic::sigmoid(-50));
    }

    public function test_dispatch_blend_keeps_rules_until_trained(): void
    {
        $this->assertSame(72.0, DispatchLearner::blend(72.0, null));
        $this->assertSame(81.0, DispatchLearner::blend(72.0, 0.9));
        $this->assertSame([0.5, 1.0, 0.5, 0.0], DispatchLearner::features(['distance' => 25, 'rating' => 20, 'acceptance' => 10, 'idle' => 0, 'radius_m' => 3000]));
    }

    public function test_best_price_balances_margin_and_win_chance(): void
    {
        // Win chance falls steeply above the suggestion: the best price stays near it.
        $steep = fn (int $p) => max(0, 1 - max(0, $p / 100000 - 1) * 4);
        $b = PriceLearner::best(100000, 60000, $steep);
        $this->assertGreaterThanOrEqual(100000, $b['price']);
        $this->assertLessThanOrEqual(115000, $b['price']);
        // Customers hardly mind the price: charge more.
        $flat = fn (int $p) => 0.8;
        $this->assertSame(160000, PriceLearner::best(100000, 60000, $flat)['price']);
        // Never below cost.
        $cheap = fn (int $p) => $p < 90000 ? 1.0 : 0.05;
        $this->assertGreaterThanOrEqual(85000, PriceLearner::best(100000, 85000, $cheap)['price']);
        $this->assertSame([0.2, 0.04], array_map(fn ($v) => round($v, 6), PriceLearner::features(120000, 100000)));
    }

    public function test_unusual_people_stand_out_and_quiet_ones_dont(): void
    {
        $rows = [];
        for ($i = 1; $i <= 40; $i++) {
            $rows[$i] = ['rate' => 0.05 + ($i % 5) * 0.01, 'n' => 30];
        }
        $rows[99] = ['rate' => 0.6, 'n' => 25];   // stands out
        $rows[98] = ['rate' => 0.9, 'n' => 3];    // too little activity to judge
        $rows[97] = ['rate' => 0.0, 'n' => 30];   // low is never suspicious
        $out = AnomalyScanner::outliers(['cancellations' => $rows]);
        $this->assertArrayHasKey(99, $out);
        $this->assertArrayNotHasKey(98, $out);
        $this->assertArrayNotHasKey(97, $out);
        $this->assertSame(25, $out[99]['cancellations']['n']);
        $this->assertCount(1, $out);
    }

    public function test_z_scores_need_a_crowd(): void
    {
        $this->assertSame([1 => 0.0, 2 => 0.0], AnomalyScanner::zScores([1 => 0.1, 2 => 0.9]));
    }
}
