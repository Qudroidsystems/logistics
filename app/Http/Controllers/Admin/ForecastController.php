<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Insights\DemandForecast;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Ops > Demand forecast: orders expected per hour for the next 7 days, and drivers to have online. */
class ForecastController extends Controller
{
    public function index(Request $request, DemandForecast $forecast)
    {
        abort_unless($request->user()->hasAnyPermission(['View reports', 'View operations report']), 403);
        $cities = DB::table('cities')->where('launch_status', 'live')->orderBy('name')->pluck('name', 'id');
        $city = (int) ($request->query('city') ?: $cities->keys()->first());

        return view('ops.forecast', ['cities' => $cities, 'city' => $city, 'f' => $city ? $forecast->forCity($city) : null,
            'perDriver' => DemandForecast::JOBS_PER_DRIVER_HOUR, 'pagetitle' => 'Demand forecast',
            'eta' => rescue(fn () => app(\App\Modules\Eta\EtaLearner::class)->report(), collect(), false)]);
    }
}
