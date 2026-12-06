<?php

namespace App\Modules\Verification\BackgroundChecks;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Background checks on drivers: open, record or receive the outcome, renew. */
class BackgroundCheckService
{
    public const STATUSES = ['requested' => 'Requested', 'in_progress' => 'In progress', 'clear' => 'Clear', 'consider' => 'Needs a look', 'failed' => 'Not passed', 'cancelled' => 'Cancelled'];
    public const FINAL = ['clear', 'consider', 'failed', 'cancelled'];

    public function gateway(?string $name = null): BackgroundCheckGateway
    {
        $name ??= (string) config('background_checks.provider', 'manual');
        $class = config("background_checks.gateways.{$name}") ?? throw new RuntimeException("No background-check gateway called {$name}.");

        return app($class);
    }

    /** Pure: whether a check counts as passed today. */
    public static function passes(?object $check, ?Carbon $today = null): bool
    {
        if (! $check || $check->status !== 'clear') {
            return false;
        }

        return ! $check->valid_until || Carbon::parse($check->valid_until)->endOfDay()->gte($today ?? now());
    }

    /** Who a check can be about, and the links kept with it. */
    private function open(array $person, array $links, int $staffId, bool $consent): int
    {
        if (! $consent) {
            throw new RuntimeException('A background check needs the person\'s agreement. Confirm they have agreed in writing.');
        }
        $provider = (string) config('background_checks.provider', 'manual');
        $publicId = (string) Str::ulid();
        $r = $this->gateway($provider)->start(['name' => $person['name'], 'email' => $person['email'] ?? null, 'phone' => $person['phone'] ?? null, 'reference' => $publicId]);

        return DB::table('background_checks')->insertGetId($links + [
            'public_id' => $publicId, 'name' => $person['name'], 'email' => $person['email'] ?? null, 'phone' => $person['phone'] ?? null,
            'provider' => $provider, 'external_id' => $r['external_id'] ?? null, 'status' => $r['status'] ?? 'requested', 'summary' => $r['summary'] ?? null,
            'consent_confirmed' => true, 'requested_by' => $staffId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** A driver already in a company's team (joined by invitation, or added by staff). $ownerOperatorId = the company asking, or null for platform staff. */
    public function forDriver(int $driverProfileId, int $staffId, bool $consent, ?int $ownerOperatorId = null): int
    {
        $d = DB::table('driver_profiles as d')->join('users as u', 'u.id', '=', 'd.user_id')->where('d.id', $driverProfileId)
            ->when($ownerOperatorId, fn ($q) => $q->where('d.operator_id', $ownerOperatorId))
            ->first(['d.id', 'd.user_id', 'd.operator_id', 'u.name', 'u.email', 'u.phone_number']) ?? throw new RuntimeException('No such driver.');
        $open = DB::table('background_checks')->where('driver_profile_id', $d->id)->whereNotIn('status', self::FINAL)->value('id');
        if ($open) {
            return (int) $open;
        }

        return $this->open(['name' => $d->name, 'email' => $d->email, 'phone' => $d->phone_number],
            ['driver_profile_id' => $d->id, 'user_id' => $d->user_id, 'owner_operator_id' => $ownerOperatorId], $staffId, $consent);
    }

    /** A rider or company that signed up as a provider: checks the rider, or the company's owner. */
    public function forProvider(int $operatorId, int $staffId, bool $consent): int
    {
        $owner = DB::table('operator_members as m')->join('users as u', 'u.id', '=', 'm.user_id')->where('m.operator_id', $operatorId)
            ->where('m.role', 'owner')->orderBy('m.id')->first(['u.id', 'u.name', 'u.email', 'u.phone_number']) ?? throw new RuntimeException('This provider has no owner on record.');
        $open = DB::table('background_checks')->where('subject_operator_id', $operatorId)->whereNotIn('status', self::FINAL)->value('id');
        if ($open) {
            return (int) $open;
        }
        $profile = DB::table('driver_profiles')->where('operator_id', $operatorId)->where('user_id', $owner->id)->value('id');

        return $this->open(['name' => $owner->name, 'email' => $owner->email, 'phone' => $owner->phone_number],
            ['subject_operator_id' => $operatorId, 'user_id' => $owner->id, 'driver_profile_id' => $profile], $staffId, $consent);
    }

    public function latestForProvider(int $operatorId): ?object
    {
        return DB::table('background_checks')->where('subject_operator_id', $operatorId)->orderByDesc('id')->first();
    }

    private static array $cleared = [];

    /** Whether a driver has a clear, in-date check: their own, or one on the same person from their application or sign-up. */
    public static function driverCleared(int $driverProfileId): bool
    {
        if (! array_key_exists($driverProfileId, self::$cleared)) {
            try {
                $userId = DB::table('driver_profiles')->where('id', $driverProfileId)->value('user_id');
                $c = DB::table('background_checks')->where(fn ($q) => $q->where('driver_profile_id', $driverProfileId)->when($userId, fn ($w) => $w->orWhere('user_id', $userId)))
                    ->where('status', 'clear')->orderByDesc('completed_at')->first();
                self::$cleared[$driverProfileId] = self::passes($c);
            } catch (\Throwable) {
                self::$cleared[$driverProfileId] = true; // never block dispatch because the check table is unavailable
            }
        }

        return self::$cleared[$driverProfileId];
    }

    /** Once a "Drive with us" applicant is approved, their check follows them to their new driver profile. */
    public function linkApplication(int $applicationId, int $driverProfileId, int $userId): void
    {
        DB::table('background_checks')->where('driver_application_id', $applicationId)->update(['driver_profile_id' => $driverProfileId, 'user_id' => $userId, 'updated_at' => now()]);
    }

    /** Opens a check for a driver application (with the applicant's consent). */
    public function forApplication(int $applicationId, int $staffId): int
    {
        $a = DB::table('driver_applications')->where('id', $applicationId)->first() ?? throw new RuntimeException('No such application.');
        if (! $a->background_check_consent) {
            throw new RuntimeException('This applicant did not agree to a background check. Ask for their consent first.');
        }
        $open = DB::table('background_checks')->where('driver_application_id', $applicationId)->whereNotIn('status', self::FINAL)->value('id');
        if ($open) {
            return (int) $open;
        }
        $provider = (string) config('background_checks.provider', 'manual');
        $publicId = (string) Str::ulid();
        $r = $this->gateway($provider)->start(['name' => $a->name, 'email' => $a->email, 'phone' => $a->phone, 'reference' => $publicId]);

        return DB::table('background_checks')->insertGetId([
            'public_id' => $publicId, 'driver_application_id' => $applicationId, 'user_id' => $a->user_id, 'name' => $a->name, 'email' => $a->email, 'phone' => $a->phone,
            'provider' => $provider, 'external_id' => $r['external_id'] ?? null, 'status' => $r['status'] ?? 'requested', 'summary' => $r['summary'] ?? null,
            'consent_confirmed' => true, 'requested_by' => $staffId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Staff record the outcome themselves, optionally with the report file. */
    public function record(int $checkId, string $status, ?string $summary, ?UploadedFile $report, int $staffId): void
    {
        if (! in_array($status, self::FINAL, true)) {
            throw new RuntimeException('Choose clear, needs a look, not passed or cancelled.');
        }
        $path = $report?->store('background-checks', 'local');
        $this->finish($checkId, $status, $summary, null, $path, $staffId);
    }

    /** A connected service told us the result. */
    public function callback(string $provider, array $payload): bool
    {
        $r = $this->gateway($provider)->parseCallback($payload);
        if (! $r) {
            return false;
        }
        $id = DB::table('background_checks')->where('provider', $provider)->where('external_id', $r['external_id'])->value('id');
        if (! $id) {
            return false;
        }
        in_array($r['status'], self::FINAL, true)
            ? $this->finish((int) $id, $r['status'], $r['summary'] ?? null, $r['report_url'] ?? null, null, null)
            : DB::table('background_checks')->where('id', $id)->update(['status' => $r['status'], 'summary' => $r['summary'] ?? null, 'updated_at' => now()]);

        return true;
    }

    private function finish(int $id, string $status, ?string $summary, ?string $url, ?string $path, ?int $staffId): void
    {
        DB::table('background_checks')->where('id', $id)->update(array_filter([
            'status' => $status, 'summary' => $summary ? mb_substr($summary, 0, 500) : null, 'report_url' => $url, 'report_path' => $path, 'decided_by' => $staffId,
        ], fn ($v) => $v !== null) + [
            'completed_at' => now(), 'updated_at' => now(),
            'valid_until' => $status === 'clear' ? now()->addMonths((int) config('background_checks.valid_months', 12))->toDateString() : null,
        ]);
    }

    /** The latest check for an application (for the review page and the approval rule). */
    public function latestFor(int $applicationId): ?object
    {
        return DB::table('background_checks')->where('driver_application_id', $applicationId)->orderByDesc('id')->first();
    }

    /** Daily: tell staff about clear checks that run out within 30 days or have run out, once each. */
    public function renewals(): int
    {
        $due = DB::table('background_checks')->where('status', 'clear')->whereNotNull('valid_until')
            ->whereIn('valid_until', [now()->addDays(30)->toDateString(), now()->toDateString()])->get(['id', 'name', 'valid_until', 'owner_operator_id']);
        if ($due->isEmpty()) {
            return 0;
        }
        $notify = app(\App\Modules\Notifications\NotificationService::class);
        foreach (\App\Models\User::permission('Approve driver')->pluck('id') as $staff) {
            foreach ($due as $c) {
                try {
                    $notify->notify((int) $staff, 'driver.background_check_due', ['name' => $c->name, 'date' => $c->valid_until], '/ops/background-checks');
                } catch (\Throwable) {
                }
            }
        }

        // A company's own drivers: tell its owners and admins too.
        foreach ($due->whereNotNull('owner_operator_id') as $c) {
            $people = DB::table('operator_members')->where('operator_id', $c->owner_operator_id)->whereIn('role', ['owner', 'admin'])->where('status', 'active')->pluck('user_id');
            foreach ($people as $u) {
                try {
                    $notify->notify((int) $u, 'driver.background_check_due', ['name' => $c->name, 'date' => $c->valid_until], '/provider/background-checks');
                } catch (\Throwable) {
                }
            }
        }

        return $due->count();
    }
}
