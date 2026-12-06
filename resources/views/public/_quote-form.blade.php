{{--
    The instant price form. Needs $options (InstantQuoteService::options()) and $embed (true inside an iframe:
    "Book this" then opens in a new tab). Prices come from POST /api/v1/public/quote.
--}}
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<style>
    .qf { --qf-accent: {{ $brand['primary_color'] ?? '#0F766E' }}; }
    .qf .qf-card { background: #fff; border-radius: 20px; box-shadow: 0 12px 40px rgba(15, 23, 42, .10); padding: 22px; }
    .qf label.qf-l { font-weight: 600; font-size: 13px; margin-bottom: 4px; display: block; color: #334155; }
    .qf .qf-addr { position: relative; }
    .qf .qf-sug { position: absolute; z-index: 1000; left: 0; right: 0; top: 100%; background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; box-shadow: 0 8px 24px rgba(0,0,0,.08); max-height: 240px; overflow-y: auto; display: none; }
    .qf .qf-sug div { padding: 8px 12px; cursor: pointer; font-size: 14px; }
    .qf .qf-sug div:hover, .qf .qf-sug div.on { background: #f1f5f9; }
    .qf .qf-seg { display: flex; flex-wrap: wrap; gap: 8px; }
    /* Hidden visually but still focusable, so the choices work with a keyboard and a screen reader. */
    .qf .qf-seg input { position: absolute; opacity: 0; width: 1px; height: 1px; pointer-events: none; }
    .qf .qf-seg input:focus-visible + label { outline: 2px solid var(--qf-accent); outline-offset: 2px; }
    .qf .qf-seg label { border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 8px 12px; cursor: pointer; font-size: 14px; flex: 1 1 0; min-width: 90px; text-align: center; margin: 0; }
    .qf .qf-seg label small { display: block; color: #64748b; font-size: 11px; }
    .qf .qf-seg input:checked + label { border-color: var(--qf-accent); background: color-mix(in srgb, var(--qf-accent) 8%, white); color: #0f172a; }
    .qf #qfMap { height: 200px; border-radius: 14px; margin-top: 10px; }
    .qf .qf-btn { background: var(--qf-accent); border: 0; color: #fff; border-radius: 12px; padding: 13px; font-weight: 700; width: 100%; font-size: 16px; }
    .qf .qf-btn:disabled { opacity: .6; }
    .qf .qf-price { font-size: 2.2rem; font-weight: 800; line-height: 1; }
    .qf .qf-line { display: flex; justify-content: space-between; font-size: 14px; padding: 3px 0; color: #475569; }
    .qf .qf-err { color: #dc2626; font-size: 14px; margin-top: 8px; }
</style>

<div class="qf">
    @if(! $options['enabled'])
        <div class="qf-card"><strong>{{ __('Instant prices are coming soon.') }}</strong><p class="mb-0 text-muted small">{{ __('Sign in to ask for a quote.') }}</p></div>
    @else
    <div class="qf-card" id="qfCard">
        @if(count($options['centres'] ?? []))
        <div class="qf-seg mb-3">
            <input type="radio" name="qfFirst" id="qfFirstPickup" value="pickup" checked><label for="qfFirstPickup">{{ __('We pick it up') }}<small>{{ __('from your address') }}</small></label>
            <input type="radio" name="qfFirst" id="qfFirstStore" value="store"><label for="qfFirstStore">{{ __('I\'ll drop it at a store') }}<small>{{ trans_choice(':count partner store|:count partner stores', count($options['centres'])) }}</small></label>
        </div>
        <div class="mb-3" id="qfStoreBox" hidden>
            <label class="qf-l" for="qfStore">{{ __('Drop-off store') }}</label>
            <select id="qfStore" class="form-select"></select>
            <div class="small text-muted mt-1" id="qfStoreHours"></div>
            <label class="qf-l mt-2">{{ __('What are you sending?') }}</label>
            <div class="qf-seg mb-1">
                <input type="radio" name="qfKind" id="qfKindParcel" value="parcel" checked><label for="qfKindParcel">{{ __('Parcel') }}<small>{{ __('a box or bag') }}</small></label>
                <input type="radio" name="qfKind" id="qfKindDoc" value="document"><label for="qfKindDoc">{{ __('Document') }}<small>{{ __('an envelope') }}</small></label>
            </div>
            <div id="qfStorageBox" hidden class="mb-2">
                <label class="qf-l" for="qfStorage">{{ __('Keep it at the store first?') }}</label>
                <select id="qfStorage" class="form-select"></select>
                <div class="small text-muted mt-1">{{ __('Temporary storage: the store keeps it, then it goes out for delivery. You can ask for it sooner.') }}</div>
            </div>
            <div class="form-check small"><input class="form-check-input" type="checkbox" id="qfItemsOk"><label class="form-check-label" for="qfItemsOk">{{ __('It is not groceries, furniture or liquids (stores can\'t accept those)') }}</label></div>
        </div>
        @endif
        <div class="mb-3 qf-addr" id="qfFromBox">
            <div class="d-flex justify-content-between align-items-baseline"><label class="qf-l" for="qfFrom">{{ __('Pickup address') }}</label>
                <button type="button" class="btn btn-link btn-sm p-0 small" id="qfLocate"><i class="ri-crosshair-2-line"></i> {{ __('Use my location') }}</button></div>
            <input id="qfFrom" class="form-control" autocomplete="off" placeholder="{{ __('Start typing an address') }}">
            <div class="qf-sug" id="qfFromSug"></div>
        </div>
        @if(count($options['abroad'] ?? []))
        <div class="qf-seg mb-2">
            <input type="radio" name="qfWhere" id="qfWhereHome" value="home" checked><label for="qfWhereHome">{{ __('In :country', ['country' => config('region.country_name')]) }}</label>
            <input type="radio" name="qfWhere" id="qfWhereAbroad" value="abroad"><label for="qfWhereAbroad">{{ __('Abroad') }}<small>{{ collect($options['abroad'])->pluck('name')->take(3)->implode(', ') }}{{ count($options['abroad']) > 3 ? '…' : '' }}</small></label>
        </div>
        <div id="qfAbroadBox" class="mb-2" hidden>
            <label class="qf-l" for="qfLane">{{ __('Country') }}</label>
            <select id="qfLane" class="form-select mb-2">@foreach($options['abroad'] as $l)<option value="{{ $l['id'] }}">{{ $l['name'] }} · {{ __(':days days', ['days' => $l['days']]) }}</option>@endforeach</select>
            <input id="qfAbLine" class="form-control mb-2" maxlength="200" placeholder="{{ __('Street address abroad') }}">
            <div class="row g-2 mb-2"><div class="col-7"><input id="qfAbCity" class="form-control" maxlength="80" placeholder="{{ __('City') }}"></div><div class="col-5"><input id="qfAbPost" class="form-control" maxlength="16" placeholder="{{ __('Postal code') }}"></div></div>
            <div class="row g-2"><div class="col-6"><label class="qf-l" for="qfAbKg">{{ __('Weight (kg)') }}</label><input id="qfAbKg" type="number" step="0.1" min="0.1" class="form-control"></div>
                <div class="col-6"><label class="qf-l" for="qfAbVal">{{ __('Value of contents') }}</label><input id="qfAbVal" type="number" step="0.01" min="0" class="form-control" placeholder="{{ \App\Support\Money::symbol() }}"></div></div>
            <div class="small text-muted mt-1" id="qfAbNote"></div>
        </div>
        @endif
        <div class="mb-2 qf-addr" id="qfToBox">
            <label class="qf-l" for="qfTo">{{ __('Drop-off address') }}</label>
            <input id="qfTo" class="form-control" autocomplete="off" placeholder="{{ __('Where is it going?') }}">
            <div class="qf-sug" id="qfToSug"></div>
        </div>
        <div id="qfExtras"></div>
        <button type="button" class="btn btn-link btn-sm px-0 mb-2" id="qfAddStop"><i class="ri-add-line"></i> {{ __('Add another drop-off') }}</button>
        <div id="qfMap"></div>

        <label class="qf-l mt-3">{{ __('When') }}</label>
        <div class="qf-seg mb-2">
            @foreach($options['services'] as $i => $s)
                <input type="radio" name="qfService" id="qfS{{ $s['code'] }}" value="{{ $s['code'] }}" @checked($i === 0)><label for="qfS{{ $s['code'] }}">{{ $s['label'] }}<small>{{ $s['hint'] }}</small></label>
            @endforeach
        </div>
        <input type="datetime-local" id="qfAt" class="form-control mb-2" hidden>

        @if(count($options['item_kinds'] ?? []) > 1)
        <div id="qfWhatBox">
            <label class="qf-l mt-2">{{ __('What is it?') }}</label>
            <div class="qf-seg mb-2">
                @foreach($options['item_kinds'] as $i => $k)
                    <input type="radio" name="qfWhat" id="qfW{{ $k['code'] }}" value="{{ $k['code'] }}" @checked($i === 0)><label for="qfW{{ $k['code'] }}">{{ $k['label'] }}<small>{{ $k['hint'] }}</small></label>
                @endforeach
            </div>
            <div class="form-check small mb-2" id="qfHelpersBox" hidden><input class="form-check-input" type="checkbox" id="qfHelpers"><label class="form-check-label" for="qfHelpers">{{ __('Needs two people to carry') }}</label></div>
        </div>
        @endif
        <label class="qf-l mt-2">{{ __('Item size') }}</label>
        <div class="qf-seg mb-2">
            @foreach($options['sizes'] as $i => $s)
                <input type="radio" name="qfSize" id="qfZ{{ $s['code'] }}" value="{{ $s['code'] }}" @checked($i === 0)><label for="qfZ{{ $s['code'] }}">{{ $s['label'] }}<small>{{ $s['hint'] }}</small></label>
            @endforeach
        </div>

        @if(count($options['vehicles']))
        <label class="qf-l mt-2">{{ __('Vehicle') }}</label>
        <div class="qf-seg mb-2">
            @foreach($options['vehicles'] as $i => $v)
                <input type="radio" name="qfVehicle" id="qfV{{ $v['code'] }}" value="{{ $v['code'] }}" @checked($i === 0)><label for="qfV{{ $v['code'] }}">{{ $v['name'] }}<small>{{ __('up to :kg kg', ['kg' => $v['max_kg']]) }}</small></label>
            @endforeach
        </div>
        @endif

        <div class="form-check form-switch my-3"><input class="form-check-input" type="checkbox" id="qfFragile"><label class="form-check-label" for="qfFragile">{{ __('Fragile, handle with care') }}</label></div>

        <div id="qfBot" class="my-2" hidden></div>
        <button class="qf-btn" id="qfGo" type="button">{{ __('Get my price') }}</button>
        <div class="qf-err" id="qfErr" hidden></div>

        <div id="qfResult" class="mt-3 pt-3 border-top" hidden>
            <div class="d-flex justify-content-between align-items-end mb-2">
                <div><div class="text-muted small">{{ __('Your price') }}</div><div class="qf-price" id="qfTotal"></div></div>
                <div class="text-end small text-muted" id="qfTrip"></div>
            </div>
            <div id="qfLines" class="mb-2"></div>
            <div class="small text-muted mb-3" id="qfValid"></div>
            <a class="qf-btn d-block text-center text-decoration-none" id="qfBook" href="#" @if($embed) target="_blank" rel="noopener" @endif>{{ __('Book this delivery') }}</a>
            <div class="small text-muted mt-2 text-center">{{ config('region.country') === 'CA' ? __('You pay on the next step, by card or Interac e-Transfer.') : __('You pay on the next step.') }}</div>
            @if($options['offers'] ?? false)<div class="small text-muted text-center">{{ __('Prefer to compare? On the next step you can ask providers for their own offers instead.') }}</div>@endif
        </div>
    </div>
    @endif
</div>

@if($options['enabled'])
@include('partials.address-search')
@php $tiles = \App\Modules\Maps\Geocoder::tiles(); @endphp
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
(function () {
    var API = @json(url('/api/v1/public/quote')), BOOK = @json(url('/book')), COUNTRY = @json(strtolower((string) config('region.country')));
    var CENTRE = [{{ (float) ($mapCentre['lat'] ?? config('region.map.lat')) }}, {{ (float) ($mapCentre['lng'] ?? config('region.map.lng')) }}], ZOOM = {{ (int) ($mapCentre['zoom'] ?? config('region.map.zoom')) }};
    var points = {from: null, to: null}, markers = {}, MAX_EXTRA = 3, extraN = 0;
    var CENTRES = @json($options['centres'] ?? []), useStore = false;
    var LANES = @json($options['abroad'] ?? []), abroad = false;
    var map = L.map('qfMap', {zoomControl: false, attributionControl: true}).setView(CENTRE, ZOOM);
    L.tileLayer(@json($tiles['url']), {maxZoom: 19, attribution: @json($tiles['attribution'])}).addTo(map);
    var $ = function (id) { return document.getElementById(id); };
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }

    function place(which, lat, lng, label) {
        points[which] = {lat: lat, lng: lng, line1: label};
        if (markers[which]) { markers[which].setLatLng([lat, lng]); }
        else {
            markers[which] = L.marker([lat, lng], {draggable: !(which === 'from' && useStore), title: which === 'from' ? {{ \Illuminate\Support\Js::from(__('Pickup')) }} : {{ \Illuminate\Support\Js::from(__('Drop-off')) }}}).addTo(map);
            if (which.indexOf('x') === 0) markers[which].bindTooltip({{ \Illuminate\Support\Js::from(__('Stop')) }}, {permanent: false});
            markers[which].on('dragend', function (e) { var p = e.target.getLatLng(); points[which].lat = p.lat; points[which].lng = p.lng; reset(); });
        }
        var all = Object.keys(markers).map(function (k) { return markers[k].getLatLng(); });
        if (all.length >= 2) { map.fitBounds(L.latLngBounds(all), {padding: [30, 30]}); } else { map.setView([lat, lng], 14); }
        reset();
    }

    // Signed-in customers see their saved places when the box is empty.
    var SAVED = {{ \Illuminate\Support\Js::from(auth()->check() && ! ($embed ?? false) ? collect(app(\App\Modules\Booking\SavedAddresses::class)->list((int) auth()->id()))->take(8)->map(fn ($a) => ['label' => $a['label'], 'line1' => $a['line1'], 'lat' => $a['lat'], 'lng' => $a['lng']])->values() : []) }};
    function suggest(inputId, boxId, which) {
        AddressSearch.attach($(inputId), $(boxId), {
            saved: SAVED,
            onClear: function () { points[which] = null; reset(); },
            near: function () { var c = map.getCenter(); return [c.lat.toFixed(3), c.lng.toFixed(3)]; },
            onPick: function (p) {
                place(which, parseFloat(p.lat), parseFloat(p.lng), p.label);
                if (which === 'to' && useStore) fillStores();
            }
        });
    }
    suggest('qfFrom', 'qfFromSug', 'from');
    suggest('qfTo', 'qfToSug', 'to');
    // Multi-stop: up to three more drop-offs, delivered in the order listed, before the last one.
    function extras() { return Object.keys(points).filter(function (k) { return k.indexOf('x') === 0 && points[k]; }).sort().map(function (k) { return points[k]; }); }
    $('qfAddStop').addEventListener('click', function () {
        if ($('qfExtras').children.length >= MAX_EXTRA) return;
        var k = 'x' + (++extraN), box = document.createElement('div');
        box.className = 'mb-2 qf-addr';
        box.innerHTML = '<div class="d-flex justify-content-between"><label class="qf-l" for="qf' + k + '">' + {{ \Illuminate\Support\Js::from(__('Drop-off on the way')) }} + '</label><button type="button" class="btn btn-link btn-sm p-0 text-danger">' + {{ \Illuminate\Support\Js::from(__('Remove')) }} + '</button></div>'
            + '<input id="qf' + k + '" class="form-control" autocomplete="off" placeholder="' + {{ \Illuminate\Support\Js::from(__('Another drop-off address')) }} + '"><div class="qf-sug" id="qf' + k + 'Sug"></div>';
        $('qfExtras').appendChild(box);
        suggest('qf' + k, 'qf' + k + 'Sug', k);
        box.querySelector('button').addEventListener('click', function () {
            delete points[k]; if (markers[k]) { map.removeLayer(markers[k]); delete markers[k]; }
            box.remove(); $('qfAddStop').hidden = false; reset();
        });
        $('qfAddStop').hidden = $('qfExtras').children.length >= MAX_EXTRA;
        $('qf' + k).focus();
    });
    $('qfLocate').addEventListener('click', function () {
        var b = this; b.disabled = true; b.textContent = {{ \Illuminate\Support\Js::from(__('Finding you…')) }};
        AddressSearch.locate(function (p) {
            b.disabled = false; b.innerHTML = '<i class="ri-crosshair-2-line"></i> ' + {{ \Illuminate\Support\Js::from(__('Use my location')) }};
            $('qfFrom').value = p.label || {{ \Illuminate\Support\Js::from(__('My location (check the pin)')) }};
            place('from', p.lat, p.lng, p.label || {{ \Illuminate\Support\Js::from(__('Pinned location')) }});
        }, function (m) { b.disabled = false; b.innerHTML = '<i class="ri-crosshair-2-line"></i> ' + {{ \Illuminate\Support\Js::from(__('Use my location')) }}; error(m); });
    });

    // "I'll drop it at a store": the trip starts at the chosen store; nearest to the drop-off first.
    function km(a, b) { var r = Math.PI / 180, x = (b.lng - a.lng) * r * Math.cos((a.lat + b.lat) * r / 2), y = (b.lat - a.lat) * r; return Math.sqrt(x * x + y * y) * 6371; }
    function fillStores() {
        var sel = $('qfStore'); if (!sel) return;
        var keep = sel.value, list = CENTRES.slice();
        if (points.to) list.sort(function (a, b) { return km(a, points.to) - km(b, points.to); });
        sel.innerHTML = list.map(function (c) { return '<option value="' + esc(c.id) + '">' + esc(c.name) + ' · ' + esc(c.address) + (points.to ? ' (' + {{ \Illuminate\Support\Js::from(__(':km km away')) }}.replace(':km', km(c, points.to).toFixed(1)) + ')' : '') + '</option>'; }).join('');
        if (keep) sel.value = keep;
        pickStore();
    }
    function pickStore() {
        var c = CENTRES.filter(function (x) { return x.id === $('qfStore').value; })[0];
        if (!c) return;
        $('qfStoreHours').textContent = c.hours ? {{ \Illuminate\Support\Js::from(__('Open')) }} + ' ' + c.hours : '';
        // Storage offered by this store: none, or 1..max days at its daily price.
        var sb = $('qfStorageBox'), ss = $('qfStorage');
        if (sb && ss) {
            sb.hidden = !c.storage; ss.innerHTML = '<option value="0">' + {{ \Illuminate\Support\Js::from(__('No, send it out straight away')) }} + '</option>';
            if (c.storage) for (var d = 1; d <= c.storage.max_days; d++) { var o = document.createElement('option'); o.value = d; o.textContent = (d === 1 ? {{ \Illuminate\Support\Js::from(__('1 day')) }} : {{ \Illuminate\Support\Js::from(__(':n days')) }}.replace(':n', d)) + ' (' + {{ \Illuminate\Support\Js::from(__(':price a day')) }}.replace(':price', c.storage.daily_text) + ')'; ss.appendChild(o); }
        }
        place('from', c.lat, c.lng, c.name + ', ' + c.address);
    }
    document.querySelectorAll('input[name="qfFirst"]').forEach(function (r) {
        r.addEventListener('change', function () {
            useStore = val('qfFirst') === 'store';
            $('qfStoreBox').hidden = !useStore; $('qfFromBox').hidden = useStore;
            if ($('qfWhatBox')) $('qfWhatBox').hidden = useStore;
            points.from = null; if (markers.from) { map.removeLayer(markers.from); delete markers.from; }
            if (useStore) fillStores(); else $('qfFrom').value = '';
            reset();
        });
    });
    if ($('qfStore')) $('qfStore').addEventListener('change', pickStore);
    // Abroad: the price form asks for the country and address there instead of a pin; the trip runs to our export hub.
    function laneNote() {
        var l = LANES.filter(function (x) { return String(x.id) === $('qfLane').value; })[0]; if (!l) return;
        $('qfAbNote').textContent = (l.duties === 'sender' ? {{ \Illuminate\Support\Js::from(__('Estimated duties are included in the price.')) }} : {{ \Illuminate\Support\Js::from(__('The receiver pays any duties on arrival.')) }})
            + ' ' + {{ \Illuminate\Support\Js::from(__('Up to :kg kg.')) }}.replace(':kg', l.max_kg) + (l.not_allowed ? ' ' + {{ \Illuminate\Support\Js::from(__('Not allowed:')) }} + ' ' + l.not_allowed : '');
    }
    document.querySelectorAll('input[name="qfWhere"]').forEach(function (r) { r.addEventListener('change', function () {
        abroad = val('qfWhere') === 'abroad';
        $('qfAbroadBox').hidden = !abroad; $('qfToBox').hidden = abroad; $('qfAddStop').hidden = abroad || $('qfExtras').children.length >= MAX_EXTRA; $('qfExtras').hidden = abroad;
        if (abroad) laneNote();
        reset();
    }); });
    if ($('qfLane')) { $('qfLane').addEventListener('change', function () { laneNote(); reset(); }); }
    ['qfAbLine', 'qfAbCity', 'qfAbPost', 'qfAbKg', 'qfAbVal'].forEach(function (id) { if ($(id)) $(id).addEventListener('input', reset); });
    ['qfStorage', 'qfItemsOk', 'qfKindParcel', 'qfKindDoc', 'qfHelpers'].forEach(function (id) { if ($(id)) $(id).addEventListener('change', reset); });
    // Furniture: offer a second person and pick the large size; stores take parcels only.
    document.querySelectorAll('input[name="qfWhat"]').forEach(function (r) { r.addEventListener('change', function () {
        var w = val('qfWhat'); if ($('qfHelpersBox')) $('qfHelpersBox').hidden = w !== 'furniture';
        if (w === 'furniture' && $('qfZlarge')) $('qfZlarge').checked = true;
        reset();
    }); });

    function val(name) { var el = document.querySelector('input[name="' + name + '"]:checked'); return el ? el.value : null; }
    document.querySelectorAll('input[name="qfService"]').forEach(function (r) { r.addEventListener('change', function () { $('qfAt').hidden = val('qfService') !== 'scheduled'; reset(); }); });
    document.querySelectorAll('#qfCard input').forEach(function (el) { if (el.type !== 'text') el.addEventListener('change', reset); });

    function reset() { $('qfResult').hidden = true; $('qfErr').hidden = true; }
    function error(m) { $('qfErr').textContent = m; $('qfErr').hidden = false; }

    $('qfGo').addEventListener('click', function () {
        if (!points.from) return error(useStore ? {{ \Illuminate\Support\Js::from(__('Choose a store.')) }} : {{ \Illuminate\Support\Js::from(__('Choose the pickup address from the list.')) }});
        if (abroad && (!$('qfAbLine').value.trim() || !$('qfAbCity').value.trim())) return error({{ \Illuminate\Support\Js::from(__('Enter the address and city abroad.')) }});
        if (abroad && !$('qfAbVal').value) return error({{ \Illuminate\Support\Js::from(__('Enter the value of what is inside, for customs.')) }});
        if (!abroad && !points.to) return error({{ \Illuminate\Support\Js::from(__('Choose the drop-off address from the list.')) }});
        if (val('qfService') === 'scheduled' && !$('qfAt').value) return error({{ \Illuminate\Support\Js::from(__('Choose the pickup date and time.')) }});
        getPrice(null);
    });
    // Bot check (Cloudflare Turnstile): only after several prices from one visitor; the server says when.
    var BOT_KEY = @json(\App\Support\BotCheck::enabled() ? (string) config('services.turnstile.site_key') : null);
    function challenge() {
        if (!BOT_KEY) return error({{ \Illuminate\Support\Js::from(__('Too many price checks. Try again in a few minutes.')) }});
        var box = $('qfBot'); box.hidden = false; box.innerHTML = '';
        var go = function () { window.turnstile.render(box, {sitekey: BOT_KEY, callback: function (t) { box.hidden = true; getPrice(t); }}); };
        if (window.turnstile) return go();
        var s = document.createElement('script'); s.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js'; s.async = true; s.onload = go; document.head.appendChild(s);
    }
    function getPrice(token) {
        var body = {pickup: useStore ? null : points.from, dropoff_centre: useStore ? $('qfStore').value : null, package_type: useStore ? val('qfKind') : null, storage_days: useStore && $('qfStorage') && !$('qfStorageBox').hidden ? parseInt($('qfStorage').value || '0', 10) : 0, items_ok: useStore ? $('qfItemsOk').checked : null, dropoff: abroad ? null : points.to, stops: abroad ? [] : extras(), abroad: abroad ? {lane: parseInt($('qfLane').value, 10), line1: $('qfAbLine').value.trim(), city: $('qfAbCity').value.trim(), postal_code: $('qfAbPost').value.trim(), weight_kg: $('qfAbKg').value ? parseFloat($('qfAbKg').value) : null, declared: $('qfAbVal').value ? parseFloat($('qfAbVal').value) : 0} : null, item_kind: useStore ? 'parcel' : (val('qfWhat') || 'parcel'), helpers: !!($('qfHelpers') && $('qfHelpers').checked && val('qfWhat') === 'furniture'), service: val('qfService'), size: val('qfSize'), fragile: $('qfFragile').checked, vehicle: val('qfVehicle'), pickup_at: val('qfService') === 'scheduled' ? $('qfAt').value : null, cf_token: token};
        $('qfGo').disabled = true; $('qfGo').textContent = {{ \Illuminate\Support\Js::from(__('Working out your price…')) }}; reset();
        fetch(API, {method: 'POST', headers: {'Accept': 'application/json', 'Content-Type': 'application/json'}, body: JSON.stringify(body)})
            .then(function (r) { return r.json().then(function (j) { return {ok: r.ok, j: j}; }); })
            .then(function (res) {
                if (!res.ok && res.j.error === 'challenge') return challenge();
                if (!res.ok) return error(res.j.message || {{ \Illuminate\Support\Js::from(__('We could not price this. Check the addresses.')) }});
                var q = res.j;
                $('qfTotal').textContent = q.total_text;
                $('qfTrip').innerHTML = q.abroad
                    ? esc({{ \Illuminate\Support\Js::from(__('To :country')) }}.replace(':country', q.abroad.country_name)) + '<br>' + esc({{ \Illuminate\Support\Js::from(__(':days days')) }}.replace(':days', q.abroad.days[0] === q.abroad.days[1] ? q.abroad.days[0] : q.abroad.days[0] + '–' + q.abroad.days[1]))
                    : esc(q.distance_km) + ' km<br>' + esc({{ \Illuminate\Support\Js::from(__('about :min min drive')) }}.replace(':min', q.duration_min));
                $('qfLines').innerHTML = q.lines.map(function (l) { return '<div class="qf-line"><span>' + esc(l.label) + '</span><span>' + esc(l.text) + '</span></div>'; }).join('')
                    + (q.tax ? '<div class="qf-line"><span>' + esc(q.tax_name) + '</span><span>' + esc(formatMoney(q.tax)) + '</span></div>' : '');
                $('qfValid').textContent = {{ \Illuminate\Support\Js::from(__('This price is held for 10 minutes.')) }} + (q.pickup_at ? ' ' + {{ \Illuminate\Support\Js::from(__('Pickup :when.')) }}.replace(':when', new Date(q.pickup_at).toLocaleString({{ \Illuminate\Support\Js::from(str_replace('_', '-', app()->getLocale())) }} )) : '');
                $('qfBook').href = BOOK + '/' + encodeURIComponent(q.quote);
                $('qfResult').hidden = false;
                if (window.cbTrack) window.cbTrack('price_shown', {service: body.service, size: body.size});
            })
            .catch(function () { error({{ \Illuminate\Support\Js::from(__('We could not reach the server. Try again.')) }}); })
            .finally(function () { $('qfGo').disabled = false; $('qfGo').textContent = {{ \Illuminate\Support\Js::from(__('Get my price')) }}; });
    }
    $('qfBook').addEventListener('click', function () { if (window.cbTrack) window.cbTrack('book_clicked'); });
    function formatMoney(minor) { return @json(\App\Support\Money::symbol()) + (minor / 100).toLocaleString(@json((string) config('region.locale')), {minimumFractionDigits: 2, maximumFractionDigits: 2}); }
})();
</script>
@endif
