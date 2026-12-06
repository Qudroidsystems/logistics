<?php

namespace Tests\Unit;

use App\Modules\Warehouse\InventoryService as I;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class InventoryRulesTest extends TestCase
{
    public function test_receiving_and_returns_add_to_the_shelf(): void
    {
        $this->assertSame([15, 2], I::apply(10, 2, 'receive', 5));
        $this->assertSame([11, 2], I::apply(10, 2, 'return', 1));
        $this->assertSame([13, 0], I::apply(10, 0, 'transfer_in', 3));
    }

    public function test_reserving_only_takes_what_is_available(): void
    {
        $this->assertSame([10, 7], I::apply(10, 4, 'reserve', 3));
        $this->expectException(RuntimeException::class);
        I::apply(10, 8, 'reserve', 3);
    }

    public function test_pick_takes_held_units_off_the_shelf(): void
    {
        $this->assertSame([7, 1], I::apply(10, 4, 'pick', 3));
        $this->assertSame([5, 0], I::apply(10, 2, 'pick', 5), 'more than held comes from what is free');
        $this->expectException(RuntimeException::class);
        I::apply(3, 1, 'pick', 4);
    }

    public function test_release_and_counts(): void
    {
        $this->assertSame([10, 1], I::apply(10, 4, 'release', 3));
        $this->assertSame([10, 0], I::apply(10, 2, 'release', 5), 'never below zero');
        $this->assertSame([6, 2], I::apply(10, 2, 'adjust', 6));
        $this->assertSame([0, 0], I::apply(10, 0, 'adjust', 0), 'a count of zero is fine');
        $this->expectException(RuntimeException::class);
        I::apply(10, 4, 'adjust', 3);
    }

    public function test_transfers_cannot_take_held_units(): void
    {
        $this->assertSame([4, 2], I::apply(10, 2, 'transfer_out', 6));
        $this->expectException(RuntimeException::class);
        I::apply(10, 6, 'transfer_out', 5);
    }

    public function test_bad_quantities_are_refused(): void
    {
        $this->expectException(RuntimeException::class);
        I::apply(10, 0, 'receive', 0);
    }

    public function test_net_reserved_makes_pick_and_release_idempotent(): void
    {
        $moves = [
            ['item_id' => 1, 'warehouse_id' => 9, 'reserved_change' => 3],
            ['item_id' => 2, 'warehouse_id' => 9, 'reserved_change' => 1],
        ];
        $this->assertSame(['1:9' => 3, '2:9' => 1], I::netReserved($moves));
        $moves[] = ['item_id' => 1, 'warehouse_id' => 9, 'reserved_change' => -3]; // picked
        $this->assertSame(['2:9' => 1], I::netReserved($moves));
        $moves[] = ['item_id' => 2, 'warehouse_id' => 9, 'reserved_change' => -1];
        $this->assertSame([], I::netReserved($moves), 'nothing left to do a second time');
    }
}
