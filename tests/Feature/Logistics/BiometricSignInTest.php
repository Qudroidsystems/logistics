<?php

namespace Tests\Feature\Logistics;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BiometricSignInTest extends TestCase
{
    use RefreshDatabase;

    private const DEVICE = 'a1b2c3d4e5f6a7b8c9d0e1f2';

    private function user(): User
    {
        return User::create(['name' => 'Ada', 'email' => 'ada@example.test', 'password' => Hash::make('secret-pass-1')]);
    }

    /** Signs in with the password and turns biometric sign-in on. Returns the key the phone keeps. */
    private function enable(): string
    {
        $token = $this->postJson('/api/v1/auth/login', ['login' => 'ada@example.test', 'password' => 'secret-pass-1'])->assertOk()->json('token');

        return $this->withToken($token)->postJson('/api/v1/auth/biometric', ['device_id' => self::DEVICE, 'device_name' => 'Pixel 8'])->assertCreated()->json('key');
    }

    private function bio(string $key, string $device = self::DEVICE)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => ''])->postJson('/api/v1/auth/biometric/login', ['key' => $key, 'device_id' => $device, 'device_name' => 'customer-app']);
    }

    public function test_a_phone_signs_in_with_its_key_and_gets_a_new_one_each_time(): void
    {
        $this->user();
        $key = $this->enable();

        $res = $this->bio($key)->assertOk();
        $this->assertNotEmpty($res->json('token'));
        $this->assertSame('ada@example.test', $res->json('user.email'));
        $next = $res->json('biometric_key');
        $this->assertNotSame($key, $next);

        // The old key is spent: a copy of it no longer works.
        $this->bio($key)->assertStatus(401)->assertJson(['error' => 'biometric_invalid']);
        $this->bio($next)->assertOk();
        $this->assertSame(1, DB::table('biometric_keys')->count());
        $this->assertDatabaseMissing('biometric_keys', ['secret_hash' => hash('sha256', explode('.', $key, 2)[1])]);
    }

    public function test_a_key_only_works_on_its_own_phone(): void
    {
        $this->user();
        $this->bio($this->enable(), 'ffffffffffffffffffffffff')->assertStatus(401);
    }

    public function test_a_password_change_stops_every_key(): void
    {
        $u = $this->user();
        $key = $this->enable();
        DB::table('users')->where('id', $u->id)->update(['password' => Hash::make('another-pass-2')]);

        $this->bio($key)->assertStatus(401);
        $this->assertSame(0, DB::table('biometric_keys')->count());
    }

    public function test_sign_out_everywhere_and_turning_it_off_remove_keys(): void
    {
        $this->user();
        $key = $this->enable();
        $token = $this->postJson('/api/v1/auth/login', ['login' => 'ada@example.test', 'password' => 'secret-pass-1'])->json('token');
        $this->withToken($token)->postJson('/api/v1/auth/biometric/disable', ['device_id' => self::DEVICE])->assertOk();
        $this->bio($key)->assertStatus(401);

        $key = $this->enable();
        $token = $this->postJson('/api/v1/auth/login', ['login' => 'ada@example.test', 'password' => 'secret-pass-1'])->json('token');
        $this->withToken($token)->postJson('/api/v1/auth/logout-all')->assertOk();
        $this->bio($key)->assertStatus(401);
    }

    public function test_a_disabled_account_cannot_use_its_key(): void
    {
        $u = $this->user();
        $key = $this->enable();
        DB::table('users')->where('id', $u->id)->update(['is_disabled' => true]);

        $this->bio($key)->assertStatus(403);
        $this->assertSame(0, DB::table('biometric_keys')->count());
    }

    public function test_rubbish_keys_are_refused(): void
    {
        $this->bio('nonsense')->assertStatus(401);
        $this->bio('12.abc')->assertStatus(401);
    }
}
