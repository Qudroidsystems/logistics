<?php

namespace Tests\Unit;

use App\Modules\Messaging\TwilioCallGateway as T;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Masked calls through Twilio: placing the call, and reading its callbacks. */
class TwilioCallsTest extends TestCase
{
    public function test_place_call(): void
    {
        config(['services.twilio.sid' => 'AC1', 'services.twilio.auth_token' => 't', 'services.calls.number' => '+12265550100', 'services.calls.callback_secret' => 's3cret']);
        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'CA123'], 201)]);
        $r = (new T)->call('12265550123');
        $this->assertSame([true, 'CA123'], [$r['ok'], $r['ref']]);
        Http::assertSent(fn ($req) => $req['To'] === '+12265550123' && str_ends_with($req['Url'], '/api/v1/voice/s3cret'));
        config(['services.calls.callback_secret' => '']);
        $this->assertFalse((new T)->call('12265550123')['ok']);
    }

    public function test_callbacks(): void
    {
        $this->assertSame(['CA1', '1', 'outbound'], array_values(array_slice(T::normalise(['CallSid' => 'CA1', 'CallStatus' => 'in-progress', 'Direction' => 'outbound-api']), 0, 3)));
        $done = T::normalise(['CallSid' => 'CA1', 'CallStatus' => 'completed', 'CallDuration' => '42']);
        $this->assertSame(['0', 42, 'completed'], [$done['isActive'], $done['durationInSeconds'], $done['status']]);
        $this->assertSame('inbound', T::normalise(['CallSid' => 'CA2', 'CallStatus' => 'ringing', 'Direction' => 'inbound', 'From' => '+12265550123'])['direction']);
        $this->assertSame('<Dial callerId="+12265550100"><Number>+12265550199</Number></Dial>', T::dial('12265550199', '+12265550100'));
    }
}
