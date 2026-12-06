<?php

namespace App\Http\Controllers\Api\Driver;

use App\Http\Controllers\Controller;
use App\Modules\Dispatch\DispatchService;
use App\Modules\Dispatch\DriverService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** The driver's own work for the app: availability, offers, jobs and starting a trip. */
class DriverWorkController extends Controller
{
    public function __construct(private DriverService $drivers)
    {
    }

    public function me(Request $request)
    {
        $d = $this->driver($request);

        return response()->json([
            'driver' => $d, 'offers' => $this->drivers->offers($d->id), 'jobs' => $this->drivers->jobs($d->id),
            // Every stop still to do, in the suggested order (pickups before their drop-offs, nearest next).
            'run' => $this->drivers->run((int) $d->id),
            // Cash on delivery collected and not yet handed in at the office.
            'cash_held' => app(\App\Modules\Cod\CodService::class)->heldBy((int) $d->id),
        ]);
    }

    /**
     * GET /v1/driver/handle: the @handle customers type to ask for this rider. A rider at a company has their own;
     * an independent rider's handle is their business page's.
     */
    public function handle(Request $request, \App\Modules\Directory\DirectoryService $dir)
    {
        return response()->json($this->handleInfo($this->driver($request), $dir));
    }

    /** PUT /v1/driver/handle {handle} */
    public function setHandle(Request $request, \App\Modules\Directory\DirectoryService $dir)
    {
        $d = $this->driver($request);
        $request->validate(['handle' => 'required|string|max:31']);
        $own = $this->ownPage($d);
        try {
            $h = $own ? $dir->validate((string) $request->input('handle'), null, (int) $d->operator_id) : $dir->validate((string) $request->input('handle'), (int) $d->id);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['error' => 'invalid', 'message' => $e->getMessage()], 422);
        }
        $own
            ? DB::table('provider_profiles')->where('operator_id', $d->operator_id)->update(['public_slug' => $h, 'updated_at' => now()])
            : DB::table('driver_profiles')->where('id', $d->id)->update(['handle' => $h, 'updated_at' => now()]);

