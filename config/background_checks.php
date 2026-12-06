<?php

return [
    // Which service runs checks. "manual": staff record the outcome themselves (e.g. from a police report).
    // A connected service is added as a gateway class in app/Modules/Verification/BackgroundChecks/ and named here.
    'provider' => env('BACKGROUND_CHECK_PROVIDER', 'manual'),

    // Approving a "Drive with us" application needs a clear check first.
    'required' => (bool) env('BACKGROUND_CHECK_REQUIRED', false),

    // Approving a rider or company that signed up as a provider needs a clear check on the rider / owner first.
    'required_for_providers' => (bool) env('BACKGROUND_CHECK_REQUIRED_FOR_PROVIDERS', false),

    // Drivers without a clear, in-date check are not offered jobs. Turn on only once your current drivers are checked.
    'required_for_dispatch' => (bool) env('BACKGROUND_CHECK_REQUIRED_FOR_DISPATCH', false),

    // How long a clear result counts before it must be renewed.
    'valid_months' => (int) env('BACKGROUND_CHECK_VALID_MONTHS', 12),

    // Shared secret a connected service signs its result callbacks with (HMAC-SHA256 of the raw body, hex).
    'webhook_secret' => env('BACKGROUND_CHECK_WEBHOOK_SECRET'),

    'gateways' => [
        'manual' => \App\Modules\Verification\BackgroundChecks\ManualGateway::class,
    ],
];
