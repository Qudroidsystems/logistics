<?php

namespace Tests\Unit;

use App\Modules\Drivers\RewardsService as R;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/** Driver rewards: busy-hour matching, how hours read, and names on the leaderboard. */
class RewardsRulesTest extends TestCase
{
    public function test_rules(): void
    {
        config(['app.timezone' => 'America/Toronto']);
        $c = ['hours' => [7, 8, 17], 'days' => [1, 2, 3, 4, 5]];
        $this->assertTrue(R::inHours(CarbonImmutable::parse('2026-12-07 12:30 UTC'), $c));    // Mon 7:30 am Toronto
        $this->assertFalse(R::inHours(CarbonImmutable::parse('2026-12-06 12:30 UTC'), $c));   // Sunday
        $this->assertFalse(R::inHours(CarbonImmutable::parse('2026-12-07 15:30 UTC'), $c));   // 10:30 am
        $this->assertSame('7 am–9 am, 5 pm–6 pm', R::hoursLabel([17, 8, 7]));
        $this->assertSame('Ada L.', R::shortName('Ada  Lovelace'));
        $this->assertSame('Bo', R::shortName('Bo'));
    }
}
