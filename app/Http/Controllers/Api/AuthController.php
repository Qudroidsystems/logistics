<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Security\BiometricKeys;
use App\Modules\Identity\Security\TwoFactorService;
use App\Services\Activity\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Sign-in for the mobile and partner apps. A person registers once as a customer and can later also register as a
 * provider (company, rider or shopper) under the same account; the app picks the role from /auth/me.
 *
 * Phone numbers are not verified yet (that needs an SMS provider), so a phone is a login handle only, never proof of identity.
 */
class AuthController extends Controller
{
    public function register(Request $request)
    {
        $d = $request->validate([
            'name' => 'required|string|min:2|max:120',
            'email' => 'required|email:rfc|max:190|unique:users,email',
            'phone' => 'nullable|string|max:20',
            'password' => 'required|string|min:8|max:100',
            'device_name' => 'nullable|string|max:60',
            'referral_code' => 'nullable|string|max:16',
            'offers' => 'nullable|boolean',
        ]);
        $phone = isset($d['phone']) ? self::normalizePhone($d['phone']) : null;
        if ($phone !== null && (strlen($phone) < 10 || DB::table('users')->where('phone_number', $phone)->exists())) {
            return response()->json(['message' => 'That phone number cannot be used.', 'errors' => ['phone' => ['That phone number cannot be used.']]], 422);
        }

        $user = DB::transaction(function () use ($d, $phone) {
            $u = User::create(['name' => $d['name'], 'email' => strtolower($d['email']), 'phone_number' => $phone, 'password' => Hash::make($d['password'])]);
            DB::table('customer_profiles')->insert([
                'public_id' => (string) Str::ulid(), 'user_id' => $u->id, 'referral_code' => strtoupper(Str::random(8)), 'created_at' => now(), 'updated_at' => now(),
                // Offers only when the customer ticked the box.
                'marketing_opt_in' => (bool) ($d['offers'] ?? false), 'marketing_changed_at' => isset($d['offers']) ? now() : null,
            ]);
            // Invited by a friend: an unknown code is ignored rather than blocking sign-up.
            app(\App\Modules\Marketing\ReferralService::class)->attach($u->id, $d['referral_code'] ?? null);

            return $u;
        });

        return response()->json($this->session($user, $d['device_name'] ?? 'app'), 201);
    }

