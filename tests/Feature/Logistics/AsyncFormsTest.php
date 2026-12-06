<?php

namespace Tests\Feature\Logistics;

use App\Http\Middleware\AsyncForms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** Forms sent in the background get their redirect as JSON; normal forms are unchanged. */
class AsyncFormsTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    public function test_a_background_form_gets_its_redirect_as_json_and_the_message_waits_for_the_page(): void
    {
        $this->seedFoundation();
        [, $owner] = $this->makeProvider();

        $res = $this->actingAs($owner)->from('/provider/team')
            ->post('/provider/team/invite', ['email' => 'new.rider@example.test', 'role' => 'driver'], [AsyncForms::HEADER => '1']);
        $res->assertOk()->assertJson(['redirect' => url('/provider/team')]);
        $this->assertTrue(DB::table('operator_invitations')->where('email', 'new.rider@example.test')->exists());

        // The page fetched next shows the message, as after a normal redirect.
        $this->actingAs($owner)->get('/provider/team')->assertOk()->assertSee('new.rider@example.test');
    }

    public function test_validation_errors_come_back_the_same_way(): void
    {
        $this->seedFoundation();
        [, $owner] = $this->makeProvider();

        $this->actingAs($owner)->from('/provider/team')
            ->post('/provider/team/invite', ['email' => 'not-an-email'], [AsyncForms::HEADER => '1'])
            ->assertOk()->assertJson(['redirect' => url('/provider/team')]);
        $this->actingAs($owner)->get('/provider/team')->assertSee('valid email');
    }

    public function test_normal_forms_still_redirect(): void
    {
        $this->seedFoundation();
        [, $owner] = $this->makeProvider();

        $this->actingAs($owner)->from('/provider/team')->post('/provider/team/invite', ['email' => 'x@example.test', 'role' => 'driver'])
            ->assertRedirect('/provider/team');
    }
}
