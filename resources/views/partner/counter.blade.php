@extends('public._layout', ['title' => 'Counter · '.$centre->name])
@section('content')
<div class="container py-4" style="max-width: 1000px">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
        <div>
            <div class="text-muted small">Drop-off counter · {{ $centre->code }}</div>
            <h1 class="h3 fw-bold mb-0">{{ $centre->name }}</h1>
            <div class="small text-muted">{{ $centre->line1 }}</div>
        </div>
        @if(count($centres) > 1)
            <form method="get" action="{{ route('counter') }}"><select name="centre" class="form-select form-select-sm" onchange="this.form.submit()">
                @foreach($centres as $c)<option value="{{ $c->public_id }}" @selected($c->public_id === $centre->public_id)>{{ $c->name }}</option>@endforeach
            </select></form>
        @endif
    </div>

    @foreach(['error' => 'danger', 'success' => 'success'] as $k => $cl)
        @if(session($k))<div class="alert alert-{{ $cl }}">{{ session($k) }}</div>@endif
    @endforeach
    @if($centre->status !== 'active')<div class="alert alert-warning">This store is paused: new bookings can't choose it. Parcels already booked still come through.</div>@endif

    <div class="row g-3 mb-3">
        <div class="col-md-6">
            <form method="post" action="{{ route('counter.receive') }}" class="pub-card h-100">
                @csrf
                <h2 class="h5 fw-bold">A customer is handing in a parcel</h2>
                <p class="small text-muted">Type the code from their booking, or scan the parcel label with a barcode scanner or the camera.</p>
                <div class="input-group input-group-lg">
                    <input name="code" class="form-control text-uppercase font-monospace" placeholder="QD…" required maxlength="40" autofocus autocomplete="off" value="{{ old('code') }}">
                    <button type="button" class="btn btn-outline-secondary cam-scan" hidden title="Scan with the camera" aria-label="Scan with the camera"><i class="ri-camera-line"></i></button>
                    <button class="btn btn-brand">Receive</button>
                </div>
                <input name="shelf" class="form-control form-control-sm mt-2 text-uppercase" maxlength="20" placeholder="Shelf or bin (optional), e.g. A3" value="{{ old('shelf') }}" aria-label="Shelf">
            </form>
        </div>
        <div class="col-md-6">
            <form method="post" action="{{ route('counter.collect') }}" class="pub-card h-100">
                @csrf
                <h2 class="h5 fw-bold">A driver is collecting</h2>
                <p class="small text-muted">Check the code on the parcel matches before you hand it over.</p>
                <div class="input-group input-group-lg">
                    <input name="code" class="form-control text-uppercase font-monospace" placeholder="QD…" required maxlength="40" autocomplete="off">
                    <button type="button" class="btn btn-outline-secondary cam-scan" hidden title="Scan with the camera" aria-label="Scan with the camera"><i class="ri-camera-line"></i></button>
                    <button class="btn btn-dark">Hand over</button>
                </div>
            </form>
        </div>
    </div>

    <div class="pub-card mb-3">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
            <h2 class="h6 fw-bold mb-0">At the store ({{ count($parcels['waiting']) }})</h2>
            <input type="search" id="shelfFind" class="form-control form-control-sm" style="max-width: 220px" placeholder="Find a code or shelf" aria-label="Find a parcel">
        </div>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0" id="shelfTable">
            <thead><tr><th>Code</th><th>Shelf</th><th>From</th><th>Received</th><th>Driver</th></tr></thead>
            <tbody>
            @forelse($parcels['waiting'] as $p)
                @php $storing = $p->store_until && \Illuminate\Support\Carbon::parse($p->store_until)->isFuture(); @endphp
                <tr><td class="font-monospace fw-semibold">{{ $p->tracking_code }}</td>
                    <td><form method="post" action="{{ route('counter.shelf') }}" class="d-flex gap-1">@csrf<input type="hidden" name="code" value="{{ $p->tracking_code }}">
                        <input name="shelf" class="form-control form-control-sm text-uppercase" style="width: 80px" maxlength="20" value="{{ $p->shelf }}" aria-label="Shelf for {{ $p->tracking_code }}"><button class="btn btn-sm btn-outline-secondary">Save</button></form></td>
                    <td>{{ $p->sender }}</td><td class="small">{{ \Illuminate\Support\Carbon::parse($p->received_at)->diffForHumans() }}</td>
                    <td class="small">@if($storing)<span class="badge bg-info-subtle text-info">Storing until {{ \Illuminate\Support\Carbon::parse($p->store_until)->setTimezone(config('app.timezone'))->format('D j M') }}</span>@else{{ $p->driver ?: 'Finding a driver…' }}@endif</td></tr>
            @empty
                <tr><td colspan="5" class="text-muted small py-3 text-center">Nothing here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>

    <div class="row g-3">
        <div class="col-md-6">
            <div class="pub-card h-100">
                <h2 class="h6 fw-bold">Expected ({{ count($parcels['expected']) }})</h2>
                <p class="small text-muted">Booked to your store, not handed in yet.</p>
                <ul class="list-unstyled small mb-0">
                    @forelse($parcels['expected'] as $p)<li class="d-flex justify-content-between border-top py-1"><span class="font-monospace">{{ $p->tracking_code }}</span><span class="text-muted">{{ $p->sender }}</span></li>
                    @empty<li class="text-muted">None.</li>@endforelse
                </ul>
            </div>
        </div>
        <div class="col-md-6">
            <div class="pub-card h-100">
                <h2 class="h6 fw-bold">Your earnings</h2>
                <div class="small text-muted mb-2">{{ $commission }}</div>
                <div class="d-flex justify-content-between"><span>Still to be paid</span><strong>{{ Money::format($earnings['unpaid'], true) }}</strong></div>
                <div class="small text-muted">Handed over today: {{ count($parcels['collected']) }}</div>
                @if(count($earnings['months']))
                    <table class="table table-sm small mt-2 mb-0"><thead><tr><th>Month</th><th class="text-end">Parcels</th><th class="text-end">Earned</th></tr></thead><tbody>
                    @foreach($earnings['months'] as $m)<tr><td><a href="{{ route('counter.statement', $m['month']) }}">{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $m['month'])->format('M Y') }}</a></td><td class="text-end">{{ $m['parcels'] }}</td><td class="text-end">{{ Money::format($m['amount'], true) }}</td></tr>@endforeach
                    </tbody></table>
                @endif
            </div>
        </div>
    </div>

    <details class="mt-3 small">
        <summary>Add a colleague</summary>
        <form method="post" action="{{ route('counter.staff') }}" class="d-flex gap-2 mt-2" style="max-width: 460px">@csrf
            <input name="email" type="email" class="form-control form-control-sm" placeholder="Their account email" required>
            <button class="btn btn-sm btn-outline-dark">Add</button>
        </form>
        <div class="text-muted mt-1">They need an account first: they can sign up at {{ route('register') }}.</div>
    </details>