    public function login(Request $request)
    {
        $d = $request->validate(['login' => 'required|string|max:190', 'password' => 'required|string|max:100', 'device_name' => 'nullable|string|max:60']);
        $key = 'api-login:'.Str::lower($d['login']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['error' => 'too_many_attempts', 'message' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.'], 429);
        }

        $login = trim($d['login']);
        $user = str_contains($login, '@')
            ? User::where('email', strtolower($login))->first()
            : User::where('phone_number', self::normalizePhone($login))->first();

        // One message for "no such user" and "wrong password" so the response does not reveal which accounts exist.
        if (! $user || ! Hash::check($d['password'], $user->password)) {
            RateLimiter::hit($key, 60);

            return response()->json(['error' => 'invalid_credentials', 'message' => 'Email, phone or password is wrong.'], 401);
        }
        if ($user->is_disabled || ! in_array($user->status ?? 'active', ['active'], true)) {
            return response()->json(['error' => 'account_disabled', 'message' => 'This account is not active. Contact support.'], 403);
        }
        RateLimiter::clear($key);

        // Two-step sign-in: no token yet; the app sends the code with this challenge to /auth/two-factor.
        if (app(TwoFactorService::class)->enabled($user)) {
            return response()->json([
                'error' => 'two_factor_required', 'message' => 'Enter the 6-digit code from your authenticator app.',
                'challenge' => Crypt::encryptString(json_encode(['uid' => $user->id, 'exp' => time() + self::CHALLENGE_SECONDS, 'device' => $d['device_name'] ?? 'app'])),
                'expires_in' => self::CHALLENGE_SECONDS,
            ], 403);
        }

        return response()->json($this->signedIn($user, $d['device_name'] ?? 'app'));
    }

    public const CHALLENGE_SECONDS = 300;

    /** Second step of an API sign-in: the challenge from /auth/login plus an app code or a recovery code. */
    public function twoFactor(Request $request, TwoFactorService $tf)
    {
        $d = $request->validate(['challenge' => 'required|string|max:2000', 'code' => 'required|string|max:32']);
        try {
            $c = json_decode(Crypt::decryptString($d['challenge']), true);
        } catch (\Throwable) {
            $c = null;
        }
        if (! is_array($c) || ($c['exp'] ?? 0) < time() || ! ($user = User::find($c['uid'] ?? 0))) {
            return response()->json(['error' => 'challenge_expired', 'message' => 'That took too long. Sign in again.'], 401);
        }
        $key = 'api-2fa:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['error' => 'too_many_attempts', 'message' => 'Too many wrong codes. Try again in '.RateLimiter::availableIn($key).' seconds.'], 429);
        }
        if ($user->is_disabled || ! in_array($user->status ?? 'active', ['active'], true)) {
            return response()->json(['error' => 'account_disabled', 'message' => 'This account is not active. Contact support.'], 403);
        }
        if (! $tf->verify($user, $d['code'])) {
            RateLimiter::hit($key, 600);
            ActivityLogger::log($user->id, 'login_failed', 'Wrong two-step sign-in code (app)');

            return response()->json(['error' => 'invalid_code', 'message' => 'That code is not right.'], 422);
        }
        RateLimiter::clear($key);

        return response()->json($this->signedIn($user, (string) ($c['device'] ?? 'app')));
    }

    private function signedIn(User $user, string $device): array
    {
        DB::table('users')->where('id', $user->id)->update(['last_login_at' => now(), 'last_active_at' => now()]);

        return $this->session($user, $device);
    }

    // ---------------------------------------------------------------- fingerprint / Face ID

    /**
     * Turns on fingerprint / Face ID sign-in for this phone. Called by a signed-in app; the phone stores the key behind
     * its biometric check. Two-step sign-in is not asked again on this phone: the key itself proves it is the phone
     * that passed it, and the fingerprint or face proves the person.
     */
    public function biometricEnable(Request $request, BiometricKeys $keys)
    {
        $d = $request->validate(['device_id' => 'required|string|min:8|max:64', 'device_name' => 'nullable|string|max:60']);
        $key = $keys->enable($request->user(), $d['device_id'], $d['device_name'] ?? null);
        ActivityLogger::log($request->user()->id, 'biometric_enabled', 'Fingerprint / Face ID sign-in turned on ('.($d['device_name'] ?? 'app').')');

        return response()->json(['key' => $key], 201);
    }

    public function biometricDisable(Request $request, BiometricKeys $keys)
    {
        $d = $request->validate(['device_id' => 'required|string|max:64']);
        $keys->disable($request->user(), $d['device_id']);

        return response()->json(['ok' => true]);
    }

    /** Sign-in with the key the phone released after a fingerprint or face check. Returns a session and the next key. */
    public function biometricLogin(Request $request, BiometricKeys $keys)
    {
        $d = $request->validate(['key' => 'required|string|max:200', 'device_id' => 'required|string|max:64', 'device_name' => 'nullable|string|max:60']);
        $limit = 'api-bio:'.$request->ip();
        if (RateLimiter::tooManyAttempts($limit, 10)) {
            return response()->json(['error' => 'too_many_attempts', 'message' => 'Too many attempts. Try again in '.RateLimiter::availableIn($limit).' seconds.'], 429);
        }
        $hit = $keys->use($d['key'], $d['device_id']);
        if (! $hit) {
            RateLimiter::hit($limit, 60);

            return response()->json(['error' => 'biometric_invalid', 'message' => 'Sign in with your password this time, then turn fingerprint sign-in back on.'], 401);
        }
        [$user, $next] = $hit;
        if ($user->is_disabled || ! in_array($user->status ?? 'active', ['active'], true)) {
            $keys->disableAll($user->id);

            return response()->json(['error' => 'account_disabled', 'message' => 'This account is not active. Contact support.'], 403);
        }
        ActivityLogger::log($user->id, 'login', 'Signed in with fingerprint / Face ID ('.($d['device_name'] ?? 'app').')');

        return response()->json(['biometric_key' => $next] + $this->signedIn($user, $d['device_name'] ?? 'app'));
    }

