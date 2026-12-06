<?php

namespace App\Http\Controllers\Provider;

use App\Modules\Verification\BackgroundChecks\BackgroundCheckService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Provider portal > Background checks: a company checks its own drivers and records the results. */
class BackgroundChecksController extends WorkspaceController
{
    private function op(Request $request): object
    {
        [$op, $role] = $this->ctx($request, 'team');
        abort_unless(in_array($role, ['owner', 'admin'], true), 403, 'Only the owner or an admin can manage background checks.');

        return $op;
    }

    public function index(Request $request)
    {
        $op = $this->op($request);
        $drivers = DB::table('driver_profiles as d')->join('users as u', 'u.id', '=', 'd.user_id')->where('d.operator_id', $op->id)->whereNull('d.deleted_at')
            ->orderBy('u.name')->get(['d.id', 'u.id as user_id', 'u.name', 'u.email', 'd.status']);
        $checks = DB::table('background_checks')->where(fn ($q) => $q->whereIn('driver_profile_id', $drivers->pluck('id'))->orWhereIn('user_id', $drivers->pluck('user_id')))
            ->orderBy('id')->get();
        $latest = [];
        foreach ($drivers as $d) {
            $latest[$d->id] = $checks->filter(fn ($c) => (int) $c->driver_profile_id === (int) $d->id || (int) $c->user_id === (int) $d->user_id)->last();
        }

        return $this->view('provider.background-checks', $request, ['drivers' => $drivers, 'latest' => $latest, 'statuses' => BackgroundCheckService::STATUSES,
            'mine' => $op->id, 'required' => (bool) config('background_checks.required_for_dispatch'), 'pagetitle' => 'Background checks'], 'team');
    }

    public function open(Request $request, int $driver, BackgroundCheckService $checks)
    {
        $op = $this->op($request);
        $request->validate(['consent' => 'accepted']);
        try {
            $checks->forDriver($driver, $request->user()->id, true, (int) $op->id);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Check opened. Record the result here when you have it.');
    }

    /** The company records the outcome of a check it opened. */
    public function record(Request $request, int $check, BackgroundCheckService $checks)
    {
        $op = $this->op($request);
        abort_unless(DB::table('background_checks')->where('id', $check)->where('owner_operator_id', $op->id)->exists(), 404);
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
        $op = $this->op($request);
        $path = DB::table('background_checks')->where('id', $check)->where('owner_operator_id', $op->id)->value('report_path');
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }
}
