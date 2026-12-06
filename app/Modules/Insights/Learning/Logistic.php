<?php

namespace App\Modules\Insights\Learning;

/**
 * Pure logistic regression: P(yes) = 1 / (1 + e^-(w·x)). Trained by plain gradient descent with a little L2 shrinkage,
 * small enough to run nightly in PHP on tens of thousands of rows. x always gets a leading 1 (the intercept).
 */
class Logistic
{
    public static function sigmoid(float $z): float
    {
        return $z >= 0 ? 1 / (1 + exp(-$z)) : exp($z) / (1 + exp($z));
    }

    /** @param float[] $w  @param float[] $x (without the leading 1) */
    public static function predict(array $w, array $x): float
    {
        $z = $w[0] ?? 0.0;
        foreach (array_values($x) as $i => $v) {
            $z += ($w[$i + 1] ?? 0.0) * $v;
        }

        return self::sigmoid($z);
    }

    /**
     * @param array<int, array{0: float[], 1: int}> $rows  [features, 0|1]
     * @return float[] weights, intercept first
     */
    public static function train(array $rows, int $epochs = 400, float $rate = 0.5, float $l2 = 0.001): array
    {
        if (! $rows) {
            return [0.0];
        }
        $k = count($rows[0][0]) + 1;
        $w = array_fill(0, $k, 0.0);
        $n = count($rows);
        for ($e = 0; $e < $epochs; $e++) {
            $g = array_fill(0, $k, 0.0);
            foreach ($rows as [$x, $y]) {
                $err = self::predict($w, $x) - $y;
                $g[0] += $err;
                foreach (array_values($x) as $i => $v) {
                    $g[$i + 1] += $err * $v;
                }
            }
            for ($j = 0; $j < $k; $j++) {
                $w[$j] -= $rate * ($g[$j] / $n + ($j ? $l2 * $w[$j] : 0));
            }
        }

        return array_map(fn ($v) => round($v, 5), $w);
    }

    /** Area under the ROC curve: 0.5 = a coin flip, 1.0 = perfect ranking. */
    public static function auc(array $w, array $rows): ?float
    {
        $pos = $neg = [];
        foreach ($rows as [$x, $y]) {
            $y ? $pos[] = self::predict($w, $x) : $neg[] = self::predict($w, $x);
        }
        if (! $pos || ! $neg) {
            return null;
        }
        $all = [];
        foreach ($pos as $p) {
            $all[] = [$p, 1];
        }
        foreach ($neg as $p) {
            $all[] = [$p, 0];
        }
        usort($all, fn ($a, $b) => $a[0] <=> $b[0]);
        $rankSum = 0.0;
        $i = 0;
        $n = count($all);
        while ($i < $n) {
            $j = $i;
            while ($j + 1 < $n && $all[$j + 1][0] === $all[$i][0]) {
                $j++;
            }
            $avg = ($i + $j) / 2 + 1;
            for ($t = $i; $t <= $j; $t++) {
                if ($all[$t][1]) {
                    $rankSum += $avg;
                }
            }
            $i = $j + 1;
        }
        $p = count($pos);

        return round(($rankSum - $p * ($p + 1) / 2) / ($p * count($neg)), 3);
    }
}
