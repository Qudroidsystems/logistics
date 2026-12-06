<?php

namespace Tests\Feature\Logistics;

use App\Modules\Partner\RouteEstimator;
use App\Models\User;
use App\Modules\Dispatch\DispatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** The homepage price form: price without signing in, sign up, book, pay; and "track your order" by code. */
class InstantBookingTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private int $op;
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useRegion('CA');
        $this->seedFoundation();
        $this->mock(DispatchService::class, fn ($m) => $m->shouldReceive('start')->andReturn(1));
        $this->mock(RouteEstimator::class, fn ($m) => $m->shouldReceive('estimate')->andReturn(['distance_m' => 8_000, 'duration_s' => 900]));
        DB::insert("INSERT INTO cities (name, slug, centre, launch_status, created_at, updated_at) VALUES ('Waterloo', 'waterloo', ST_SetSRID(ST_MakePoint(-80.52, 43.46), 4326)::geography, 'live', now(), now())");
        $city = (int) DB::table('cities')->value('id');
        [$this->op] = $this->makeProvider('company', 'CityHop');
        $sameDay = (int) DB::table('service_types')->where('code', 'same_day')->value('id');
        $plan = DB::table('pricing_plans')->insertGetId(['public_id' => (string) Str::ulid(), 'operator_id' => $this->op, 'city_id' => $city, 'service_type_id' => $sameDay,
            'name' => 'Same day', 'min_fee' => 1_500, 'rounding_kobo' => 25, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('pricing_rules')->insert([
            ['plan_id' => $plan, 'kind' => 'base', 'amount' => 1_000, 'condition' => null, 'priority' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['plan_id' => $plan, 'kind' => 'item_size', 'amount' => 800, 'condition' => json_encode(['sizes' => ['large']]), 'priority' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);
        config(['booking.operator_id' => $this->op, 'booking.vehicles' => []]);
        $this->customer = $this->makeUser('Ada');
    }

    private function body(array $o = []): array
    {
        return $o + ['pickup' => ['lat' => 43.45, 'lng' => -80.49, 'line1' => '1 King St W, Kitchener'], 'dropoff' => ['lat' => 43.47, 'lng' => -80.54, 'line1' => '200 University Ave W, Waterloo'],
            'service' => 'same_day', 'size' => 'small', 'fragile' => false];
    }

    public function test_anyone_can_get_a_price_and_bigger_items_cost_more(): void
    {
        $this->get('/')->assertOk()->assertSee('Get my price');
        $this->getJson('/api/v1/public/quote-options')->assertOk()->assertJsonPath('enabled', true)->assertJsonPath('services.0.code', 'same_day');

        $small = $this->postJson('/api/v1/public/quote', $this->body())->assertOk()->json();
        $large = $this->postJson('/api/v1/public/quote', $this->body(['size' => 'large']))->assertOk()->json();
        $this->assertSame(1_500, $small['subtotal']);
        $this->assertSame(1_800, $large['subtotal']);
        $this->assertSame(8.0, (float) $small['distance_km']);

        $this->postJson('/api/v1/public/quote', $this->body(['pickup' => ['lat' => 6.5, 'lng' => 3.4]]))->assertStatus(422);
        $this->postJson('/api/v1/public/quote', $this->body(['service' => 'scheduled', 'pickup_at' => now()->addMinutes(10)->toIso8601String()]))->assertStatus(422);
    }

    public function test_a_guest_signs_up_then_books_and_lands_on_the_pay_page(): void
    {
        $q = $this->postJson('/api/v1/public/quote', $this->body())->json('quote');
        $this->get("/book/$q")->assertOk()->assertSee('About you');

        $this->actingAs($this->customer)->get("/book/$q")->assertOk()->assertSee('Continue to payment');
        $details = ['pickup_name' => 'Ada', 'pickup_phone' => '(226) 555-0123', 'dropoff_name' => 'Bo', 'dropoff_phone' => '519 555 0199', 'description' => 'A box of books'];
        $res = $this->actingAs($this->customer)->post("/book/$q", $details);
        $agreement = DB::table('agreements')->where('customer_id', $this->customer->id)->first();
        $res->assertRedirect(route('account.pay', $agreement->public_id));
        $this->assertSame('locked', $agreement->status);
        $terms = json_decode($agreement->terms, true);
        $this->assertSame('instant', $terms['channel']);
        $this->assertSame('A box of books', $terms['packages'][0]['description']);

        // Pressing the button twice books once.
        $this->actingAs($this->customer)->post("/book/$q", $details)->assertRedirect(route('account.pay', $agreement->public_id));
        $this->assertSame(1, DB::table('agreements')->where('customer_id', $this->customer->id)->count());

        // Someone else cannot book this customer's price.
        $this->actingAs($this->makeUser('Eve'))->post("/book/$q", $details)->assertSessionHas('error');
    }

    public function test_a_guest_books_without_signing_up_first(): void
    {
        \Illuminate\Support\Facades\Bus::fake([\App\Jobs\SendPlainEmail::class]);
        $q = $this->postJson('/api/v1/public/quote', $this->body())->json('quote');
        $details = ['dropoff_name' => 'Bo', 'dropoff_phone' => '519 555 0199', 'description' => 'A box of books'];

        // An email that already has an account must sign in.
        $this->post("/book/$q", $details + ['guest_name' => 'Ada', 'guest_email' => $this->customer->email, 'guest_phone' => '2265550123', 'terms' => '1'])
            ->assertSessionHas('error')->assertSessionHas('sign_in');
        $this->assertGuest();

        $res = $this->post("/book/$q", $details + ['guest_name' => 'Gina Guest', 'guest_email' => 'gina@example.test', 'guest_phone' => '(226) 555-0177', 'terms' => '1']);
        $gina = User::where('email', 'gina@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($gina);
        $agreement = DB::table('agreements')->where('customer_id', $gina->id)->first();
        $res->assertRedirect(route('account.pay', $agreement->public_id));
        $this->assertSame('Gina Guest', json_decode($agreement->terms, true)['pickup']['contact_name']);
        $this->assertTrue(DB::table('customer_profiles')->where('user_id', $gina->id)->exists());
        \Illuminate\Support\Facades\Bus::assertDispatched(\App\Jobs\SendPlainEmail::class, fn ($j) => $j->to === 'gina@example.test' && str_contains($j->body, '/password/reset/'));
    }

    public function test_the_app_books_through_the_api(): void
    {
        $q = $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/public/quote', $this->body())->json('quote');
        $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/customer/instant-bookings', ['quote' => $q, 'pickup_name' => 'Ada', 'pickup_phone' => '2265550123',
            'dropoff_name' => 'Bo', 'dropoff_phone' => '5195550199', 'description' => 'Keys'])->assertCreated()->assertJsonStructure(['agreement']);
    }

    public function test_extra_drop_offs_on_the_way(): void
    {
        $plan = (int) DB::table('pricing_plans')->value('id');
        DB::table('pricing_rules')->insert(['plan_id' => $plan, 'kind' => 'per_stop', 'amount' => 400, 'condition' => null, 'priority' => 2, 'created_at' => now(), 'updated_at' => now()]);
        $one = $this->postJson('/api/v1/public/quote', $this->body())->assertOk()->json();
        $three = $this->postJson('/api/v1/public/quote', $this->body(['stops' => [['lat' => 43.455, 'lng' => -80.5, 'line1' => '5 Stop A'], ['lat' => 43.46, 'lng' => -80.51, 'line1' => '9 Stop B']]]))
            ->assertOk()->json();
        // Two extra stops at 400 each (compared by line: the one-stop quote is topped up to the minimum charge).
        $this->assertSame(800, (int) collect($three['lines'])->firstWhere('label', 'Extra stops')['amount']);
        $this->assertSame(0, (int) (collect($one['lines'])->firstWhere('label', 'Extra stops')['amount'] ?? 0));
        $this->assertEquals(24, $three['distance_km']);                   // three legs of the mocked 8 km
        $this->assertCount(2, $three['extra']);

        // Every receiver needs a name and phone; then the order has four stops in the order given.
        $base = ['quote' => $three['quote'], 'pickup_name' => 'Ada', 'pickup_phone' => '2265550123', 'dropoff_name' => 'Cy', 'dropoff_phone' => '5195550111', 'description' => 'Flyers'];
        $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/customer/instant-bookings', $base)->assertStatus(422);
        $ag = $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/customer/instant-bookings', $base + ['extra' => [
            ['name' => 'Al', 'phone' => '5195550101'], ['name' => 'Bea', 'phone' => '5195550102'],
        ]])->assertCreated()->json('agreement');
        $this->fundCustomer($this->customer->id, 100_000);
        $made = app(\App\Modules\Payments\PaymentService::class)->payWithWallet((int) DB::table('agreements')->where('public_id', $ag)->value('id'), $this->customer->id);
        $this->assertSame(['pickup', 'dropoff', 'dropoff', 'dropoff'], DB::table('shipment_stops')->where('shipment_id', $made['shipment_id'])->orderBy('seq')->pluck('type')->all());
        $this->assertSame(['Al', 'Bea', 'Cy'], DB::table('shipment_stops')->where('shipment_id', $made['shipment_id'])->where('type', 'dropoff')->orderBy('seq')->pluck('contact_name')->all());
    }

        public function test_furniture_and_marketplace_pickups(): void
    {
        $plan = (int) DB::table('pricing_plans')->value('id');
        DB::table('pricing_rules')->insert([
            ['plan_id' => $plan, 'kind' => 'item_kind', 'amount' => 2_000, 'condition' => json_encode(['kinds' => ['furniture']]), 'priority' => 3, 'created_at' => now(), 'updated_at' => now()],
            ['plan_id' => $plan, 'kind' => 'helper', 'amount' => 1_500, 'condition' => null, 'priority' => 3, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->getJson('/api/v1/public/quote-options')->assertOk()->assertJsonPath('item_kinds.1.code', 'furniture');
        $base = $this->postJson('/api/v1/public/quote', $this->body())->json('subtotal');
        $sofa = $this->postJson('/api/v1/public/quote', $this->body(['item_kind' => 'furniture', 'helpers' => true, 'size' => 'large']))->assertOk()->json();
        $lines = collect($sofa['lines'])->pluck('amount', 'label');   // large size, furniture and a second person
        $this->assertSame([800, 2_000, 1_500], [(int) $lines['Item size'], (int) $lines['Furniture / marketplace pickup'], (int) $lines['Second person']]);
        $this->assertGreaterThan($base, $sofa['subtotal']);
        $this->assertTrue($sofa['helpers']);
        $this->postJson('/api/v1/public/quote', $this->body(['item_kind' => 'piano']))->assertStatus(422);
        $this->postJson('/api/v1/public/quote', $this->body(['item_kind' => 'marketplace']))->assertOk()->assertJsonPath('item_kind', 'marketplace');
    }

        public function test_demand_forecast_builds_and_shows(): void
    {
        // Last week's orders at 10:00 shape next week's 10:00.
        $q = $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/public/quote', $this->body())->json('quote');
        $ag = $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/customer/instant-bookings', ['quote' => $q, 'pickup_name' => 'Ada', 'pickup_phone' => '2265550123',
            'dropoff_name' => 'Bo', 'dropoff_phone' => '5195550199', 'description' => 'Keys'])->json('agreement');
        $this->fundCustomer($this->customer->id, 100_000);
        $made = app(\App\Modules\Payments\PaymentService::class)->payWithWallet((int) DB::table('agreements')->where('public_id', $ag)->value('id'), $this->customer->id);
        $now = \Carbon\CarbonImmutable::now(config('app.timezone'))->startOfHour();
        DB::table('shipments')->where('id', $made['shipment_id'])->update(['created_at' => $now->subWeek()->addHours(3)->addMinutes(5)]);
        $this->assertSame(168, app(\App\Modules\Insights\DemandForecast::class)->run($now));
        // One order a week ago in that hour weighs 4/10: below one, so nothing is expected yet; the grid is still built.
        $this->assertSame(0, (int) DB::table('demand_forecasts')->where('hour', $now->addHours(3)->utc())->value('predicted_orders'));
        $this->assertSame(168, DB::table('demand_forecasts')->count());
        $staff = $this->makeUser('Ops');
        \Spatie\Permission\Models\Permission::findOrCreate('View reports', 'web');
        $staff->givePermissionTo('View reports');
        $this->actingAs($staff)->get('/ops/forecast')->assertOk()->assertSee('Busiest hours');
        $this->actingAs($this->customer)->get('/ops/forecast')->assertForbidden();
    }

        public function test_track_by_code(): void
    {
        $this->get('/track')->assertOk()->assertSee('Track a delivery');
        $this->get('/track?code=NOPE123')->assertOk()->assertSee('couldn');
    }
}