        return response()->json($this->handleInfo($d, $dir) + ['message' => "Saved. Customers can now find you as @{$h}."]);
    }

    /** An independent rider with a public page uses that page's handle. */
    private function ownPage(object $d): ?string
    {
        $type = DB::table('operators')->where('id', $d->operator_id)->value('type');

        return $type === 'independent_driver' ? DB::table('provider_profiles')->where('operator_id', $d->operator_id)->value('public_slug') : null;
    }

    private function handleInfo(object $d, \App\Modules\Directory\DirectoryService $dir): array
    {
        $own = $this->ownPage($d);
        $op = DB::table('operators as o')->leftJoin('provider_profiles as p', 'p.operator_id', '=', 'o.id')->where('o.id', $d->operator_id)->first(['o.display_name', 'p.listed']);

        return [
            'handle' => $own ?? $dir->ensureDriverHandle((int) $d->id),
            'company' => $own ? null : $op?->display_name,
            // Customers only find riders of businesses that are listed on the marketplace.
            'findable' => (bool) ($op?->listed ?? false),
        ];
    }

    public function availability(Request $request)
    {
        $d = $this->driver($request);
        $data = $request->validate(['availability' => 'required|in:online,offline,break']);

        return $this->run(function () use ($d, $data) {
            $this->drivers->setAvailability($d->id, $data['availability']);

            return ['availability' => $data['availability']];
        });
    }

    public function offers(Request $request)
    {
        return response()->json($this->drivers->offers($this->driver($request)->id));
    }

    public function accept(Request $request, int $offer, DispatchService $dispatch)
    {
        $d = $this->driver($request);

        return $this->run(function () use ($dispatch, $offer, $d) {
            $assignment = $dispatch->respond($offer, $d->id, true);

            return ['assignment_id' => $assignment];
        });
    }

    public function decline(Request $request, int $offer, DispatchService $dispatch)
    {
        $d = $this->driver($request);
        $data = $request->validate(['reason' => 'nullable|string|max:60']);

        return $this->run(function () use ($dispatch, $offer, $d, $data) {
            $dispatch->respond($offer, $d->id, false, $data['reason'] ?? null);

            return ['ok' => true];
        });
    }

    public function jobs(Request $request)
    {
        $d = $this->driver($request);

        return response()->json(['live' => $this->drivers->jobs($d->id), 'done' => $this->drivers->history($d->id)]);
    }

    public function job(Request $request, string $shipment)
    {
        $job = $this->drivers->job($this->driver($request)->id, $shipment);
        abort_unless($job, 404);

        return response()->json($job);
    }

    public function start(Request $request, string $shipment)
    {
        $d = $this->driver($request);

        return $this->run(function () use ($d, $shipment) {
            $this->drivers->startTrip($d->id, $shipment);

            return ['ok' => true];
        });
    }

    public function release(Request $request, string $shipment)
    {
        $d = $this->driver($request);
        $data = $request->validate(['reason' => 'required|string|max:30', 'note' => 'nullable|string|max:500']);

        return $this->run(function () use ($d, $shipment, $data) {
            $this->drivers->release($d->id, $shipment, $data['reason'], $data['note'] ?? null);

            return ['ok' => true];
        });
    }

    public function issue(Request $request, string $shipment)
    {
        $d = $this->driver($request);
        $data = $request->validate(['reason' => 'required|string|max:30', 'note' => 'nullable|string|max:500']);

        return $this->run(function () use ($d, $shipment, $data) {
            $this->drivers->reportIssue($d->id, $shipment, $data['reason'], $data['note'] ?? null);

            return ['ok' => true];
        });
    }

    public function fail(Request $request, string $shipment, \App\Modules\Marketplace\FailedDeliveryService $failed)
    {
        $d = $this->driver($request);
        $data = $request->validate(['reason' => 'required|string|max:30', 'note' => 'nullable|string|max:500']);

        return $this->run(fn () => $failed->markFailed($d->id, $shipment, $data['reason'], $data['note'] ?? null));
    }

    public function earnings(Request $request)
    {
        return response()->json($this->drivers->earnings($this->driver($request)->id)
            + ['weeks' => app(\App\Modules\Drivers\DriverStatements::class)->recent((int) $this->driver($request)->id)]);
    }

    /** GET /v1/driver/rewards: running rewards with progress, badges and this week's leaderboard. */
    public function rewards(Request $request)
    {
        return response()->json(app(\App\Modules\Drivers\RewardsService::class)->forDriver((int) $this->driver($request)->id));
    }

    /** GET /v1/driver/statements/{week}: one week's jobs and totals. */
    public function statement(Request $request, string $week)
    {
        abort_unless(preg_match('/^\d{4}-\d{2}-\d{2}$/', $week), 404);
        $s = app(\App\Modules\Drivers\DriverStatements::class)->build((int) $this->driver($request)->id, $week);
        $s['jobs'] = array_map(fn ($j) => ['order' => $j->order_number, 'tracking_code' => $j->tracking_code, 'completed_at' => \Illuminate\Support\Carbon::parse($j->completed_at)->toIso8601String(),
            'payout' => $j->payout_amount !== null ? (int) $j->payout_amount : null], $s['jobs']);

        return response()->json($s);
    }

    // ----------------------------------------------------------------

    /**
     * Looks up a scanned QR or typed parcel code. Only answers for parcels on a job this driver holds,
     * so a label photographed elsewhere tells a stranger nothing.
     */
    public function package(Request $request)
    {
        $d = $this->driver($request);
        $code = (string) $request->validate(['code' => 'required|string|max:60'])['code'];
        $p = app(\App\Modules\Tracking\ParcelCodes::class)->find($code);
        $s = $p ? DB::table('assignments as a')->join('shipments as s', 's.id', '=', 'a.shipment_id')->where('a.shipment_id', $p->shipment_id)
            ->where('a.driver_profile_id', $d->id)->whereIn('a.status', ['accepted', 'en_route', 'active', 'completed'])->first(['s.public_id', 's.status']) : null;
        if (! $s) {
            return response()->json(['error' => 'not_found', 'message' => 'This code is not on any of your jobs.'], 404);
        }

        return response()->json(['shipment' => $s->public_id, 'shipment_status' => $s->status, 'package' => [
            'public_id' => $p->public_id, 'seq' => (int) $p->seq, 'description' => $p->description, 'barcode' => $p->barcode,
            'quantity' => (int) $p->quantity, 'fragile' => (bool) $p->fragile, 'status' => $p->status,
            'of' => DB::table('packages')->where('shipment_id', $p->shipment_id)->count(),
        ]]);
    }

    /** GET /v1/driver/fuel: the vehicle the driver is using and its latest fills. */
    public function fuel(Request $request)
    {
        $d = $this->driver($request);
        $vid = \Illuminate\Support\Facades\DB::table('driver_profiles')->where('id', $d->id)->value('current_vehicle_id');
        $v = $vid ? \Illuminate\Support\Facades\DB::table('vehicles')->where('id', $vid)->first(['id', 'public_id', 'plate', 'make', 'model', 'odometer_km']) : null;

        return response()->json([
            'vehicle' => $v ? ['id' => $v->public_id, 'plate' => $v->plate, 'name' => trim(($v->make ?? '').' '.($v->model ?? '')), 'odometer_km' => $v->odometer_km] : null,
            'fills' => $v ? \Illuminate\Support\Facades\DB::table('vehicle_fuel_logs')->where('vehicle_id', $v->id)->orderByDesc('filled_on')->orderByDesc('id')->limit(10)
                ->get(['filled_on', 'litres', 'cost_kobo', 'odometer_km', 'note'])->map(fn ($f) => ['date' => $f->filled_on, 'litres' => (float) $f->litres,
                    'cost' => (int) $f->cost_kobo, 'cost_text' => \App\Support\Money::format((int) $f->cost_kobo, true), 'odometer_km' => $f->odometer_km, 'note' => $f->note]) : [],
        ]);
    }

    /** POST /v1/driver/fuel {litres, cost (main unit, e.g. 45.20), odometer_km?, filled_on?, note?}: log a fill-up from the phone. */
    public function logFuel(Request $request, \App\Modules\Fleet\VehicleCareService $care)
    {
        $d = $this->driver($request);
        $data = $request->validate(['litres' => 'required|numeric|min:0.1|max:2000', 'cost' => 'required|numeric|min:0.01|max:100000000',
            'odometer_km' => 'nullable|integer|min:0|max:5000000', 'filled_on' => 'nullable|date', 'note' => 'nullable|string|max:200']);
        $vid = \Illuminate\Support\Facades\DB::table('driver_profiles')->where('id', $d->id)->value('current_vehicle_id');
        $v = $vid ? \Illuminate\Support\Facades\DB::table('vehicles')->where('id', $vid)->first(['public_id', 'operator_id']) : null;
        if (! $v) {
            return response()->json(['error' => 'no_vehicle', 'message' => 'You have no vehicle assigned. Ask your dispatcher to assign one.'], 422);
        }
        try {
            $care->logFuel((int) $v->operator_id, (string) $v->public_id, [
                'litres' => $data['litres'], 'cost_kobo' => (int) (\App\Support\Money::toMinor((string) $data['cost']) ?? 0),
                'odometer_km' => $data['odometer_km'] ?? null, 'filled_on' => $data['filled_on'] ?? 'today', 'note' => $data['note'] ?? null, 'driver_profile_id' => $d->id,
            ], $request->user()->id);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => 'invalid', 'message' => $e->getMessage()], 422);
        }

        return $this->fuel($request)->setStatusCode(201);
    }

    private function driver(Request $request): object
    {
        $d = $this->drivers->profileFor($request->user()->id, (int) $request->user()->current_operator_id);
        abort_unless($d, 403, 'No active driver profile.');

        return $d;
    }

    private function run(callable $fn)
    {
        try {
            return response()->json($fn());
        } catch (RuntimeException $e) {
            return response()->json(['error' => 'rejected', 'message' => $e->getMessage()], 422);
        }
    }
}
