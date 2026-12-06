<?php

namespace Tests\Unit;

use App\Modules\Verification\BackgroundChecks\BackgroundCheckService as B;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class BackgroundCheckRuleTest extends TestCase
{
    public function test_only_a_clear_check_in_date_passes(): void
    {
        $today = Carbon::parse('2026-12-06');
        $this->assertFalse(B::passes(null, $today));
        $this->assertTrue(B::passes((object) ['status' => 'clear', 'valid_until' => '2027-12-06'], $today));
        $this->assertTrue(B::passes((object) ['status' => 'clear', 'valid_until' => '2026-12-06'], $today), 'valid through its last day');
        $this->assertFalse(B::passes((object) ['status' => 'clear', 'valid_until' => '2026-12-05'], $today));
        $this->assertFalse(B::passes((object) ['status' => 'consider', 'valid_until' => null], $today));
        $this->assertTrue(B::passes((object) ['status' => 'clear', 'valid_until' => null], $today));
    }
}
