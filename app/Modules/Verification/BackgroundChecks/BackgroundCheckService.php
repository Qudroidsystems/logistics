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
            'requested_by' => $staffId, 'created_at' => now(), 'updated_at' => now(),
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
            ->whereIn('valid_until', [now()->addDays(30)->toDateString(), now()->toDateString()])->get(['id', 'name', 'valid_until']);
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

        return $due->count();
    }
}
