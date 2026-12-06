<?php

namespace Tests\Unit;

use App\Support\Cash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** "Drivers can't collect cash": cash on delivery is refused when the region or setting turns it off. */
class CashRuleTest extends TestCase
{
    public function test_cash_on_delivery_switch(): void
    {
        config(['region.cash_on_delivery' => true]);
        Cash::check(5000);
        $this->assertTrue(Cash::allowed());

        config(['region.cash_on_delivery' => false]);
        Cash::check(0); // nothing to collect: fine
        $this->expectException(ValidationException::class);
        Cash::check(5000);
    }
}
