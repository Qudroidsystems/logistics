<?php

namespace Tests\Unit;

use App\Modules\Booking\InstantQuoteService as Q;
use App\Modules\DropOff\DropOffService;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Temporary storage at partner stores: days allowed, and when the parcel goes out. */
class StorageRuleTest extends TestCase
{
    public function test_days(): void
    {
        $store = (object) ['storage_daily_rate' => 500, 'storage_max_days' => 14];
        $this->assertSame(0, Q::storageDays($store, 0));
        $this->assertSame(7, Q::storageDays($store, 7));
        foreach ([[$store, 15], [(object) ['storage_daily_rate' => null, 'storage_max_days' => 30], 2]] as [$c, $d]) {
            try {
                Q::storageDays($c, $d);
                $this->fail('accepted');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_store_until(): void
    {
        $r = Carbon::parse('2026-12-01 10:00');
        $this->assertNull(DropOffService::storeUntil($r, 0));
        $this->assertSame('2026-12-04 10:00', DropOffService::storeUntil($r, 3)->format('Y-m-d H:i'));
    }
}
