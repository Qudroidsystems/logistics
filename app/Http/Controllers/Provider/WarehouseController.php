<?php

namespace App\Http\Controllers\Provider;

use App\Modules\Warehouse\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Warehouse: the company's warehouses, stock by SKU (its own and merchants'), receiving, counts, transfers and the movement log. */
class WarehouseController extends WorkspaceController
{
    private const ROLES = ['owner', 'admin', 'dispatcher'];

    private function op(Request $request): object
    {
        [$op, $role] = $this->ctx($request);
        abort_unless(in_array($role, self::ROLES, true), 403, 'Your role does not include the warehouse.');

        return $op;
    }

    public function index(Request $request, InventoryService $inv)
    {
        $op = $this->op($request);
        $warehouses = $inv->warehouses($op->id);
        $w = (int) $request->query('warehouse') ?: null;
        $search = trim((string) $request->query('q')) ?: null;

        return $this->view('provider.warehouse', $request, [
            'warehouses' => $warehouses, 'current' => $w, 'search' => $search,
            'stock' => $inv->stock($op->id, $w, null, $search), 'low' => $inv->lowStock($op->id),
            'moves' => $inv->movements($op->id, $w, null, 40), 'kinds' => InventoryService::KIND_LABELS,
            'pagetitle' => 'Warehouse',
        ]);
    }

    public function saveWarehouse(Request $request, InventoryService $inv, ?int $warehouse = null)
    {
        $op = $this->op($request);
        $d = $request->validate(['name' => 'required|string|max:120', 'code' => 'required|alpha_dash|max:16', 'line1' => 'required|string|max:255',
            'lat' => 'required|numeric|between:-90,90', 'lng' => 'required|numeric|between:-180,180', 'contact_name' => 'nullable|string|max:120',
            'contact_phone' => 'nullable|string|max:24', 'hours' => 'nullable|string|max:120', 'active' => 'nullable|boolean']);
        try {
            $inv->saveWarehouse($op->id, $d + ['active' => $request->boolean('active', true)], $warehouse);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Warehouse saved.');
    }

    /** Goods arrive: by SKU (a new SKU creates the item), for the company or for a merchant (by merchant code). */
    public function receive(Request $request, InventoryService $inv)
    {
        $op = $this->op($request);
        $d = $request->validate(['warehouse_id' => 'required|integer', 'sku' => 'required|string|max:64', 'name' => 'nullable|string|max:160',
            'merchant_code' => 'nullable|string|max:24', 'qty' => 'required|integer|min:1|max:1000000', 'bin' => 'nullable|string|max:32',
            'reference' => 'nullable|string|max:80', 'reorder_level' => 'nullable|integer|min:0|max:1000000', 'weight_kg' => 'nullable|numeric|min:0|max:5000',
            'returned' => 'nullable|boolean']);
        $warehouse = $this->warehouse($op->id, (int) $d['warehouse_id']);
        $merchantId = null;
        if (! empty($d['merchant_code'])) {
            $merchantId = DB::table('merchants')->where('merchant_code', strtoupper(trim($d['merchant_code'])))->value('id');
            if (! $merchantId) {
                return back()->withInput()->with('error', "No merchant with code {$d['merchant_code']}.");
            }
        }
        $item = $inv->item($op->id, $merchantId, $d['sku'], ['name' => $d['name'] ?: $d['sku'], 'reorder_level' => $d['reorder_level'] ?? 0,
            'weight_g' => isset($d['weight_kg']) ? (int) round($d['weight_kg'] * 1000) : null]);
        try {
            $inv->move($item->id, $warehouse->id, $request->boolean('returned') ? 'return' : 'receive', (int) $d['qty'],
                ['bin' => $d['bin'] ?? null, 'reference' => $d['reference'] ?? null, 'user_id' => $request->user()->id]);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', "{$d['qty']} × {$item->sku} added to {$warehouse->name}.");
    }

    /** A stock count: set what is really on the shelf; the difference is logged. */
    public function count(Request $request, InventoryService $inv)
    {
        $op = $this->op($request);
        $d = $request->validate(['item_id' => 'required|integer', 'warehouse_id' => 'required|integer', 'counted' => 'required|integer|min:0|max:1000000',
            'note' => 'nullable|string|max:255', 'bin' => 'nullable|string|max:32', 'reorder_level' => 'nullable|integer|min:0|max:1000000']);
        $warehouse = $this->warehouse($op->id, (int) $d['warehouse_id']);
        $item = DB::table('inventory_items')->where('operator_id', $op->id)->where('id', $d['item_id'])->first() ?? abort(404);
        try {
            $inv->move($item->id, $warehouse->id, 'adjust', (int) $d['counted'], ['note' => $d['note'] ?? 'Stock count', 'bin' => $d['bin'] ?? null, 'user_id' => $request->user()->id]);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        if (isset($d['reorder_level'])) {
            $inv->updateItem($op->id, $item->id, ['reorder_level' => (int) $d['reorder_level']]);
        }

        return back()->with('success', "{$item->sku} at {$warehouse->name} is now {$d['counted']}.");
    }

    public function transfer(Request $request, InventoryService $inv)
    {
        $op = $this->op($request);
        $d = $request->validate(['item_id' => 'required|integer', 'from' => 'required|integer', 'to' => 'required|integer', 'qty' => 'required|integer|min:1|max:1000000', 'note' => 'nullable|string|max:255']);
        $from = $this->warehouse($op->id, (int) $d['from']);
        $to = $this->warehouse($op->id, (int) $d['to']);
        $item = DB::table('inventory_items')->where('operator_id', $op->id)->where('id', $d['item_id'])->first() ?? abort(404);
        try {
            $inv->transfer($item->id, $from->id, $to->id, (int) $d['qty'], $request->user()->id, $d['note'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Moved {$d['qty']} × {$item->sku} from {$from->name} to {$to->name}.");
    }

    /** CSV of the stock on screen, for a spreadsheet or a count sheet. */
    public function export(Request $request, InventoryService $inv)
    {
        $op = $this->op($request);
        $rows = $inv->stock($op->id, (int) $request->query('warehouse') ?: null);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['SKU', 'Name', 'Owner', 'Warehouse', 'Bin', 'On hand', 'Reserved', 'Available', 'Reorder at']);
            foreach ($rows as $r) {
                fputcsv($out, [$r->sku, $r->name, $r->merchant ?? 'Own stock', $r->warehouse_code, $r->bin, (int) $r->on_hand, (int) $r->reserved, (int) $r->on_hand - (int) $r->reserved, $r->reorder_level]);
            }
            fclose($out);
        }, 'stock-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function warehouse(int $operatorId, int $id): object
    {
        return DB::table('warehouses')->where('operator_id', $operatorId)->where('id', $id)->first() ?? abort(404, 'No such warehouse.');
    }
}
