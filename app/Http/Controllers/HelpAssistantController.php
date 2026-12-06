<?php

namespace App\Http\Controllers;

use App\Models\BrandSetting;
use App\Modules\Support\HelpAssistant;
use Illuminate\Http\Request;
use RuntimeException;

/** /help/assistant: the chat page, its ask endpoint, and "talk to a person". The same endpoints serve the apps. */
class HelpAssistantController extends Controller
{
    public function __construct(private HelpAssistant $assistant) {}

    public function show()
    {
        return view('public.assistant', ['brand' => BrandSetting::forApp('customer')]);
    }

    public function ask(Request $request)
    {
        $d = $request->validate(['question' => 'required|string|max:500', 'history' => 'nullable|array|max:20',
            'history.*.role' => 'required|in:user,assistant', 'history.*.text' => 'required|string|max:2000']);

        return response()->json($this->assistant->answer($d['question'], $request->user()?->id ?? auth('sanctum')->id(), $d['history'] ?? [])
            + ['signed_in' => (bool) ($request->user() ?? auth('sanctum')->user())]);
    }

    public function person(Request $request)
    {
        $d = $request->validate(['history' => 'required|array|min:1|max:20', 'history.*.role' => 'required|in:user,assistant', 'history.*.text' => 'required|string|max:2000']);
        $user = $request->user() ?? auth('sanctum')->user();
        if (! $user) {
            return response()->json(['message' => 'Sign in so we can reply to you, or contact us directly.'], 401);
        }
        try {
            $ticket = $this->assistant->handOff((int) $user->id, $d['history']);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['ticket' => $ticket, 'url' => route('account.help.show', $ticket)]);
    }
}
