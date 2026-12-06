<?php

namespace Tests\Unit;

use App\Modules\Drivers\DriverStatements;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/** A driver's statement week runs Monday to Sunday in local time. */
class DriverWeekTest extends TestCase
{
    public function test_week_bounds(): void
    {
        config(['app.timezone' => 'America/Toronto']);
        [$from, $to] = DriverStatements::week(CarbonImmutable::parse('2026-12-03 15:00', 'America/Toronto')); // a Thursday
        $this->assertSame('2026-11-30 05:00', $from->format('Y-m-d H:i')); // Monday 00:00 Toronto = 05:00 UTC
        $this->assertSame('2026-12-07 05:00', $to->format('Y-m-d H:i'));
        $this->assertSame('2026-11-30', DriverStatements::week('2026-12-06')[0]->setTimezone('America/Toronto')->format('Y-m-d'));
    }
}
