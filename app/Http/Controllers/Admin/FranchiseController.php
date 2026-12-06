<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Franchise\FranchiseReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Ops > Franchises: compare franchise partners and set their territory, royalty and payout schedule. */
class FranchiseController extends Controller
{
    public function index(Request $request, FranchiseReport $report)
    {
        abort_unless($request->user()->hasAnyPermission(['View reports', 'View operations report', 'View financial report']), 403);
        $days = in_array((int) $request->query('days'), [7, 30, 90], true) ? (int) $request->query('days') : 30;
        $rows = $report->rows($days);

        return view('ops.franchises', ['rows' => $rows, 'totals' => FranchiseReport::totals($rows), 'days' => $days,
            'cities' => DB::table('cities')->orderBy('name')->pluck('name', 'id'), 'candidates' => $report->candidates(),
            'canEdit' => $request->user()->can('Manage commission'), 'target' => FranchiseReport::SUCCESS_TARGET,
            'pagetitle' => 'Franchises']);
    }

    public function update(Request $request, int $operator, FranchiseReport $report)
    {
        abort_unless($request->user()->can('Manage commission'), 403);
        $data = $request->validate([
            'city_id' => ['nullable', 'integer', 'exists:cities,id'],
            'royalty' => ['required', 'numeric', 'min:0', 'max:50'],
            'payout_schedule' => ['required', 'in:daily,weekly,monthly'],
        ]);
        $report->update($operator, ['city_id' => $data['city_id'] ?? null, 'commission_bp' => (int) round($data['royalty'] * 100),
            'payout_schedule' => $data['payout_schedule']]);

        return back()->with('success', 'Franchise updated.');
    }

    public function toggle(Request $request, FranchiseReport $report)
    {
        abort_unless($request->user()->can('Manage commission'), 403);
        $data = $request->validate(['operator_id' => ['required', 'integer', 'exists:operators,id'], 'on' => ['required', 'boolean']]);
        $report->setFranchise((int) $data['operator_id'], (bool) $data['on']);

        return back()->with('success', $data['on'] ? 'Now listed as a franchise.' : 'No longer a franchise.');
    }
}
