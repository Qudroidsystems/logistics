@extends('layouts.master')

@section('content')
@php $tz = config('app.timezone'); $byId = $warehouses->keyBy('id'); @endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">
    <x-cb.hero title="Warehouse" icon="ri-archive-stack-line" subtitle="Stock you hold, for yourself or for merchants. Deliveries booked from stock hold the units, take them off the shelf when the driver collects, and give them back if cancelled." :back="route('provider.dashboard')" back-label="Dashboard">
        @if(count($warehouses))<x-slot:actions><a class="cb-hero-btn" href="{{ route('provider.warehouse.export', ['warehouse' => $current]) }}"><i class="ri-download-2-line"></i> Download CSV</a></x-slot:actions>
        @endif
    </x-cb.hero>
    @include('provider._flash')

    @if(! count($warehouses))
        <div class="cb-banner info mb-3"><i class="ri-information-line"></i><div>Add your first warehouse to start receiving stock.</div></div>
    @else
    <form method="GET" class="d-flex flex-wrap gap-2 mb-3">
        <select name="warehouse" class="form-select" style="max-width: 260px" onchange="this.form.submit()">
            <option value="">All warehouses</option>
            @foreach($warehouses as $w)<option value="{{ $w->id }}" @selected($current === $w->id)>{{ $w->name }} ({{ $w->code }})@unless($w->active) · closed @endunless</option>@endforeach
        </select>
        <input name="q" class="form-control" style="max-width: 280px" placeholder="SKU, name or barcode" value="{{ $search }}" autocomplete="off">
        <button class="btn btn-light">Search</button>
    </form>

    @if(count($low))
        <div class="cb-banner warn mb-3"><i class="ri-alarm-warning-line"></i><div><strong>Running low:</strong>
            @foreach($low as $l)<span class="badge bg-warning-subtle text-warning me-1">{{ $l->sku }} · {{ (int) $l->available }} left (reorder at {{ $l->reorder_level }})</span>@endforeach</div></div>
    @endif

    <div class="row g-3">
        <div class="col-xl-8">
            <x-cb.card title="Stock" icon="ri-stack-line" :count="count($stock)" :flush="true">
                <div class="table-responsive"><table class="table table-sm align-middle mb-0" style="font-variant-numeric: tabular-nums">
                    <thead><tr><th>SKU</th><th>Item</th><th>Warehouse</th><th class="text-end">On hand</th><th class="text-end">Held</th><th class="text-end">Available</th><th></th></tr></thead>
                    <tbody>
                    @forelse($stock as $s)
                        @php $avail = (int) $s->on_hand - (int) $s->reserved; $isLow = $s->reorder_level > 0 && $avail <= $s->reorder_level; @endphp
                        <tr>
                            <td class="fw-semibold text-nowrap">{{ $s->sku }}</td>
                            <td>{{ $s->name }}<div class="small text-muted">{{ $s->merchant ?? 'Own stock' }}@if($s->barcode) · {{ $s->barcode }}@endif</div></td>
                            <td class="small">@if($s->warehouse_id){{ $s->warehouse_code }}@if($s->bin) · bin {{ $s->bin }}@endif @else<span class="text-muted">none yet</span>@endif</td>
                            <td class="text-end">{{ (int) $s->on_hand }}</td>
                            <td class="text-end text-muted">{{ (int) $s->reserved }}</td>
                            <td class="text-end">@if($isLow)<span class="badge bg-warning-subtle text-warning">{{ $avail }}</span>@else{{ $avail }}@endif</td>
                            <td class="text-end">@if($s->warehouse_id)<button type="button" class="btn btn-sm btn-light" data-bs-toggle="collapse" data-bs-target="#st{{ $s->item_id }}-{{ $s->warehouse_id }}">Count / move</button>@endif</td>
                        </tr>
                        @if($s->warehouse_id)
                        <tr class="collapse" id="st{{ $s->item_id }}-{{ $s->warehouse_id }}"><td colspan="7" class="bg-light">
                            <div class="row g-3">
                                <form method="POST" action="{{ route('provider.warehouse.count') }}" class="col-md-6 row g-2 align-items-end">@csrf
                                    <input type="hidden" name="item_id" value="{{ $s->item_id }}"><input type="hidden" name="warehouse_id" value="{{ $s->warehouse_id }}">
                                    <div class="col-4"><label class="form-label small mb-0">Counted</label><input name="counted" type="number" min="0" class="form-control form-control-sm" value="{{ (int) $s->on_hand }}" required></div>
                                    <div class="col-4"><label class="form-label small mb-0">Bin</label><input name="bin" class="form-control form-control-sm" value="{{ $s->bin }}" maxlength="32"></div>
                                    <div class="col-4"><label class="form-label small mb-0">Reorder at</label><input name="reorder_level" type="number" min="0" class="form-control form-control-sm" value="{{ $s->reorder_level }}"></div>
                                    <div class="col-8"><input name="note" class="form-control form-control-sm" placeholder="Why it changed (optional)" maxlength="255"></div>
                                    <div class="col-4"><button class="btn btn-sm btn-primary w-100">Save count</button></div>
                                </form>
                                @if(count($warehouses) > 1)
                                <form method="POST" action="{{ route('provider.warehouse.transfer') }}" class="col-md-6 row g-2 align-items-end">@csrf
                                    <input type="hidden" name="item_id" value="{{ $s->item_id }}"><input type="hidden" name="from" value="{{ $s->warehouse_id }}">
                                    <div class="col-4"><label class="form-label small mb-0">Move</label><input name="qty" type="number" min="1" max="{{ max(1, $avail) }}" class="form-control form-control-sm" required></div>
                                    <div class="col-8"><label class="form-label small mb-0">To</label><select name="to" class="form-select form-select-sm">@foreach($warehouses as $w)@if($w->id !== $s->warehouse_id && $w->active)<option value="{{ $w->id }}">{{ $w->name }}</option>@endif @endforeach</select></div>
                                    <div class="col-12"><button class="btn btn-sm btn-outline-primary">Move stock</button></div>
                                </form>
                                @endif
                            </div>
                        </td></tr>
                        @endif
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">{{ $search ? 'Nothing matches that search.' : 'No stock yet. Receive goods on the right.' }}</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </x-cb.card>

            <x-cb.card title="Latest movements" icon="ri-history-line" :flush="true" class="mt-3">
                <div class="table-responsive"><table class="table table-sm mb-0 small" style="font-variant-numeric: tabular-nums">
                    <thead><tr><th>When</th><th>SKU</th><th>What</th><th class="text-end">Shelf</th><th class="text-end">Held</th><th>Ref</th><th>By</th></tr></thead>
                    <tbody>
                    @forelse($moves as $m)
                        <tr><td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($m->created_at)->setTimezone($tz)->format('j M H:i') }}</td>
                            <td>{{ $m->sku }} <span class="text-muted">{{ $m->warehouse_code }}</span></td>
                            <td>{{ $kinds[$m->kind] ?? $m->kind }}@if($m->note)<div class="text-muted">{{ $m->note }}</div>@endif</td>
                            <td class="text-end">{{ $m->qty > 0 ? '+' : '' }}{{ $m->qty ?: '' }}</td>
                            <td class="text-end text-muted">{{ $m->reserved_change > 0 ? '+' : '' }}{{ $m->reserved_change ?: '' }}</td>
                            <td>{{ $m->reference }}</td><td>{{ $m->by ?? 'System' }}</td></tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-3">No movements yet.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </x-cb.card>
        </div>

        <div class="col-xl-4">
            <x-cb.card title="Receive stock" icon="ri-inbox-archive-line" class="mb-3">
                <form method="POST" action="{{ route('provider.warehouse.receive') }}" class="row g-2">@csrf
                    <div class="col-12"><select name="warehouse_id" class="form-select" required>@foreach($warehouses as $w)@if($w->active)<option value="{{ $w->id }}" @selected($current === $w->id || old('warehouse_id') == $w->id)>{{ $w->name }}</option>@endif @endforeach</select></div>
                    <div class="col-6"><input name="sku" class="form-control" placeholder="SKU or barcode" required maxlength="64" value="{{ old('sku') }}" autofocus></div>
                    <div class="col-6"><input name="qty" type="number" min="1" class="form-control" placeholder="Units" required value="{{ old('qty') }}"></div>
                    <div class="col-12"><input name="name" class="form-control" placeholder="Item name (new SKUs only)" maxlength="160" value="{{ old('name') }}"></div>
                    <div class="col-6"><input name="merchant_code" class="form-control" placeholder="Merchant code (if theirs)" maxlength="24" value="{{ old('merchant_code') }}"></div>
                    <div class="col-6"><input name="bin" class="form-control" placeholder="Bin, e.g. A-03" maxlength="32" value="{{ old('bin') }}"></div>
                    <div class="col-6"><input name="weight_kg" type="number" step="0.01" min="0" class="form-control" placeholder="Weight kg each" value="{{ old('weight_kg') }}"></div>
                    <div class="col-6"><input name="reorder_level" type="number" min="0" class="form-control" placeholder="Reorder at" value="{{ old('reorder_level') }}"></div>
                    <div class="col-12"><input name="reference" class="form-control" placeholder="Delivery note / PO (optional)" maxlength="80" value="{{ old('reference') }}"></div>
                    <div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" name="returned" value="1" id="wrRet"><label class="form-check-label small" for="wrRet">These are returns coming back to stock</label></div>
                    <div class="col-12"><button class="btn btn-primary w-100">Add to stock</button></div>
                </form>
            </x-cb.card>
    @endif
            <x-cb.card :title="count($warehouses) ? 'Warehouses' : 'Add a warehouse'" icon="ri-building-4-line">
                @foreach($warehouses as $w)
                    <details class="mb-2"><summary><strong>{{ $w->name }}</strong> <span class="text-muted small">{{ $w->code }} · {{ $w->line1 }}</span>@unless($w->active) <span class="badge bg-secondary">Closed</span>@endunless</summary>
                        @include('provider._warehouse-form', ['w' => $w])
                    </details>
                @endforeach
                @if(count($warehouses))<details><summary class="small">Add another warehouse</summary>@endif
                @include('provider._warehouse-form', ['w' => null])
                @if(count($warehouses))</details>@endif
                <div class="small text-muted mt-2">Merchants ship from stock through the API: send <code>warehouse</code> (the code) and <code>items</code> (SKU and quantity) instead of a pickup address.</div>
            </x-cb.card>
    @if(count($warehouses))
        </div>
    </div>
    @endif
</div></div></div>
@include('partials.address-search')
<script>
document.querySelectorAll('.wh-form').forEach(function (f) {
    AddressSearch.attach(f.querySelector('[name=line1]'), f.querySelector('.wh-sug'), {onPick: function (p) {
        f.querySelector('[name=lat]').value = p.lat; f.querySelector('[name=lng]').value = p.lng; f.querySelector('[name=line1]').value = p.label;
    }});
});
</script>
@endsection
