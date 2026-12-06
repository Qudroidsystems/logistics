<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Tenancy\Models\OperatorCapability;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Demo logins for every kind of user, so you can try each screen and app.
 *
 *   php artisan db:seed --class=DemoAccountsSeeder
 *
 * All accounts use the password in DEMO_PASSWORD (default "Demo@12345") and @demo.test emails. Every demo person and
 * business starts with DEMO_WALLET_AMOUNT (default 50,000) in their wallet.
 * Phone sign-in works too: each account's number is shown in the table this prints.
 * Safe to run more than once. Refuses to run in production unless DEMO_SEED_IN_PRODUCTION=true.
 * Run the normal seeders first (php artisan db:seed).
 */
class DemoAccountsSeeder extends Seeder
{
    private string $password;
    private array $made = [];

    /** User ids that get the demo wallet money. */
    private array $people = [];

    public function run(): void
    {
        if (app()->environment('production') && ! filter_var(env('DEMO_SEED_IN_PRODUCTION', false), FILTER_VALIDATE_BOOLEAN)) {
            $this->command?->error('Not seeding demo logins in production. Set DEMO_SEED_IN_PRODUCTION=true if you really want them.');

            return;
        }
        $this->password = (string) env('DEMO_PASSWORD', 'Demo@12345');
        $cityId = $this->city();

        // ---- Back office (platform staff): one login per role
        $staff = [
            'Super Admin' => ['superadmin', 'Sade Super Admin', 'admin'],
            'Operations Manager' => ['ops', 'Olu Operations', 'admin'],
            'Dispatcher' => ['dispatch', 'Dayo Dispatcher', 'dispatcher'],
            'Support Agent' => ['support', 'Sola Support', 'support'],
            'Finance Manager' => ['finance', 'Funmi Finance', 'finance'],
            'Vendor Manager' => ['vendors', 'Victor Vendor Manager', null],
            'Driver Manager' => ['drivers', 'Dami Driver Manager', 'driver_manager'],
            'Shopper Manager' => ['shoppers', 'Shola Shopper Manager', null],
            'Compliance Officer' => ['compliance', 'Chidi Compliance', null],
            'Warehouse Manager' => ['warehouse', 'Wale Warehouse', null],
            'Analyst' => ['analyst', 'Ada Analyst', null],
        ];
        foreach ($staff as $role => [$handle, $name, $opRole]) {
            $u = $this->user("{$handle}@demo.test", $name);
            if (Role::where('name', $role)->where('guard_name', 'web')->exists() && ! $u->hasRole($role)) {
                $u->assignRole($role);
            }
            if ($opRole) {
                $this->member(1, $u->id, $opRole);
            }
            $this->note('Back office', $role, $u, $opRole ? '/ops (also /provider for the platform account)' : '/ops');
        }

        // ---- A delivery company with its whole team (use it as the house operator in company mode)
        $company = $this->operator('company', 'Swift Couriers Ltd', 'Swift Couriers', $cityId);
        $teamRoles = ['owner' => 'Owner', 'admin' => 'Admin', 'dispatcher' => 'Dispatcher', 'finance' => 'Finance', 'support' => 'Support', 'driver_manager' => 'Driver manager'];
        foreach ($teamRoles as $role => $label) {
            $u = $this->user("swift.{$role}@demo.test", "Swift {$label}");
            $this->member($company, $u->id, $role);
            $this->note('Delivery company (Swift Couriers)', $label, $u, '/provider');
        }
        foreach ([['swift.driver1', 'Kunle Driver', 'motorbike', 'SWF-101'], ['swift.driver2', 'Bisi Driver', 'car', 'SWF-202']] as [$h, $name, $type, $plate]) {
            $u = $this->user("{$h}@demo.test", $name);
            $this->member($company, $u->id, 'driver');
            $this->driver($company, $u->id, $type, $plate);
            $this->note('Delivery company (Swift Couriers)', 'Driver', $u, 'Driver app (or /driver on the web)');
        }

        // ---- An independent rider, a market shopper and a franchise
        $rider = $this->operator('independent_driver', 'Tunde Rider', 'Tunde Rides', $cityId);
        $u = $this->user('rider@demo.test', 'Tunde Rider');
        $this->member($rider, $u->id, 'owner');
        $this->driver($rider, $u->id, 'motorbike', 'RDR-303');
        $this->note('Independent rider', 'Rider (owner of their own provider account)', $u, 'Driver app, and /provider');

        $shopper = $this->operator('market_shopper', 'Mama Nkechi Errands', 'Nkechi Market Runs', $cityId);
        $u = $this->user('shopper@demo.test', 'Nkechi Shopper');
        $this->member($shopper, $u->id, 'owner');
        $this->driver($shopper, $u->id, 'bicycle', null);
        $this->note('Market shopper', 'Shopper', $u, 'Driver app, and /provider');

        $franchise = $this->operator('franchise', 'Ikeja Express Franchise Ltd', 'Ikeja Express', $cityId, 1000);
        $u = $this->user('franchise@demo.test', 'Ike Franchise Owner');
        $this->member($franchise, $u->id, 'owner');
        $this->note('Franchise', 'Franchise owner', $u, '/provider (staff see it in /ops/franchises)');

        // ---- An online shop (merchant) with its owner
        $shopOp = $this->operator('merchant', 'Demo Shop Ltd', 'Demo Shop', $cityId);
        $u = $this->user('merchant@demo.test', 'Mira Merchant');
        $this->member($shopOp, $u->id, 'owner');
        $merchantId = DB::table('merchants')->where('operator_id', $shopOp)->value('id') ?? DB::table('merchants')->insertGetId([
            'public_id' => (string) Str::ulid(), 'operator_id' => $shopOp, 'merchant_code' => 'DEMO-'.Str::upper(Str::random(6)), 'display_name' => 'Demo Shop',
            'support_email' => 'merchant@demo.test', 'status' => 'verified', 'settlement_mode' => 'prepaid_wallet', 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('merchant_branding')->updateOrInsert(['merchant_id' => $merchantId], ['marketplace_display_name' => config('app.name'), 'updated_at' => now(), 'created_at' => now()]);
        $this->note('Online shop (merchant)', 'Shop owner', $u, '/merchant');

        // ---- A drop-off store and its counter staff
        $u = $this->user('store@demo.test', 'Sam Store Counter');
        $centre = DB::table('dropoff_centres')->where('code', 'DEMO1')->value('id');
        if (! $centre) {
            [$lat, $lng] = $this->cityPoint($cityId);
            DB::insert("INSERT INTO dropoff_centres (public_id, code, name, line1, city_id, point, phone, email, opening_hours, commission_flat, commission_bp, status, created_at, updated_at)
                        VALUES (?, 'DEMO1', 'Demo Corner Store', '1 Demo Street', ?, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?, 'store@demo.test', 'Mon–Sat 9am–8pm', 0, 1000, 'active', now(), now())",
                [(string) Str::ulid(), $cityId, $lng + 0.01, $lat + 0.01, $this->phoneFor('store@demo.test')]);
            $centre = DB::table('dropoff_centres')->where('code', 'DEMO1')->value('id');
        }
        DB::table('dropoff_centre_users')->updateOrInsert(['dropoff_centre_id' => $centre, 'user_id' => $u->id], ['created_at' => now(), 'updated_at' => now()]);
        $this->note('Drop-off store', 'Counter staff', $u, '/counter');

        // ---- Customers
        foreach ([['customer', 'Chioma Customer'], ['customer2', 'Emeka Customer']] as [$h, $name]) {
            $u = $this->user("{$h}@demo.test", $name);
            if (! DB::table('customer_profiles')->where('user_id', $u->id)->exists()) {
                DB::table('customer_profiles')->insert(['public_id' => (string) Str::ulid(), 'user_id' => $u->id, 'referral_code' => Str::upper(Str::random(8)),
                    'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->note('Customer', 'Customer', $u, 'Customer app, or /account on the web');
        }

        $this->fund(array_keys($this->people), [$company, $rider, $shopper, $franchise, $shopOp]);
        $this->print($company);
    }

    /**
     * Demo money (DEMO_WALLET_AMOUNT, default 50,000 in the region's currency) in every demo person's wallet and in
     * each demo business's wallet, posted through the ledger like a top-up so the books still balance. Given once:
     * running the seeder again does not top wallets back up.
     */
    private function fund(array $userIds, array $operatorIds): void
    {
        $amount = (int) round((float) env('DEMO_WALLET_AMOUNT', 50000) * 100);
        if ($amount <= 0) {
            return;
        }
        $ledger = app(\App\Modules\Payments\Ledger\LedgerPoster::class);
        $accounts = app(\App\Modules\Payments\Ledger\AccountResolver::class);
        $wallets = app(\App\Modules\Payments\WalletService::class);
        $clearing = $accounts->platform('gateway_clearing');

        $give = function (string $key, int $account, string $what) use ($ledger, $clearing, $amount) {
            $ledger->post($key, ['operator_id' => 1, 'kind' => 'topup', 'description' => "Demo money ({$what})"], [
                ['account_id' => $clearing, 'direction' => 'debit', 'amount' => $amount],
                ['account_id' => $account, 'direction' => 'credit', 'amount' => $amount],
            ]);
        };
        foreach ($userIds as $id) {
            $wallets->ensureWallet((int) $id);
            $give("demo-wallet-user-{$id}", $accounts->wallet('customer', (int) $id, 1), 'personal wallet');
        }
        foreach (array_unique($operatorIds) as $op) {
            $give("demo-wallet-operator-{$op}", $accounts->wallet('operator', (int) $op, (int) $op), 'business wallet');
        }
        $this->command?->info('Demo wallets: '.\App\Support\Money::whole($amount).' each for '.count($userIds).' people and '.count(array_unique($operatorIds)).' businesses.');
    }

    // ------------------------------------------------------------------ helpers

    private function user(string $email, string $name): User
    {
        $u = User::where('email', $email)->first();
        if (! $u) {
            $phone = $this->phoneFor($email);
            $u = User::create(['name' => $name, 'email' => $email, 'phone_number' => User::where('phone_number', $phone)->exists() ? null : $phone, 'password' => Hash::make($this->password)]);
        }
        // Demo accounts always have the demo password, a confirmed email and no forced password change.
        $u->forceFill(['password' => Hash::make($this->password), 'email_verified_at' => $u->email_verified_at ?? now(), 'must_change_password' => false])->save();
        DB::table('users')->where('id', $u->id)->whereNull('public_id')->update(['public_id' => (string) Str::ulid()]);
        if (! $u->phone_number && ! User::where('phone_number', $this->phoneFor($email))->exists()) {
            $u->forceFill(['phone_number' => $this->phoneFor($email)])->save();
        }

        return $u;
    }

    /** The same demo phone number for the same email every time: 0801 00x xxxx in Nigeria, (555) 01x-xxxx in Canada. */
    private function phoneFor(string $email): string
    {
        $n = str_pad((string) (crc32($email) % 100000), 5, '0', STR_PAD_LEFT);
        $local = config('region.country') === 'CA' ? '55501'.$n : '080100'.$n;

        return \App\Support\Phone::store($local) ?? $local;
    }

    private function member(int $operatorId, int $userId, string $role): void
    {
        DB::table('operator_members')->updateOrInsert(['operator_id' => $operatorId, 'user_id' => $userId],
            ['role' => $role, 'status' => 'active', 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('users')->where('id', $userId)->whereNull('current_operator_id')->update(['current_operator_id' => $operatorId]);
    }

    /** An approved, active operator of this type, with its profile and application where providers have them. */
    private function operator(string $type, string $legal, string $display, int $cityId, int $commissionBp = 0): int
    {
        $slug = Str::slug($display);
        $id = DB::table('operators')->where('slug', $slug)->value('id');
        if (! $id) {
            $id = DB::table('operators')->insertGetId([
                'public_id' => (string) Str::ulid(), 'type' => $type, 'legal_name' => $legal, 'display_name' => $display, 'slug' => $slug,
                'status' => 'active', 'home_city_id' => $cityId, 'commission_bp' => $commissionBp, 'approved_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (OperatorCapability::defaultsFor($type) as $cap) {
                DB::table('operator_capabilities')->updateOrInsert(['operator_id' => $id, 'capability' => $cap], ['enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        if (in_array($type, ['company', 'franchise', 'independent_driver', 'market_shopper'], true)) {
            if (! DB::table('provider_profiles')->where('operator_id', $id)->exists()) {
                DB::table('provider_profiles')->insert(['public_id' => (string) Str::ulid(), 'operator_id' => $id, 'public_slug' => $slug, 'headline' => "{$display} (demo)",
                    'listed' => true, 'availability_status' => 'accepting', 'service_types' => json_encode([]), 'vehicle_types' => json_encode([]), 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('provider_applications')->updateOrInsert(['operator_id' => $id],
                ['public_id' => DB::table('provider_applications')->where('operator_id', $id)->value('public_id') ?? (string) Str::ulid(),
                    'status' => 'approved', 'submitted_at' => now(), 'reviewed_at' => now(), 'review_note' => 'Demo account', 'created_at' => now(), 'updated_at' => now()]);
        }

        return (int) $id;
    }

    /** An active, approved driver with a vehicle (or none, e.g. a shopper on foot or bicycle with no plate). */
    private function driver(int $operatorId, int $userId, string $vehicleCode, ?string $plate): void
    {
        $profile = DB::table('driver_profiles')->where('operator_id', $operatorId)->where('user_id', $userId)->value('id');
        if (! $profile) {
            $profile = DB::table('driver_profiles')->insertGetId(['public_id' => (string) Str::ulid(), 'user_id' => $userId, 'operator_id' => $operatorId,
                'status' => 'active', 'availability' => 'offline', 'kyc_status' => 'approved', 'onboarded_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        } else {
            DB::table('driver_profiles')->where('id', $profile)->update(['status' => 'active', 'kyc_status' => 'approved', 'updated_at' => now()]);
        }
        $typeId = DB::table('vehicle_types')->where('code', $vehicleCode)->value('id');
        if ($typeId && $plate) {
            $vehicle = DB::table('vehicles')->where('operator_id', $operatorId)->where('plate', $plate)->value('id') ?? DB::table('vehicles')->insertGetId([
                'public_id' => (string) Str::ulid(), 'operator_id' => $operatorId, 'vehicle_type_id' => $typeId, 'plate' => $plate, 'make' => 'Demo', 'model' => ucfirst($vehicleCode),
                'status' => 'active', 'insurance_expires_on' => now()->addYear()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('driver_profiles')->where('id', $profile)->update(['current_vehicle_id' => $vehicle]);
        }
    }

    /** The region's main city, created if there is none yet. */
    private function city(): int
    {
        $id = DB::table('cities')->orderBy('id')->value('id');
        if ($id) {
            return (int) $id;
        }
        $ca = config('region.country') === 'CA';
        $lat = (float) config('region.map.lat', $ca ? 43.6532 : 6.5244);
        $lng = (float) config('region.map.lng', $ca ? -79.3832 : 3.3792);
        DB::insert("INSERT INTO cities (country_code, name, slug, timezone, currency, centre, launch_status, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, 'live', now(), now())",
            [$ca ? 'CA' : 'NG', $ca ? 'Toronto' : 'Lagos', $ca ? 'toronto' : 'lagos', $ca ? 'America/Toronto' : 'Africa/Lagos', $ca ? 'CAD' : 'NGN', $lng, $lat]);

        return (int) DB::table('cities')->orderBy('id')->value('id');
    }

    private function cityPoint(int $cityId): array
    {
        $c = DB::selectOne('SELECT ST_Y(centre::geometry) AS lat, ST_X(centre::geometry) AS lng FROM cities WHERE id = ?', [$cityId]);

        return [(float) $c->lat, (float) $c->lng];
    }

    private function note(string $group, string $role, User $u, string $where): void
    {
        $this->made[] = [$group, $role, $u->email, $u->phone_number ?? '', $where];
        $this->people[$u->id] = true;
    }

    private function print(int $companyId): void
    {
        $this->command?->table(['Group', 'Role', 'Email', 'Phone', 'Sign in at'], $this->made);
        $this->command?->info("Password for every demo account: {$this->password}");
        $this->command?->info("Swift Couriers is operator {$companyId}. In company mode set PLATFORM_HOUSE_OPERATOR_ID, INSTANT_OPERATOR_ID and DRIVE_OPERATOR_ID to {$companyId}.");
    }
}
