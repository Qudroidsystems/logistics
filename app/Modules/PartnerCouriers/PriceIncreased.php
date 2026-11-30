<?php

namespace App\Modules\PartnerCouriers;

use RuntimeException;

/** The chosen courier now costs more than the merchant allowed (max_price). Nothing was booked. */
class PriceIncreased extends RuntimeException
{
    public function __construct(public readonly int $price, public readonly int $maxPrice)
    {
        parent::__construct('The delivery price went up to '.$price.' (more than the allowed '.$maxPrice.'). Nothing was booked: choose again or raise max_price.');
    }
}
