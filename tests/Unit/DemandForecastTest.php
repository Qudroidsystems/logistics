<?php

namespace Tests\Unit;

use App\Modules\Insights\DemandForecast as F;
use PHPUnit\Framework\TestCase;

/** Demand forecast: recent weeks count most, trend scales, extremes are capped. */
class DemandForecastTest extends TestCase
{
    public function test_predict(): void
    {
        $this->assertSame(10, F::predict([10, 10, 10, 10]));
        $this->assertSame(7, F::predict([10, 5, 5, 5]));       // (40+15+10+5)/10 = 7
        $this->assertSame(14, F::predict([10, 10, 10, 10], 1.4));
        $this->assertSame(15, F::predict([10, 10, 10, 10], 3.0)); // trend capped at 1.5
        $this->assertSame(0, F::predict([]));
        $this->assertSame(1.5, F::trend([20, 10, 10, 10]));
        $this->assertSame(1.0, F::trend([5, 5, 0, 0]));
    }
}
