<?php

namespace App\Modules\Verification\BackgroundChecks;

/**
 * A background-check service. To connect one (Certn, Sterling, a local police-check partner…), implement this with
 * that service's current API, add it to config/background_checks.php 'gateways', and set BACKGROUND_CHECK_PROVIDER.
 */
interface BackgroundCheckGateway
{
    /**
     * Start a check for a person. Return the service's id for it and the starting status, or null id for a check
     * that staff will complete by hand.
     *
     * @param array{name: string, email: ?string, phone: ?string, reference: string} $person
     * @return array{external_id: ?string, status: string, summary?: ?string}
     */
    public function start(array $person): array;

    /**
     * Read a result callback from the service (already signature-checked). Return null if it isn't about a check.
     *
     * @return array{external_id: string, status: string, summary?: ?string, report_url?: ?string}|null
     */
    public function parseCallback(array $payload): ?array;
}
