<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * Cash on delivery (the driver collects money from the receiver). Allowed by region (Nigeria yes, Canada no) or by
 * PAYMENTS_ALLOW_COD. When it is off, every booking route that would create cash to collect is refused.
 */
class Cash
{
    public static function allowed(): bool
    {
        return (bool) config('region.cash_on_delivery', true);
    }

    /** Refuses a booking that asks the driver to collect cash when that is switched off. */
    public static function check(int $codAmount, string $field = 'cod_amount'): void
    {
        if ($codAmount > 0 && ! self::allowed()) {
            throw ValidationException::withMessages([$field => 'Drivers don\'t collect cash here: every delivery is paid online. Remove the cash-on-delivery amount.']);
        }
    }
}
