<?php

namespace Tests\Unit;

use App\Modules\Franchise\FranchiseReport;
use PHPUnit\Framework\TestCase;

class FranchiseReportTest extends TestCase
{
    private function op(int $bp = 1000): object
    {
        return (object) ['id' => 1, 'public_id' => 'x', 'display_name' => 'Ikeja Express', 'legal_name' => 'Ikeja Express Ltd',
            'status' => 'active', 'city' => 'Lagos', 'home_city_id' => 3, 'commission_bp' => $bp, 'payout_schedule' => 'weekly', 'default_currency' => 'NGN'];
    }

    private function n(array $o = []): array
    {
        return $o + ['delivered' => 0, 'failed' => 0, 'on_time' => 0, 'timed' => 0, 'gross' => 0, 'orders' => 0, 'drivers' => 0, 'online' => 0];
    }

    public function test_royalty_is_the_commission_share(): void
    {
        $this->assertSame(125000, FranchiseReport::royalty(1250000, 1000));
        $this->assertSame(0, FranchiseReport::royalty(1250000, 0));
        $r = FranchiseReport::row($this->op(750), $this->n(['gross' => 200000]));
        $this->assertSame(15000, $r['royalty']);
    }

    public function test_success_and_on_time_rates(): void
    {
        $r = FranchiseReport::row($this->op(), $this->n(['delivered' => 90, 'failed' => 10, 'on_time' => 40, 'timed' => 50]));
        $this->assertEqualsWithDelta(0.9, $r['success'], 0.0001);
        $this->assertEqualsWithDelta(0.8, $r['on_time'], 0.0001);
        $this->assertTrue($r['flag'], 'below 95% with enough jobs is flagged');
    }

    public function test_no_jobs_means_no_rate_and_no_flag(): void
    {
        $r = FranchiseReport::row($this->op(), $this->n());
        $this->assertNull($r['success']);
        $this->assertNull($r['on_time']);
        $this->assertFalse($r['flag']);
        $few = FranchiseReport::row($this->op(), $this->n(['delivered' => 3, 'failed' => 2]));
        $this->assertFalse($few['flag'], 'too few jobs to judge');
    }

    public function test_totals_add_up(): void
    {
        $a = FranchiseReport::row($this->op(), $this->n(['delivered' => 9, 'failed' => 1, 'gross' => 1000, 'orders' => 10, 'drivers' => 2]));
        $b = FranchiseReport::row($this->op(), $this->n(['delivered' => 1, 'failed' => 1, 'gross' => 500, 'orders' => 2, 'drivers' => 1]));
        $t = FranchiseReport::totals([$a, $b]);
        $this->assertSame(2, $t['count']);
        $this->assertSame(1500, $t['gross']);
        $this->assertSame(150, $t['royalty']);
        $this->assertSame(12, $t['orders']);
        $this->assertEqualsWithDelta(10 / 12, $t['success'], 0.0001);
    }
}