    public function me(Request $request)
    {
        return response()->json($this->profile($request->user()));
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['ok' => true]);
    }

    /** Sign out everywhere, for a lost phone. Fingerprint / Face ID sign-in stops working on every phone too. */
    public function logoutAll(Request $request)
    {
        $request->user()->tokens()->delete();
        app(BiometricKeys::class)->disableAll($request->user()->id);

        return response()->json(['ok' => true]);
    }

    public function changePassword(Request $request)
    {
        $d = $request->validate(['current_password' => 'required|string', 'password' => 'required|string|min:8|max:100|different:current_password']);
        $user = $request->user();
        if (! Hash::check($d['current_password'], $user->password)) {
            return response()->json(['error' => 'invalid_credentials', 'message' => 'Your current password is wrong.'], 422);
        }
        DB::table('users')->where('id', $user->id)->update(['password' => Hash::make($d['password']), 'must_change_password' => false, 'updated_at' => now()]);
        // Every other device signs in again; this one stays signed in.
        $user->tokens()->where('id', '!=', $user->currentAccessToken()->id ?? 0)->delete();

        return response()->json(['ok' => true]);
    }

    // ----------------------------------------------------------------

    private function session(User $user, string $device): array
    {
        return ['token' => $user->createToken($device)->plainTextToken, 'token_type' => 'Bearer'] + $this->profile($user);
    }

    private function profile(User $user): array
    {
        $memberships = DB::table('operator_members as m')->join('operators as o', 'o.id', '=', 'm.operator_id')->where('m.user_id', $user->id)->where('m.status', 'active')
            ->get(['o.public_id as operator_id', 'o.type', 'o.display_name', 'o.status', 'm.role', 'o.id as _id']);
        $current = (int) $user->current_operator_id;

        return [
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone_number, 'email_verified' => $user->email_verified_at !== null, 'phone_verified' => $user->phone_verified_at !== null, 'must_change_password' => (bool) $user->must_change_password, 'two_factor' => $user->two_factor_confirmed_at !== null],
            'customer' => DB::table('customer_profiles')->where('user_id', $user->id)->exists(),
            'operators' => $memberships->map(fn ($m) => [
                'operator_id' => $m->operator_id, 'type' => $m->type, 'name' => $m->display_name, 'status' => $m->status, 'role' => $m->role, 'current' => (int) $m->_id === $current,
            ])->values(),
            'staff' => $user->getAllPermissions()->isNotEmpty() || $user->roles()->exists(),
        ];
    }

    /**
     * The stored form of a phone number (see App\Support\Phone::store): Nigerian installs keep "08012345678" for
     * +2348012345678, 2348012345678 and 08012345678; other countries keep "+12263398404". Something that is not a
     * phone number is kept as its digits, as before, so a login lookup simply finds nobody.
     */
    public static function normalizePhone(string $raw): string
    {
        if (($stored = \App\Support\Phone::store($raw)) !== null) {
            return $stored;
        }
        $p = preg_replace('/[^\d+]/', '', trim($raw));
        if (str_starts_with($p, '+234')) {
            $p = '0'.substr($p, 4);
        } elseif (str_starts_with($p, '234') && strlen($p) >= 13) {
            $p = '0'.substr($p, 3);
        }

        return ltrim($p, '+') === $p ? $p : ltrim($p, '+');
    }
}
