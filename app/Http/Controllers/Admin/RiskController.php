<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Insights\Learning\LearnedModels;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Ops > Risk events: fraud flags from the rules and from the nightly unusual-pattern scan, plus how the learned models are doing. */
class RiskController extends Controller
{
    public const TYPES = [
        'gps_spoof' => 'GPS looks faked', 'speeding' => 'Speeding', 'cancel_abuse' => 'Too many cancellations', 'payment_amount_mismatch' => 'Payment amount mismatch',
        'unusual_pattern' => 'Unusual pattern', 'duplicate_identity' => 'Same identity twice', 'chargeback' => 'Chargeback', 'promo_abuse' => 'Promo abuse',
        'payout_anomaly' => 'Odd payout', 'device_shared' => 'Shared device',
    ];

    public const METRICS = [
        'declines' => 'declines offers', 'dropped_jobs' => 'drops jobs after accepting', 'failed_deliveries' => 'failed deliveries',
        'cash_overdue' => 'cash handed in late', 'cancellations' => 'cancels orders', 'disputes' => 'opens disputes', 'refunds' => 'gets refunds',
    ];

    public function index(Request $request)
    {
        abort_unless($request->user()->can('Manage fraud flags'), 403);
        $status = in_array($request->query('status'), ['open', 'reviewed', 'dismissed', 'actioned', 'all'], true) ? $request->query('status') : 'open';
        $events = DB::table('risk_events')->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderByRaw("CASE severity WHEN 'high' THEN 0 WHEN 'medium' THEN 1 ELSE 2 END")->orderByDesc('id')->limit(200)->get();

        $drivers = DB::table('driver_profiles as d')->join('users as u', 'u.id', '=', 'd.user_id')
            ->whereIn('d.id', $events->where('subject_type', 'driver')->pluck('subject_id'))->pluck('u.name', 'd.id');
        $users = DB::table('users')->whereIn('id', $events->where('subject_type', 'user')->pluck('subject_id'))->pluck('name', 'id');
        $operators = DB::table('operators')->whereIn('id', $events->where('subject_type', 'operator')->pluck('subject_id'))->pluck('display_name', 'id');
        $name = fn ($e) => match ($e->subject_type) {
            'driver' => 'Driver: '.($drivers[$e->subject_id] ?? '#'.$e->subject_id),
            'user' => 'Customer: '.($users[$e->subject_id] ?? '#'.$e->subject_id),
            'operator' => 'Provider: '.($operators[$e->subject_id] ?? '#'.$e->subject_id),
            'payment_intent' => 'Payment #'.$e->subject_id,
            default => ucfirst($e->subject_type).' #'.$e->subject_id,
        };

        return view('ops.risk', ['events' => $events, 'status' => $status, 'name' => $name, 'types' => self::TYPES, 'metrics' => self::METRICS,
            'models' => LearnedModels::all(), 'pagetitle' => 'Risk events']);
    }

}
