<?php

namespace App\Modules\Messaging;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Twilio voice (Canada, US and most other countries): rings the caller from the shared number; when they answer,
 * Twilio asks our callback (/api/v1/voice/{secret}) what to do and we connect them. The same callback hears when
 * the call ends (status callback) and handles people ringing the shared number back.
 */
class TwilioCallGateway implements CallGateway
{
    public function call(string $phone): array
    {
        $sid = (string) config('services.twilio.sid');
        $token = (string) config('services.twilio.auth_token');
        $from = (string) config('services.calls.number');
        $secret = (string) config('services.calls.callback_secret');
        if ($sid === '' || $token === '' || $from === '' || $secret === '') {
            return ['ok' => false, 'ref' => null, 'error' => 'twilio_voice_not_configured', 'provider' => 'twilio'];
        }
        $hook = url('/api/v1/voice/'.$secret);
        try {
            $res = Http::timeout(15)->withBasicAuth($sid, $token)->asForm()
                ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Calls.json", [
                    'To' => '+'.$phone, 'From' => $from, 'Url' => $hook, 'Method' => 'POST',
                    'StatusCallback' => $hook, 'StatusCallbackMethod' => 'POST', 'StatusCallbackEvent' => 'completed',
                ]);
        } catch (Throwable $e) {
            return ['ok' => false, 'ref' => null, 'error' => 'network: '.$e->getMessage(), 'provider' => 'twilio'];
        }
        if ($res->successful() && $res->json('sid')) {
            return ['ok' => true, 'ref' => (string) $res->json('sid'), 'error' => null, 'provider' => 'twilio'];
        }

        return ['ok' => false, 'ref' => null, 'error' => substr('twilio '.$res->status().': '.($res->json('message') ?? $res->body()), 0, 250), 'provider' => 'twilio'];
    }

    /** Pure: Twilio's callback fields in the shape CallService::answer reads (Africa's Talking's). */
    public static function normalise(array $p): array
    {
        $status = strtolower((string) ($p['CallStatus'] ?? ''));
        $ended = in_array($status, ['completed', 'busy', 'failed', 'no-answer', 'canceled'], true);

        return [
            'sessionId' => (string) ($p['CallSid'] ?? ''),
            'isActive' => $ended ? '0' : '1',
            'direction' => strtolower((string) ($p['Direction'] ?? '')) === 'inbound' ? 'inbound' : 'outbound',
            'callerNumber' => (string) ($p['From'] ?? ''),
            'durationInSeconds' => (int) ($p['CallDuration'] ?? 0),
            'status' => $status === 'no-answer' ? 'no_answer' : $status,
        ];
    }

    /** TwiML that connects the answered call to $to, showing the shared number. */
    public static function dial(string $to, ?string $callerId): string
    {
        return '<Dial'.($callerId ? ' callerId="'.e($callerId).'"' : '').'><Number>+'.e($to).'</Number></Dial>';
    }
}
