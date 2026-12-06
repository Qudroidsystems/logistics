@extends('layouts.master')

@section('content')
@php $tz = config('app.timezone'); $m = fn ($v) => $v ? rtrim(rtrim(number_format($v / 100, 2, '.', ''), '0'), '.') : ''; @endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">
    <x-cb.hero title="Cross-border" icon="ri-global-line" subtitle="Countries you ship to. Customers book abroad on the price form; the local driver brings the parcel to your export hub, and you move it through customs here. The customer is told at each step." :back="route('provider.dashboard')" back-label="Dashboard" />
    @include('provider._flash')

    @if(! count($warehouses))
        <div class="cb-banner info mb-3"><i class="ri-information-line"></i><div>First add a warehouse to use as your export hub, in <a href="{{ route('provider.warehouse') }}">Warehouse</a>.</div></div>
    @endif

    <div class="row g-3">
        <div class="col-xl-8">
            <form method="GET" class="d-flex gap-2 mb-2" style="max-width: 320px">
                <select name="stage" class="form-select" onchange="this.form.submit()"><option value="">Everything still moving</option>@foreach($stages as $k => $l)<option value="{{ $k }}" @selected($stage === $k)>{{ $l }}</option>@endforeach</select>
            </form>
            <x-cb.card title="Parcels abroad" icon="ri-flight-takeoff-line" :count="count($rows)" :flush="true">
                <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Order</th><th>To</th><th>Customs</th><th>Stage</th><th></th></tr></thead>
                    <tbody>
                    @forelse($rows as $x)
                        @php $r = json_decode($x->receiver, true); @endphp
                        <tr>
                            <td><div class="fw-semibold">{{ $x->order_number ?? 'Not paid yet' }}</div><div class="small text-muted">{{ $x->sender }}@if($x->local_status) · local leg: {{ str_replace('_', ' ', $x->local_status) }}@endif</div></td>
                            <td class="small">{{ $r['name'] ?? '' }}<div class="text-muted">{{ $r['city'] ?? '' }}, {{ $x->destination_name }}</div></td>
                            <td class="small">{{ Money::format((int) $x->declared_value, true) }} · {{ round($x->weight_g / 1000, 2) }} kg<div class="text-muted">{{ $reasons[$x->reason] ?? $x->reason }} · duties: {{ $x->duties_paid_by === 'sender' ? 'paid' : 'receiver pays' }}</div></td>
                            <td class="small"><span class="badge {{ $x->stage === 'customs_hold' ? 'bg-warning text-dark' : 'bg-light text-dark' }}">{{ $stages[$x->stage] }}</span>
                                <div class="text-muted">{{ \Illuminate\Support\Carbon::parse($x->stage_at)->setTimezone($tz)->diffForHumans() }}@if($x->carrier_tracking) · {{ $x->carrier_name }} {{ $x->carrier_tracking }}@endif</div>
                                @if($x->note)<div class="text-muted">{{ $x->note }}</div>@endif</td>
                            <td class="text-end text-nowrap">
                                <a class="btn btn-sm btn-light" href="{{ route('provider.crossborder.invoice', $x->id) }}" target="_blank">Invoice</a>
                                @if(count($next[$x->stage] ?? []))<button type="button" class="btn btn-sm btn-primary" data-bs-toggle="collapse" data-bs-target="#xb{{ $x->id }}">Move on</button>@endif
                            </td>
                        </tr>
                        @if(count($next[$x->stage] ?? []))
                        <tr class="collapse" id="xb{{ $x->id }}"><td colspan="5" class="bg-light">
                            <form method="POST" action="{{ route('provider.crossborder.advance', $x->id) }}" class="row g-2 align-items-end">@csrf
                                <div class="col-md-3"><select name="stage" class="form-select form-select-sm">@foreach($next[$x->stage] as $n)<option value="{{ $n }}">{{ $stages[$n] }}</option>@endforeach</select></div>
                                <div class="col-md-3"><input name="tracking" class="form-control form-control-sm" placeholder="{{ $x->carrier_name ? $x->carrier_name.' tracking no.' : 'Tracking no. (optional)' }}" value="{{ $x->carrier_tracking }}" maxlength="60"></div>
                                <div class="col-md-4"><input name="note" class="form-control form-control-sm" placeholder="Note for the customer (needed for a customs hold)" maxlength="255"></div>
                                <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Save</button></div>
                            </form>
                        </td></tr>
                        @endif
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">No parcels abroad {{ $stage ? 'at this stage' : 'on the move' }}.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </x-cb.card>
        </div>

        <div class="col-xl-4">
            <x-cb.card title="Destinations" icon="ri-map-pin-range-line">
                @foreach($lanes as $l)
                    <details class="mb-2"><summary><strong>{{ $l->destination_name }}</strong> <span class="small text-muted">{{ $l->destination_country }} · from {{ $l->hub_code }} · {{ $l->transit_days_min }}–{{ $l->transit_days_max }} days</span>@unless($l->active) <span class="badge bg-secondary">Off</span>@endunless</summary>
                        @include('provider._lane-form', ['l' => $l])
                    </details>
                @endforeach
                @if(count($warehouses))
                    @if(count($lanes))<details><summary class="small">Add a destination</summary>@endif
                    @include('provider._lane-form', ['l' => null])
                    @if(count($lanes))</details>@endif
                @endif
            </x-cb.card>
        </div>
    </div>
</div></div></div>
@endsection
