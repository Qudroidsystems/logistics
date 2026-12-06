<?php

namespace App\Http\Controllers\Provider;

use App\Modules\CrossBorder\CrossBorderService;
use App\Modules\Warehouse\InventoryService;
use App\Support\Money;
use Illuminate\Http\Request;
use RuntimeException;

/** Cross-border: the countries you ship to (lanes) and the hub board where staff move parcels through customs. */
class CrossBorderController extends WorkspaceController
{
    private const ROLES = ['owner', 'admin', 'dispatcher'];

    private function op(Request $request): object
    {
        [$op, $role] = $this->ctx($request);
        abort_unless(in_array($role, self::ROLES, true), 403, 'Your role does not include cross-border.');

        return $op;
    }

    public function index(Request $request, CrossBorderService $xb, InventoryService $inv)
    {
        $op = $this->op($request);
        $stage = array_key_exists((string) $request->query('stage'), CrossBorderService::STAGES) ? (string) $request->query('stage') : null;

        return $this->view('provider.cross-border', $request, [
            'lanes' => $xb->lanes($op->id, false), 'rows' => $xb->board($op->id, $stage), 'stage' => $stage,
            'warehouses' => $inv->warehouses($op->id, true), 'stages' => CrossBorderService::STAGES, 'next' => CrossBorderService::NEXT,
            'modes' => CrossBorderService::MODES, 'reasons' => CrossBorderService::REASONS, 'pagetitle' => 'Cross-border',
        ]);
    }

    public function saveLane(Request $request, CrossBorderService $xb, ?int $lane = null)
    {
        $op = $this->op($request);
        $d = $request->validate([
            'destination_country' => 'required|alpha|size:2', 'destination_name' => 'required|string|max:80', 'hub_warehouse_id' => 'required|integer',
            'mode' => 'required|in:'.implode(',', array_keys(CrossBorderService::MODES)), 'carrier_name' => 'nullable|string|max:80',
            'transit_days_min' => 'required|integer|min:0|max:120', 'transit_days_max' => 'required|integer|gte:transit_days_min|max:120',
            'base_fee' => 'required|string|max:14', 'per_kg_fee' => 'required|string|max:14', 'customs_fee' => 'nullable|string|max:14',
            'duties_paid_by' => 'required|in:receiver,sender', 'duty_rate' => 'nullable|numeric|min:0|max:100',
            'max_weight_kg' => 'required|numeric|min:0.1|max:5000', 'max_value' => 'nullable|string|max:14', 'not_allowed' => 'nullable|string|max:1000',
        ]);
        $money = fn ($v) => (int) (Money::toMinor((string) ($v ?? '0')) ?? 0);
        try {
            $xb->saveLane($op->id, [
                'destination_country' => $d['destination_country'], 'destination_name' => $d['destination_name'], 'hub_warehouse_id' => (int) $d['hub_warehouse_id'],
                'mode' => $d['mode'], 'carrier_name' => $d['carrier_name'] ?? null, 'transit_days_min' => (int) $d['transit_days_min'], 'transit_days_max' => (int) $d['transit_days_max'],
                'base_fee' => $money($d['base_fee']), 'per_kg_fee' => $money($d['per_kg_fee']), 'customs_fee' => $money($d['customs_fee'] ?? 0),
                'duties_paid_by' => $d['duties_paid_by'], 'duty_rate_bp' => (int) round(((float) ($d['duty_rate'] ?? 0)) * 100),
                'max_weight_g' => (int) round($d['max_weight_kg'] * 1000), 'max_value' => $money($d['max_value'] ?? 0), 'not_allowed' => $d['not_allowed'] ?? null,
                'active' => $request->boolean('active', true),
            ], $lane);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Destination saved. It shows on the price form straight away.');
    }

    public function advance(Request $request, int $shipment, CrossBorderService $xb)
    {
        $op = $this->op($request);
        $d = $request->validate(['stage' => 'required|string|max:20', 'note' => 'nullable|string|max:255', 'tracking' => 'nullable|string|max:60']);
        try {
            $xb->advance($op->id, $shipment, $d['stage'], $d['note'] ?? null, $d['tracking'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Updated. The customer has been told.');
    }

    /** The commercial invoice customs ask for, printable from the browser. */
    public function invoice(Request $request, int $shipment, CrossBorderService $xb)
    {
        $op = $this->op($request);
        $inv = $xb->invoice($shipment);
        abort_unless($inv && (int) $inv['x']->operator_id === (int) $op->id, 404);

        return view('cross-border.invoice', $inv + ['reasons' => CrossBorderService::REASONS]);
    }
}
