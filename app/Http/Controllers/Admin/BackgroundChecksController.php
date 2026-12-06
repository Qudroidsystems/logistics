<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Verification\BackgroundChecks\BackgroundCheckService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Ops > Background checks: open checks for driver applicants, record outcomes, see what needs renewing. */
class BackgroundChecksController extends Controller
{
    private function check(Request $request): void
    {
        abort_unless($request->user()->can('Approve driver'), 403);
    }

    public function index(Request $request)
    {
        $this->check($request);
        $filter = in_array($request->query('show'), ['open', 'renew', 'all'], true) ? $request->query('show') : 'open';
        $rows = DB::table('background_checks')
            ->when($filter === 'open', fn ($q) => $q->whereNotIn('status', BackgroundCheckService::FINAL))
            ->when($filter === 'renew', fn ($q) => $q->where('status', 'clear')->where('valid_until', '<=', now()->addDays(30)->toDateString()))
            ->orderByDesc('id')->limit(300)->get();

        return view('ops.background-checks', ['rows' => $rows, 'filter' => $filter, 'statuses' => BackgroundCheckService::STATUSES,
            'provider' => config('background_checks.provider'), 'required' => (bool) config('background_checks.required'), 'pagetitle' => 'Background checks']);
    }

    public function open(Request $request, int $application, BackgroundCheckService $checks)
    {
        $this->check($request);
        try {
            $checks->forApplication($application, $request->user()->id);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', config('background_checks.provider') === 'manual'
            ? 'Check opened. Record the result here once you have it (for example from a police report).'
            : 'Check requested. The result will appear here when the service sends it.');
    }

    public function record(Request $request, int $check, BackgroundCheckService $checks)
    {
        $this->check($request);
        $d = $request->validate(['status' => 'required|in:clear,consider,failed,cancelled', 'summary' => 'nullable|string|max:500',
            'report' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:8192']);
        try {
            $checks->record($check, $d['status'], $d['summary'] ?? null, $request->file('report'), $request->user()->id);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Result saved.');
    }

    public function report(Request $request, int $check)
    {
        $this->check($request);
        $path = DB::table('background_checks')->where('id', $check)->value('report_path');
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    /** Result callbacks from a connected service, signed with BACKGROUND_CHECK_WEBHOOK_SECRET. */
    public function callback(Request $request, string $provider, BackgroundCheckService $checks)
    {
        $secret = (string) config('background_checks.webhook_secret');
        $sent = (string) $request->header('X-Signature', $request->header('Certn-Signature', ''));
        if ($secret === '' || ! hash_equals(hash_hmac('sha256', $request->getContent(), $secret), $sent)) {
            return response()->json(['message' => 'Bad signature.'], 401);
        }
        if (! config("background_checks.gateways.{$provider}")) {
            return response()->json(['message' => 'Unknown provider.'], 404);
        }

        return response()->json(['handled' => $checks->callback($provider, (array) $request->json()->all())]);
    }
}
