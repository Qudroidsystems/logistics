<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Booking\InstantQuoteService;
use App\Modules\Booking\PriceChanged;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Instant prices for the apps and for your own website:
 *   GET  /v1/public/quote-options      services, sizes and vehicles to offer
 *   POST /v1/public/quote              a price (no sign-in)
 *   POST /v1/customer/instant-bookings book a price (signed in); then pay with /v1/customer/agreements/{agreement}/pay
 */
class InstantQuoteApiController extends Controller
{
    public function __construct(private InstantQuoteService $instant) {}

    public function options()
    {
        return response()->json($this->instant->options());
    }

    /** Partner stores to drop a parcel at, nearest first when ?lat=&lng= are given. */
    public function centres(Request $request, \App\Modules\DropOff\DropOffService $dropoffs)
    {
        $d = $request->validate(['lat' => 'nullable|numeric|between:-90,90', 'lng' => 'nullable|numeric|between:-180,180']);

        return response()->json(['data' => $dropoffs->list(isset($d['lat'], $d['lng']) ? (float) $d['lat'] : null, isset($d['lat'], $d['lng']) ? (float) $d['lng'] : null, 30)]);
    }

    public function quote(Request $request)
    {
        $d = $request->validate([
            'dropoff_centre' => 'nullable|string|size:26',
            'pickup.lat' => 'required_without:dropoff_centre|nullable|numeric|between:-90,90', 'pickup.lng' => 'required_without:dropoff_centre|nullable|numeric|between:-180,180', 'pickup.line1' => 'nullable|string|max:200',
            'dropoff.lat' => 'required_without:abroad|nullable|numeric|between:-90,90', 'dropoff.lng' => 'required_without:abroad|nullable|numeric|between:-180,180', 'dropoff.line1' => 'nullable|string|max:200',
            // Abroad: the destination lane, the address there, the parcel's weight and declared value (in the currency's main unit).
            'abroad' => 'nullable|array', 'abroad.lane' => 'required_with:abroad|integer', 'abroad.line1' => 'required_with:abroad|string|max:200',
            'abroad.city' => 'required_with:abroad|string|max:80', 'abroad.postal_code' => 'nullable|string|max:16',
            'abroad.weight_kg' => 'nullable|numeric|min:0|max:1000', 'abroad.declared' => 'nullable|numeric|min:0|max:100000000',
            'service' => 'required|string|max:24', 'size' => 'required|string|max:12', 'fragile' => 'nullable|boolean',
            'vehicle' => 'nullable|string|max:24', 'pickup_at' => 'nullable|date',
            // Store drop-off: what it is, and the customer's word that it is something stores accept.
            'package_type' => 'nullable|in:parcel,document', 'items_ok' => 'nullable|boolean', 'storage_days' => 'nullable|integer|min:0|max:365', 'item_kind' => 'nullable|string|max:20', 'helpers' => 'nullable|boolean',
            // Extra drop-offs on the way, in order, before the last one.
            'stops' => 'nullable|array|max:3', 'stops.*.lat' => 'required|numeric|between:-90,90', 'stops.*.lng' => 'required|numeric|between:-180,180', 'stops.*.line1' => 'nullable|string|max:200',
        ]);
        if (! \App\Support\BotCheck::allows($request, auth('sanctum')->id())) {
            return response()->json(['error' => 'challenge', 'message' => 'Please confirm you are not a robot to see more prices.'], 429);
        }
        try {
            return response()->json($this->instant->quote($d, auth('sanctum')->id()));
        } catch (RuntimeException $e) {
            return response()->json(['error' => 'no_price', 'message' => $e->getMessage()], 422);
        }
    }

    /** POST /v1/customer/instant-bookings/offers: the same trip, priced by providers instead (negotiation). Returns {request}. */
    public function offers(Request $request)
    {
        $d = $request->validate([
            'quote' => 'required|string|size:26',
            'pickup_name' => 'required|string|max:120', 'pickup_phone' => 'required|string|max:24',
            'dropoff_name' => 'required|string|max:120', 'dropoff_phone' => 'required|string|max:24',
            'extra' => 'nullable|array|max:3', 'extra.*.name' => 'nullable|string|max:120', 'extra.*.phone' => 'nullable|string|max:24', 'extra.*.instructions' => 'nullable|string|max:300',
            'description' => 'required|string|max:200', 'pickup_instructions' => 'nullable|string|max:300', 'dropoff_instructions' => 'nullable|string|max:300',
        ]);
        try {
            return response()->json(['request' => $this->instant->askProviders($request->user()->id, $d['quote'], $d)], 201);
        } catch (\InvalidArgumentException|RuntimeException $e) {
            return response()->json(['error' => 'cannot_ask', 'message' => $e->getMessage()], 422);
        }
    }

    public function book(Request $request)
    {
        $d = $request->validate([
            'quote' => 'required|string|size:26',
            'pickup_name' => 'nullable|string|max:120', 'pickup_phone' => 'nullable|string|max:24',
            // Not needed for a parcel going abroad: the local leg ends at our export hub.
            'dropoff_name' => 'nullable|string|max:120', 'dropoff_phone' => 'nullable|string|max:24',
            'abroad_receiver' => 'nullable|array', 'abroad_receiver.name' => 'nullable|string|max:120', 'abroad_receiver.phone' => 'nullable|string|max:24', 'abroad_receiver.email' => 'nullable|email|max:160',
            'customs' => 'nullable|array', 'customs.reason' => 'nullable|string|max:12', 'customs.items' => 'nullable|array|max:10',
            'customs.items.*.description' => 'nullable|string|max:120', 'customs.items.*.hs_code' => 'nullable|string|max:14', 'customs.items.*.qty' => 'nullable|integer|min:0|max:10000',
            'customs.items.*.unit_value' => 'nullable|numeric|min:0|max:100000000', 'customs.items.*.origin' => 'nullable|string|max:2',
            'extra' => 'nullable|array|max:3', 'extra.*.name' => 'nullable|string|max:120', 'extra.*.phone' => 'nullable|string|max:24', 'extra.*.instructions' => 'nullable|string|max:300',
            'description' => 'required|string|max:200', 'pickup_instructions' => 'nullable|string|max:300', 'dropoff_instructions' => 'nullable|string|max:300',
            'pickup_at' => 'nullable|date',
        ]);
        try {
            return response()->json(['agreement' => $this->instant->book($request->user()->id, $d['quote'], $d)], 201);
        } catch (PriceChanged $e) {
            return response()->json(['error' => 'price_changed', 'message' => $e->getMessage(), 'quote' => $e->quote], 409);
        } catch (RuntimeException $e) {
            return response()->json(['error' => 'cannot_book', 'message' => $e->getMessage()], 422);
        }
    }
}
