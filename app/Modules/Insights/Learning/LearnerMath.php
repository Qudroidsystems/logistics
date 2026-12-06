<?php

namespace App\Modules\Insights\Learning;

/** Small pure helpers shared by the learners. */
class LearnerMath
{
    public static function median(array $xs): float
    {
        sort($xs);
        $n = count($xs);
        if (! $n) {
            return 0.0;
        }

        return $n % 2 ? (float) $xs[intdiv($n, 2)] : ($xs[$n / 2 - 1] + $xs[$n / 2]) / 2;
    }

    public static function mean(array $xs): float
    {
        return $xs ? array_sum($xs) / count($xs) : 0.0;
    }
}
