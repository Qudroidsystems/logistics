@extends('layouts.master')

@section('content')
<div class="main-content"><div class="page-content"><div class="container-fluid">
    <x-cb.hero title="Demand forecast" icon="ri-line-chart-line" subtitle="Deliveries expected each hour for the next 7 days, from the same hours over the last four weeks and the recent trend. Updated every night." :back="route('ops.dashboard')" back-label="Operations" />
    <form method="GET" class="d-flex gap-2 mb-3" style="max-width: 360px">
        <select name="city" class="form-select" onchange="this.form.submit()">@foreach($cities as $id => $n)<option value="{{ $id }}" @selected($id == $city)>{{ $n }}</option>@endforeach</select>
    </form>
    @if(! $f || ! count($f['days']))
        <div class="cb-banner info"><i class="ri-information-line"></i><div>No forecast yet. It is built every night from the last four weeks of orders; run <code>php artisan schedule:test --name=forecast:run</code> to build it now.</div></div>
    @else
    <div class="row g-3 mb-3">
        <div class="col-md-4"><x-cb.stat label="Expected, next 7 days" :value="number_format($f['total'])" icon="ri-shopping-bag-3-line" accent="sky" /></div>
        <div class="col-md-8"><x-cb.card title="Busiest hours" icon="ri-fire-line">
            @foreach($f['peak'] as $p)<span class="badge bg-light text-dark me-1 mb-1">{{ $p['at'] }}: {{ $p['orders'] }} orders · {{ $p['drivers'] }} driver(s)</span>@endforeach
            <div class="small text-muted mt-1">Drivers needed assumes {{ rtrim(rtrim(number_format($perDriver, 1), '0'), '.') }} deliveries per driver per hour.</div>
        </x-cb.card></div>
    </div>
    <x-cb.card title="By hour" icon="ri-grid-line" :flush="true">
        <div class="table-responsive"><table class="table table-sm table-bordered mb-0 text-center small" style="font-variant-numeric: tabular-nums">
            <thead><tr><th class="text-start">Day</th>@for($h = 0; $h < 24; $h++)<th>{{ $h }}</th>@endfor</tr></thead>
            <tbody>
            @foreach($f['days'] as $d)
                <tr><th class="text-start text-nowrap">{{ $d['label'] }}</th>
                @for($h = 0; $h < 24; $h++)
                    @php $v = $d['hours'][$h] ?? null; $a = $v && $f['max'] ? round(0.12 + 0.75 * $v / $f['max'], 2) : 0; @endphp
                    <td style="{{ $v ? "background: rgba(15,118,110,$a);".($a > 0.5 ? 'color:#fff;' : '') : '' }}" title="{{ $v === null ? '' : $v.' expected' }}">{{ $v ?: '' }}</td>
                @endfor</tr>
            @endforeach
            </tbody>
        </table></div>
    </x-cb.card>
    @endif

    <x-cb.card title="Arrival time model" icon="ri-timer-flash-line" class="mt-3" :flush="true">
        @php $bands = ['Night (0–6)', 'Morning rush (6–10)', 'Midday (10–15)', 'Evening rush (15–20)', 'Evening (20–24)']; @endphp
        @if($eta->isEmpty())
            <div class="p-3 small text-muted">Nothing learned yet. Each night the system compares the arrival times riders were given with when they really arrived (last 60 days) and corrects future estimates per city, vehicle and time of week.</div>
        @else
        <div class="table-responsive"><table class="table table-sm mb-0 small" style="font-variant-numeric: tabular-nums">
            <thead><tr><th>City</th><th>Vehicle</th><th>When</th><th class="text-end">Trips</th><th class="text-end">Real ÷ road time</th><th class="text-end">Typical error before</th><th class="text-end">After</th></tr></thead>
            <tbody>
            @foreach($eta as $e)
                <tr><td>{{ $e->city_id ? $e->city : 'All cities' }}</td><td>{{ $e->profile }}</td><td>{{ $e->day_type ? 'Weekend' : 'Weekday' }}, {{ $bands[$e->band] ?? $e->band }}</td>
                    <td class="text-end">{{ $e->samples }}</td><td class="text-end">× {{ number_format($e->factor, 2) }}</td>
                    <td class="text-end">{{ $e->error_before !== null ? round($e->error_before * 100).'%' : '' }}</td><td class="text-end">{{ $e->error_after !== null ? round($e->error_after * 100).'%' : '' }}</td></tr>
            @endforeach
            </tbody>
        </table></div>
        @endif
    </x-cb.card>
</div></div></div>
@endsection
