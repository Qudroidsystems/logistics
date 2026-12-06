<?php

namespace Tests\Unit;

use App\Modules\CrossBorder\CrossBorderService as X;
use RuntimeException;
use Tests\TestCase;

class CrossBorderRulesTest extends TestCase
{
    private function lane(array $o = []): object
    {
        return (object) ($o + ['base_fee' => 1500000, 'per_kg_fee' => 250000, 'customs_fee' => 300000, 'duties_paid_by' => 'receiver', 'duty_rate_bp' => 2000]);
    }

    public function test_charges_count_started_kilograms(): void
    {
        $c = X::charges($this->lane(), 2100, 5000000);
        $this->assertSame(1500000 + 3 * 250000, $c['international']);
        $this->assertSame(300000, $c['customs']);
        $this->assertArrayNotHasKey('duties', $c, 'receiver pays duties: nothing charged now');
        $this->assertSame(1750000, X::charges($this->lane(), 0, 0)['international'], 'at least one kilogram');
    }

    public function test_sender_paid_duties_are_estimated_from_the_value(): void
    {
        $c = X::charges($this->lane(['duties_paid_by' => 'sender']), 1000, 5000000);
        $this->assertSame(1000000, $c['duties']);
    }

    public function test_a_good_declaration_is_tidied_and_totalled(): void
    {
        config(['region.country' => 'NG']);
        [$items, $total] = X::declaration([
            ['description' => ' Cotton T-shirts ', 'hs_code' => '6109.10', 'qty' => 3, 'unit_value' => 500000, 'origin' => 'ng'],
            ['description' => '', 'qty' => 1, 'unit_value' => 1],
            ['description' => 'Leather sandals', 'qty' => 1, 'unit_value' => 1200000],
        ], 'sale');
        $this->assertCount(2, $items, 'empty lines are dropped');
        $this->assertSame('610910', $items[0]['hs_code']);
        $this->assertSame('NG', $items[1]['origin']);
        $this->assertSame(2700000, $total);
    }

    public function test_vague_descriptions_are_refused(): void
    {
        $this->expectException(RuntimeException::class);
        X::declaration([['description' => 'goods', 'qty' => 1, 'unit_value' => 100]], 'sale');
    }

    public function test_documents_may_have_no_value_but_goods_must(): void
    {
        [, $total] = X::declaration([['description' => 'Signed contracts', 'qty' => 1, 'unit_value' => 0]], 'documents');
        $this->assertSame(0, $total);
        $this->expectException(RuntimeException::class);
        X::declaration([['description' => 'Signed contracts', 'qty' => 1, 'unit_value' => 0]], 'sale');
    }

    public function test_value_limit_and_hs_code_format(): void
    {
        try {
            X::declaration([['description' => 'Phone', 'qty' => 2, 'unit_value' => 600], ['description' => 'Case', 'qty' => 1, 'unit_value' => 100]], 'sale', 1000);
            $this->fail('over the limit');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('limit', $e->getMessage());
        }
        $this->expectException(RuntimeException::class);
        X::declaration([['description' => 'Phone', 'hs_code' => '8517', 'qty' => 1, 'unit_value' => 600]], 'sale');
    }

    public function test_stage_moves(): void
    {
        $this->assertContains('customs_hold', X::NEXT['in_transit']);
        $this->assertSame([], X::NEXT['delivered']);
        foreach (X::NEXT as $from => $to) {
            $this->assertArrayHasKey($from, X::STAGES);
            foreach ($to as $t) {
                $this->assertArrayHasKey($t, X::STAGES);
            }
        }
    }
}