</div>
<div id="camBox" hidden style="position:fixed;inset:0;background:rgba(0,0,0,.85);z-index:2000;display:flex;flex-direction:column;align-items:center;justify-content:center">
    <video id="camVideo" playsinline muted style="max-width:92vw;max-height:70vh;border-radius:8px"></video>
    <button type="button" id="camClose" class="btn btn-light mt-3">Cancel</button>
</div>
<script>
// Camera scanning where the browser can read barcodes (Chrome on Android, most tablets); USB scanners type into the box.
(function () {
    if (!('BarcodeDetector' in window) || !navigator.mediaDevices) return;
    var box = document.getElementById('camBox'), video = document.getElementById('camVideo'), stream = null, timer = null;
    function stop() { if (timer) clearInterval(timer); if (stream) stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; box.hidden = true; box.style.display = 'none'; }
    document.getElementById('camClose').addEventListener('click', stop);
    document.querySelectorAll('.cam-scan').forEach(function (b) {
        b.hidden = false;
        b.addEventListener('click', function () {
            var input = b.parentNode.querySelector('input[name="code"]'), detector = new BarcodeDetector({formats: ['qr_code', 'code_128', 'code_39', 'ean_13']});
            navigator.mediaDevices.getUserMedia({video: {facingMode: 'environment'}}).then(function (s) {
                stream = s; video.srcObject = s; video.play(); box.hidden = false; box.style.display = 'flex';
                timer = setInterval(function () {
                    detector.detect(video).then(function (codes) {
                        if (!codes.length) return;
                        input.value = codes[0].rawValue; stop(); input.form.submit();
                    }).catch(function () {});
                }, 300);
            }).catch(function () { alert('Allow the camera for this site, or type the code.'); });
        });
    });
    box.style.display = 'none';
})();
</script>
<script>
(function () { var f = document.getElementById('shelfFind'); if (!f) return;
    f.addEventListener('input', function () { var q = f.value.trim().toUpperCase();
        document.querySelectorAll('#shelfTable tbody tr').forEach(function (tr) { var shelf = (tr.querySelector('input[name="shelf"]') || {}).value || '';
            tr.style.display = !q || tr.textContent.toUpperCase().indexOf(q) >= 0 || shelf.toUpperCase().indexOf(q) >= 0 ? '' : 'none'; }); }); })();
</script>
@endsection
