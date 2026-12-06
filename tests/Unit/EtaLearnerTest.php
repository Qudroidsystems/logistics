<?php

namespace Tests\Unit;

use App\Modules\Eta\EtaLearner as L;
use PHPUnit\Framework\TestCase;

class EtaLearnerTest extends TestCase
{
    public function test_bands_and_day_types(): void
    {
        $this->assertSame(0, L::band(3));
        $this->assertSame(1, L::band(7));
        $this->assertSame(2, L::band(12));
        $this->assertSame(3, L::band(17));
        $this->assertSame(4, L::band(22));
        $this->assertSame(0, L::dayType(5));
        $this->assertSame(1, L::dayType(6));
        $this->assertSame(1, L::dayType(7));
    }

    public function test_many_slow_trips_raise_the_factor(): void
    {
        $f = L::factor(array_fill(0, 200, 1.5));
        $this->assertEqualsWithDelta(1.46, $f['factor'], 0.02);
        $this->assertSame(200, $f['samples']);
        $this->assertEqualsWithDelta(0.5, $f['before'], 0.001);
        $this->assertLessThan($f['before'], $f['after']);
    }

    public function test_few_trips_stay_close_to_road_time(): void
    {
        $f = L::factor([2.0, 2.0, 2.0]);
        $this->assertLessThan(1.25, $f['factor']);
        $this->assertGreaterThan(1.0, $f['factor']);
    }

    public function test_outliers_are_ignored_and_limits_hold(): void
    {
        $f = L::factor(array_merge(array_fill(0, 100, 1.0), [9.0, 12.0, 0.1]));
        $this->assertSame(100, $f['samples']);
        $this->assertEqualsWithDelta(1.0, $f['factor'], 0.001);
        $this->assertSame(L::MAX_FACTOR, L::factor(array_fill(0, 10000, 4.5))['factor']);
        $this->assertSame(0, L::factor([])['samples']);
    }

    public function test_median(): void
    {
        $this->assertSame(2.0, L::median([3, 1, 2]));
        $this->assertSame(2.5, L::median([4, 1, 2, 3]));
    }
}
