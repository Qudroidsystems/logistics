@extends('layouts.master')

@php use App\Support\Money; $pct = fn ($v) => $v === null ? '—' : round($v * 100).'%'; @endphp

@section('content')
<div class="main-content"><div class="page-content"><div class="container-fluid">
    <x-cb.hero title="Franchises" icon="ri-store-3-line" subtitle="Partners who run deliveries under your brand in their own city. Compare how they are doing, and set each one's territory, royalty and payout schedule." :back="route('ops.dashboard')" back-label="Operations" />
    @include('partials.flash')
    @if($errors->any())<div class="cb-banner warn mb-3"><i class="ri-error-warning-line"></i><div>{{ $errors->first() }}</div></div>@endif

    <form method="GET" class="d-flex gap-2 mb-3" style="max-width: 260px">
        <select name="days" class="form-select" onchange="this.form.submit()">
            @foreach([7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days'] as $d => $l)<option value="{{ $d }}" @selected($d === $days)>{{ $l }}</option>@endforeach
        </select>
    </form>

    <div class="row g-3 mb-3">
        <div class="col-md-3"><x-cb.stat label="Franchises" :value="$totals['active'].' active of '.$totals['count']" icon="ri-store-3-line" accent="sky" /></div>
        <div class="col-md-3"><x-cb.stat label="Orders" :value="number_format($totals['orders'])" icon="ri-shopping-bag-3-line" accent="violet" /></div>
        <div class="col-md-3"><x-cb.stat label="Takings" :value="Money::format($totals['gross'])" icon="ri-money-dollar-circle-line" accent="emerald" /></div>
        <div class="col-md-3"><x-cb.stat label="Royalties due to you" :value="Money::format($totals['royalty'])" icon="ri-hand-coin-line" accent="amber" /></div>
    </div>

    @if(! count($rows))
        <div class="cb-banner info"><i class="ri-information-line"></i><div>No franchises yet. Pick an existing delivery company below to run it as a franchise.</div></div>
    @else
    <x-cb.card title="Side by side" icon="ri-scales-line" :flush="true">
        <div class="table-responsive"><table class="table table-sm align-middle mb-0" style="font-variant-numeric: tabular-nums">
            <thead><tr><th>Franchise</th><th>City</th><th class="text-end">Orders</th><th class="text-end">Delivered</th><th class="text-end">Success</th><th class="text-end">On time</th><th class="text-end">Drivers</th><th class="text-end">Takings</th><th class="text-end">Royalty</th>@if($canEdit)<th></th>@endif</tr></thead>
            <tbody>
            @foreach($rows as $r)
                <tr>
                    <td><div class="fw-semibold">{{ $r['name'] }}</div><div class="small text-muted">{{ ucfirst($r['status']) }} · paid {{ $r['payout_schedule'] }}</div></td>
                    <td>{{ $r['city'] ?? 'No city set' }}</td>
                    <td class="text-end">{{ number_format($r['orders']) }}</td>
                    <td class="text-end">{{ number_format($r['delivered']) }}@if($r['failed'])<div class="small text-muted">{{ $r['failed'] }} failed</div>@endif</td>
                    <td class="text-end">@if($r['flag'])<span class="badge bg-warning-subtle text-warning" title="Below {{ round($target * 100) }}%">{{ $pct($r['success']) }}</span>@else{{ $pct($r['success']) }}@endif</td>
                    <td class="text-end">{{ $pct($r['on_time']) }}</td>
                    <td class="text-end">{{ $r['drivers'] }}<div class="small text-muted">{{ $r['online'] }} online</div></td>
                    <td class="text-end">{{ Money::format($r['gross']) }}</td>
                    <td class="text-end">{{ Money::format($r['royalty']) }}<div class="small text-muted">{{ rtrim(rtrim(number_format($r['commission_bp'] / 100, 2), '0'), '.') }}%</div></td>
                    @if($canEdit)<td class="text-end"><button class="btn btn-sm btn-light" type="button" data-bs-toggle="collapse" data-bs-target="#fr{{ $r['id'] }}">Settings</button></td>@endif
                </tr>
                @if($canEdit)
                <tr class="collapse" id="fr{{ $r['id'] }}"><td colspan="10" class="bg-light">
                    <form method="POST" action="{{ route('ops.franchises.update', $r['id']) }}" class="row g-2 align-items-end">@csrf
                        <div class="col-md-4"><label class="form-label small">Territory (city)</label>
                            <select name="city_id" class="form-select form-select-sm"><option value="">No city</option>@foreach($cities as $id => $n)<option value="{{ $id }}" @selected($id == $r['city_id'])>{{ $n }}</option>@endforeach</select></div>
                        <div class="col-md-2"><label class="form-label small">Royalty %</label><input name="royalty" type="number" step="0.25" min="0" max="50" class="form-control form-control-sm" value="{{ $r['commission_bp'] / 100 }}"></div>
                        <div class="col-md-3"><label class="form-label small">Payouts</label>
                            <select name="payout_schedule" class="form-select form-select-sm">@foreach(['daily', 'weekly', 'monthly'] as $s)<option value="{{ $s }}" @selected($s === $r['payout_schedule'])>{{ ucfirst($s) }}</option>@endforeach</select></div>
                        <div class="col-md-3 d-flex gap-2"><button class="btn btn-sm btn-primary">Save</button></div>
                    </form>
                    <form method="POST" action="{{ route('ops.franchises.toggle') }}" class="mt-2">@csrf<input type="hidden" name="operator_id" value="{{ $r['id'] }}"><input type="hidden" name="on" value="0">
                        <button class="btn btn-sm btn-link text-danger p-0" onclick="return confirm('Stop treating {{ $r['name'] }} as a franchise? It stays as an ordinary delivery company.')">Stop being a franchise</button></form>
                </td></tr>
                @endif
            @endforeach
            </tbody>
        </table></div>
        <div class="small text-muted p-3">Success = delivered ÷ (delivered + failed or returned). On time = delivered before the promised time, where one was set. Royalty = takings × the franchise's commission rate.</div>
    </x-cb.card>
    @endif

    @if($canEdit && count($candidates))
    <x-cb.card title="Add a franchise" icon="ri-add-line" class="mt-3">
        <form method="POST" action="{{ route('ops.franchises.toggle') }}" class="d-flex gap-2" style="max-width: 520px">@csrf<input type="hidden" name="on" value="1">
            <select name="operator_id" class="form-select">@foreach($candidates as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
            <button class="btn btn-primary text-nowrap">Make franchise</button>
        </form>
        <div class="small text-muted mt-2">The company keeps its drivers, orders and provider portal. You can then give it a city and a royalty rate.</div>
    </x-cb.card>
    @endif
</div></div></div>
@endsection
