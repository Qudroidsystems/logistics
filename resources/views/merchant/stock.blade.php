@extends('layouts.master')

@section('content')
@php $tz = config('app.timezone'); $bySku = $rows->groupBy('sku'); @endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">
    <x-cb.hero title="Stock" icon="ri-archive-stack-line" subtitle="Your goods in our warehouses. Book a delivery from stock through the API with the warehouse code and the SKUs; the units are held until the driver collects them." :back="route('merchant.home')" back-label="Overview" />
    @include('merchant._flash')
    @if($bySku->isEmpty())
        <div class="cb-banner info"><i class="ri-information-line"></i><div>Nothing in stock yet. Send goods to the warehouse with your merchant code <strong>{{ $m->merchant_code }}</strong> on the delivery note.</div></div>
    @else
    <div class="row g-3">
        <div class="col-xl-8">
            <x-cb.card title="By SKU" icon="ri-stack-line" :count="$bySku->count()" :flush="true">
                <div class="table-responsive"><table class="table table-sm align-middle mb-0" style="font-variant-numeric: tabular-nums">
                    <thead><tr><th>SKU</th><th>Item</th><th>Where</th><th class="text-end">Available</th></tr></thead>
                    <tbody>
                    @foreach($bySku as $sku => $g)
                        @php $avail = $g->sum(fn ($r) => (int) $r->on_hand - (int) $r->reserved); $lvl = (int) $g->first()->reorder_level; @endphp
                        <tr><td class="fw-semibold">{{ $sku }}</td><td>{{ $g->first()->name }}</td>
                            <td class="small">@foreach($g->filter(fn ($r) => $r->code) as $r)<div>{{ $r->code }}: {{ (int) $r->on_hand }} on the shelf @if($r->reserved)· {{ (int) $r->reserved }} held @endif</div>@endforeach</td>
                            <td class="text-end">@if($lvl && $avail <= $lvl)<span class="badge bg-warning-subtle text-warning" title="Reorder at {{ $lvl }}">{{ $avail }}</span>@else{{ $avail }}@endif</td></tr>
                    @endforeach
                    </tbody>
                </table></div>
            </x-cb.card>
        </div>
        <div class="col-xl-4">
            <x-cb.card title="Latest movements" icon="ri-history-line" :flush="true">
                <ul class="list-group list-group-flush small">
                    @forelse($moves as $v)
                        <li class="list-group-item d-flex justify-content-between"><span>{{ $v->sku }} · {{ $kinds[$v->kind] ?? $v->kind }}@if($v->reference)<span class="text-muted"> · {{ $v->reference }}</span>@endif<div class="text-muted">{{ \Illuminate\Support\Carbon::parse($v->created_at)->setTimezone($tz)->format('j M H:i') }} · {{ $v->code }}</div></span>
                            <strong>{{ $v->qty ? ($v->qty > 0 ? '+' : '').$v->qty : ($v->reserved_change > 0 ? 'held '.$v->reserved_change : 'freed '.abs($v->reserved_change)) }}</strong></li>
                    @empty
                        <li class="list-group-item text-muted">No movements yet.</li>
                    @endforelse
                </ul>
            </x-cb.card>
        </div>
    </div>
    @endif
</div></div></div>
@endsection
