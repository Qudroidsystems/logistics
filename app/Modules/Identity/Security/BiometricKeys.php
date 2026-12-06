<?php

namespace App\Modules\Identity\Security;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Keys for fingerprint / Face ID sign-in on the apps.
 *
 * A key is "<row id>.<secret>". The phone keeps it in secure storage behind the biometric check; the server keeps a
 * SHA-256 of the secret. Each sign-in swaps the secret for a new one, so a copied key works once at most and the
 * phone that holds the real one notices. A key stops working when the password changes, on "sign out everywhere",
 * when the account is disabled, or after a year unused.
 */
class BiometricKeys
{
    public const MAX_PER_USER = 10;

    public const UNUSED_DAYS = 365;

    /** Turns biometric sign-in on for this phone (replacing any older key for it). Returns the key to store. */
    public function enable(User $user, string $deviceId, ?string $deviceName): string
    {
        $secret = Str::random(48);
        $row = ['secret_hash' => hash('sha256', $secret), 'password_mark' => $this->mark($user), 'device_name' => $deviceName ? Str::limit($deviceName, 60, '') : null, 'updated_at' => now()];

        $id = DB::transaction(function () use ($user, $deviceId, $row) {
            DB::table('biometric_keys')->updateOrInsert(['user_id' => $user->id, 'device_id' => $deviceId], $row + ['created_at' => now(), 'last_used_at' => null]);
            // Keep the newest few phones only.
            $keep = DB::table('biometric_keys')->where('user_id', $user->id)->orderByDesc('updated_at')->limit(self::MAX_PER_USER)->pluck('id');
            DB::table('biometric_keys')->where('user_id', $user->id)->whereNotIn('id', $keep)->delete();

            return (int) DB::table('biometric_keys')->where('user_id', $user->id)->where('device_id', $deviceId)->value('id');
        });

        return $id.'.'.$secret;
    }

    /**
     * Checks a key from a phone. On success returns the user and a fresh key that replaces the old one.
     *
     * @return array{0: User, 1: string}|null
     */
    public function use(string $key, string $deviceId): ?array
    {
        [$id, $secret] = array_pad(explode('.', $key, 2), 2, '');
        if (! ctype_digit($id) || $secret === '') {
            return null;
        }

        return DB::transaction(function () use ($id, $secret, $deviceId) {
            $row = DB::table('biometric_keys')->where('id', (int) $id)->lockForUpdate()->first();
            if (! $row || $row->device_id !== $deviceId || ! hash_equals($row->secret_hash, hash('sha256', $secret))) {
                return null;
            }
            $user = User::find($row->user_id);
            $stale = $row->last_used_at && now()->diffInDays($row->last_used_at, true) > self::UNUSED_DAYS
                || ! $row->last_used_at && now()->diffInDays($row->created_at, true) > self::UNUSED_DAYS;
            if (! $user || $stale || ! hash_equals($row->password_mark, $this->mark($user))) {
                DB::table('biometric_keys')->where('id', $row->id)->delete();

                return null;
            }
            $next = Str::random(48);
            DB::table('biometric_keys')->where('id', $row->id)->update(['secret_hash' => hash('sha256', $next), 'last_used_at' => now(), 'updated_at' => now()]);

            return [$user, $row->id.'.'.$next];
        });
    }

    public function disable(User $user, string $deviceId): void
    {
        DB::table('biometric_keys')->where('user_id', $user->id)->where('device_id', $deviceId)->delete();
    }

    public function disableAll(int $userId): void
    {
        DB::table('biometric_keys')->where('user_id', $userId)->delete();
    }

    /** Phones that can sign in with a fingerprint or face. */
    public function list(int $userId): array
    {
        return DB::table('biometric_keys')->where('user_id', $userId)->orderByDesc('updated_at')
            ->get(['id', 'device_name', 'created_at', 'last_used_at'])->map(fn ($r) => (array) $r)->all();
    }

    private function mark(User $user): string
    {
        return hash('sha256', 'bio|'.$user->getAuthPassword());
    }
}
