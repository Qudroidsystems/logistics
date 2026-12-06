<?php

namespace App\Modules\Verification\BackgroundChecks;

/** No outside service: the check is opened, and staff record the outcome (e.g. after reading a police report). */
class ManualGateway implements BackgroundCheckGateway
{
    public function start(array $person): array
    {
        return ['external_id' => null, 'status' => 'requested', 'summary' => 'Waiting for staff to record the outcome.'];
    }

    public function parseCallback(array $payload): ?array
    {
        return null;
    }
}
