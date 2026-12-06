<?php

namespace Tests\Unit;

use App\Modules\Booking\InstantQuoteService as Q;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Partner stores take documents (small) and parcels, never groceries, furniture or liquids. */
class StoreItemRuleTest extends TestCase
{
    public function test_rules(): void
    {
        Q::checkStoreItem(['package_type' => 'parcel', 'items_ok' => true, 'size' => 'large']);
        Q::checkStoreItem(['package_type' => 'document', 'items_ok' => true, 'size' => 'small']);
        foreach ([['package_type' => 'parcel', 'items_ok' => false, 'size' => 'small'], ['package_type' => 'document', 'items_ok' => true, 'size' => 'large'],
            ['package_type' => 'pallet', 'items_ok' => true, 'size' => 'small']] as $bad) {
            try {
                Q::checkStoreItem($bad);
                $this->fail('accepted '.json_encode($bad));
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
