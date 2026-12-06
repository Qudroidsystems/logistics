<?php

namespace Tests\Unit;

use App\Modules\Pricing\PriceCalculator;
use PHPUnit\Framework\TestCase;

/** Furniture and marketplace jobs, a second person, and fixed extras such as storage. */
class PriceItemKindTest extends TestCase
{
    private function price(array $in): array
    {
        $rules = [
            ['kind' => 'base', 'amount' => 1_000],
            ['kind' => 'item_kind', 'amount' => 2_000, 'condition' => ['kinds' => ['furniture']]],
            ['kind' => 'item_kind', 'amount' => 500, 'condition' => ['kinds' => ['marketplace']]],
            ['kind' => 'helper', 'amount' => 1_500],
        ];

        return (new PriceCalculator)->calculate(['min_fee' => 0, 'max_fee' => null, 'rounding_kobo' => 1], $rules, $in + [
            'distance_m' => 0, 'duration_s' => 0, 'weight_g' => 0, 'extra_stops' => 0, 'wait_minutes' => 0, 'hour' => 12, 'fragile' => false, 'declared_value' => 0,
            'cod_amount' => 0, 'dropoff_zone_ids' => [], 'vehicle_multiplier_bp' => 10_000, 'surge_multiplier_bp' => 10_000, 'tax_rate_bp' => 0, 'discount' => 0,
        ]);
    }

    public function test_kinds_helpers_and_extras(): void
    {
        $this->assertSame(1_000, $this->price(['item_kind' => 'parcel'])['subtotal']);
        $this->assertSame(3_000, $this->price(['item_kind' => 'furniture'])['subtotal']);
        $this->assertSame(4_500, $this->price(['item_kind' => 'furniture', 'helpers' => true])['subtotal']);
        $this->assertSame(1_500, $this->price(['item_kind' => 'marketplace'])['subtotal']);
        $r = $this->price(['item_kind' => 'parcel', 'extras' => [['label' => 'storage', 'amount' => 1_500]], 'vehicle_multiplier_bp' => 20_000]);
        $this->assertSame(2_000 + 1_500, $r['subtotal']);   // the extra is not doubled by the vehicle multiplier
        $this->assertSame('storage', end($r['lines'])['label']);
    }
}
