<?php

namespace App\Modules\PartnerCouriers;

use App\Http\Controllers\Api\Concerns\ResolvesOperator;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Partner API additions (bearer API key, api.client middleware). Money is in kobo.
 *
 *   POST /api/v1/partner/quotes/options                         every courier option with price and ETA
 *   POST /api/v1/partner/deliveries                             book the chosen option (re-priced, max_price), or the cheapest
 *   GET  /api/v1/partner/deliveries/{externalOrderId}           status
 *   GET  /api/v1/partner/deliveries/{externalOrderId}/tracking  rider on the map, delivery code, reply options
 *   POST /api/v1/partner/deliveries/{externalOrderId}/reply     recipient answers the rider
 *
 * Cash on delivery (Sanctum):
 *   GET  /api/v1/provider/cod                                   what the courier company owes
 *   GET  /api/v1/admin/cod                                      all collections (staff)
 *   POST /api/v1/admin/cod/{collection}/confirm-deposit         staff confirm a bank transfer
 */
class PartnerCouriersController extends Controller
{
    use ResolvesOperator;

    public function options(Request $request, CourierDeliveryService $svc)
    {
        $d = $this->validated($request) + $request->validate([
            'service_codes' => 'nullable|array|max:10', 'service_codes.*' => 'string|max:40',
            'own_price' => 'nullable|integer|min:0',
        ]);
        try {
            return response()->json($svc->options($request->attributes->get('api_client'), $d));
        } catch (RuntimeException $e) {
            return $this->error('unavailable', $e->getMessage());
        }
    }

    public function store(Request $request, CourierDeliveryService $svc)
    {
        $d = $this->validated($request) + $request->validate([
            'external_order_id' => 'required|string|max:80',
            'option_id' => 'nullable|string|max:40',
            'max_price' => 'nullable|integer|min:0',
            'fee_payer' => 'nullable|in:merchant,receiver',
            'provider' => 'nullable|in:own',
            'price' => 'nullable|integer|min:0',
        ]);
        try {
            return response()->json($svc->create($request->attributes->get('api_client'), $d), 201);
        } catch (PriceIncreased $e) {
            return response()->json(['error' => 'price_increased', 'message' => $e->getMessage(), 'price' => $e->price, 'max_price' => $e->maxPrice], 409);
        } catch (RuntimeException $e) {
            return $this->error('cannot_create', $e->getMessage());
        }
    }

    public function show(Request $request, string $externalOrderId, CourierDeliveryService $svc)
    {
        return response()->json($svc->status($request->attributes->get('api_client'), $externalOrderId));
    }

    public function tracking(Request $request, string $externalOrderId, CourierDeliveryService $svc)
    {
        return response()->json($svc->tracking($request->attributes->get('api_client'), $externalOrderId));
    }

    public function reply(Request $request, string $externalOrderId, CourierDeliveryService $svc)
    {
        $d = $request->validate(['reply' => 'required|string|max:40', 'note' => 'nullable|string|max:200']);
        try {
            return response()->json($svc->reply($request->attributes->get('api_client'), $externalOrderId, $d['reply'], $d['note'] ?? null));
        } catch (RuntimeException $e) {
            return $this->error('cannot_reply', $e->getMessage());
        }
    }

    // ── Cash on delivery ─────────────────────────────────────────────────────

    /** GET /api/v1/provider/cod?status=open|remitted */
    public function providerCod(Request $request, CodService $cod)
    {
        $operatorId = $this->operatorId($request, ['owner', 'admin', 'finance', 'dispatcher']);
        $status = $request->query('status', 'open');
        $open = DB::table('cod_collections')->where('operator_id', $operatorId)->whereIn('status', ['collected', 'overdue']);

        return response()->json([
            'owed' => (int) (clone $open)->sum('amount'),
            'overdue' => (int) (clone $open)->where('status', 'overdue')->sum('amount'),
            'blocked' => $cod->hasOverdue($operatorId),
            'how_to_pay' => 'Keep enough in your wallet and it is settled automatically, or pay into the platform bank account and send the reference to support.',
            'collections' => $this->codQuery()->where('c.operator_id', $operatorId)
                ->when($status === 'open', fn ($q) => $q->whereIn('c.status', ['collected', 'overdue']))
                ->when($status === 'remitted', fn ($q) => $q->where('c.status', 'remitted'))
                ->orderBy('c.remit_due_at')->limit(200)->get(),
        ]);
    }

    /** GET /api/v1/admin/cod?status=open|overdue|collected|remitted */
    public function adminCod(Request $request)
    {
        $status = $request->query('status', 'open');

        return response()->json(['collections' => $this->codQuery()
            ->when($status === 'open', fn ($q) => $q->whereIn('c.status', ['collected', 'overdue']))
            ->when(in_array($status, ['overdue', 'remitted', 'collected'], true), fn ($q) => $q->where('c.status', $status))
            ->orderBy('c.remit_due_at')->limit(500)->get()]);
    }

    /** POST /api/v1/admin/cod/{collection}/confirm-deposit {proof?} */
    public function confirmDeposit(Request $request, int $collection, CodService $cod)
    {
        $d = $request->validate(['proof' => 'nullable|string|max:255']);
        try {
            $cod->confirmBankDeposit($collection, (int) $request->user()->id, $d['proof'] ?? null);
            $cod->refreshBlocks();
        } catch (RuntimeException $e) {
            return $this->error('cannot_confirm', $e->getMessage());
        }

        return response()->json(['message' => 'Deposit confirmed. The order owner has been credited.']);
    }

    // ── Internals ────────────────────────────────────────────────────────────

    private function codQuery()
    {
        return DB::table('cod_collections as c')
            ->join('shipments as s', 's.id', '=', 'c.shipment_id')
            ->join('orders as o', 'o.id', '=', 's.order_id')
            ->join('operators as op', 'op.id', '=', 'c.operator_id')
            ->select('c.id', 'c.amount', 'c.status', 'c.collected_at', 'c.remit_due_at', 'c.remitted_at', 'c.remit_method',
                'o.order_number', 'o.external_order_id', 's.tracking_code', 'op.display_name as company');
    }

    /** Pickup/dropoff and parcel details. Service and city are optional: they are worked out from the map points. */
    private function validated(Request $request): array
    {
        return $request->validate([
            'service_type_id' => 'nullable|integer|exists:service_types,id', 'city_id' => 'nullable|integer|exists:cities,id', 'vehicle_type_id' => 'nullable|integer',
            'pickup' => 'required|array',
            'pickup.line1' => 'required|string|max:255', 'pickup.lat' => 'required|numeric|between:-90,90', 'pickup.lng' => 'required|numeric|between:-180,180',
            'pickup.contact_name' => 'nullable|string|max:120', 'pickup.contact_phone' => 'nullable|string|max:24',
            'dropoff' => 'required|array',
            'dropoff.line1' => 'required|string|max:255', 'dropoff.lat' => 'required|numeric|between:-90,90', 'dropoff.lng' => 'required|numeric|between:-180,180',
            'dropoff.contact_name' => 'nullable|string|max:120', 'dropoff.contact_phone' => 'nullable|string|max:24',
            'weight_g' => 'nullable|integer|min:0', 'fragile' => 'nullable|boolean', 'declared_value' => 'nullable|integer|min:0',
            'cod_amount' => 'nullable|integer|min:0',
            'packages' => 'nullable|array|max:20', 'external_order_id' => 'nullable|string|max:80',
        ]);
    }

    private function error(string $code, string $message, int $status = 422)
    {
        return response()->json(['error' => $code, 'message' => $message], $status);
    }
}
