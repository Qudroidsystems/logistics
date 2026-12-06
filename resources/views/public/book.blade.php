@extends('public._layout', ['title' => __('Book your delivery'), 'noindex' => true])
@section('content')
@php
    $svc = collect($options['services'])->firstWhere('code', $q['service']);
    $size = collect($options['sizes'])->firstWhere('code', $q['size']);
    $veh = collect($options['vehicles'])->firstWhere('code', $q['vehicle']);
    $tz = config('app.timezone');
    $at = $q['pickup_at'] ? \Illuminate\Support\Carbon::parse($q['pickup_at'])->setTimezone($tz) : null;
    $expired = \Illuminate\Support\Carbon::parse($q['expires_at'])->isPast();
@endphp
<div class="container py-4" style="max-width: 960px">
    <a href="{{ route('landing') }}" class="text-decoration-none small">&larr; {{ __('Change the addresses') }}</a>
    <h1 class="h3 fw-bold mt-2 mb-3">{{ __('Book your delivery') }}</h1>

    @foreach(['error' => 'danger', 'info' => 'info', 'success' => 'success'] as $k => $c)
        @if(session($k))<div class="alert alert-{{ $c }}">{{ session($k) }}</div>@endif
    @endforeach
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    @if($q['booked'])
        <div class="alert alert-success">{{ __('This price has already been booked.') }} <a href="{{ route('account.dashboard') }}">{{ __('See your deliveries') }}</a>.</div>
    @else
    <div class="row g-4">
        <div class="col-lg-7 order-2 order-lg-1">
            <form method="post" action="{{ route('book.store', $q['quote']) }}" class="pub-card" onsubmit="if (window.cbTrack) window.cbTrack('booking_submitted', {mode: (event.submitter && event.submitter.value) || 'instant'})">
                @csrf
                @guest
                    <div class="d-flex justify-content-between align-items-baseline">
                        <h2 class="h6 fw-bold text-uppercase text-muted">{{ __('About you') }}</h2>
                        <a class="small" href="{{ route('login') }}">{{ __('Have an account? Sign in') }}</a>
                    </div>
                    @if(session('sign_in'))<div class="alert alert-info small py-2">{{ __('That email already has an account.') }} <a href="{{ route('login') }}">{{ __('Sign in') }}</a> {{ __('and you\'ll come straight back to this price.') }}</div>@endif
                    <div class="row g-2 mb-1">
                        <div class="col-12"><label class="form-label small fw-semibold" for="gn">{{ __('Your name') }}</label><input id="gn" name="guest_name" class="form-control" required maxlength="120" autocomplete="name" value="{{ old('guest_name') }}"></div>
                        <div class="col-sm-6"><label class="form-label small fw-semibold" for="ge">{{ __('Email') }}</label><input id="ge" name="guest_email" type="email" class="form-control" required maxlength="160" autocomplete="email" value="{{ old('guest_email') }}"></div>
                        <div class="col-sm-6"><label class="form-label small fw-semibold" for="gp">{{ __('Mobile') }}</label><input id="gp" name="guest_phone" type="tel" class="form-control" required maxlength="24" autocomplete="tel" placeholder="{{ config('region.phone_example') }}" value="{{ old('guest_phone') }}"></div>
                    </div>
                    <div class="form-text mb-2">{{ __('No password needed now: we\'ll email you a link to set one, so you can track this delivery and book again.') }}</div>
                    <div class="form-check small"><input class="form-check-input" type="checkbox" name="terms" value="1" id="gt" @checked(old('terms')) required><label class="form-check-label" for="gt">{!! __('I accept the :terms and :privacy.', ['terms' => '<a href="'.e(route('terms')).'" target="_blank">'.e(__('terms')).'</a>', 'privacy' => '<a href="'.e(route('privacy')).'" target="_blank">'.e(__('privacy policy')).'</a>']) !!}</label></div>
                    <div class="form-check small mb-4"><input class="form-check-input" type="checkbox" name="guest_offers" value="1" id="go" @checked(old('guest_offers'))><label class="form-check-label" for="go">{{ __('Email me occasional offers (you can stop any time).') }}</label></div>
                @endguest
                @if($q['centre'])
                    <h2 class="h6 fw-bold text-uppercase text-muted">{{ __('You drop it at') }}</h2>
                    <div class="p-3 rounded-3 mb-4" style="background:#f1f5f9">
                        <div class="fw-semibold">{{ $q['centre']['name'] }}</div>
                        <div class="small">{{ $q['centre']['address'] }}</div>
                        @if($q['centre']['hours'])<div class="small text-muted">{{ __('Open') }} {{ $q['centre']['hours'] }}</div>@endif
                        <div class="small mt-2">{{ __('After you pay, we\'ll send you a code. Take the parcel to the counter and give them the code. A driver collects it from there.') }}</div>
                        <input type="hidden" name="pickup_name" value="{{ $me?->name }}">
                    </div>
                @else
                <h2 class="h6 fw-bold text-uppercase text-muted">{{ ($q['item_kind'] ?? '') === 'marketplace' ? __('Pickup from the seller') : __('Pickup') }}</h2>
                <p class="small mb-2">{{ $q['pickup']['line1'] ?? '' }}</p>
                @if(($q['item_kind'] ?? '') === 'marketplace')<div class="alert alert-info small py-2">{{ __('Put the seller\'s name and phone here so the driver can reach them. Pay the seller yourself before pickup: drivers don\'t handle payment for the item.') }}</div>@endif
                @if(! empty($q['helpers']))<div class="small text-muted mb-2">{{ __('Two people will come to carry it.') }}</div>@endif
                <div class="row g-2 mb-2">
                    <div class="col-sm-6"><label class="form-label small fw-semibold" for="pn">{{ __('Contact name') }}</label><input id="pn" name="pickup_name" class="form-control" required maxlength="120" value="{{ old('pickup_name', $me?->name) }}" placeholder="{{ $me ? '' : __('Leave empty to use your name') }}" @guest data-optional="1" @endguest></div>
                    <div class="col-sm-6"><label class="form-label small fw-semibold" for="pp">{{ __('Phone') }}</label><input id="pp" name="pickup_phone" type="tel" class="form-control" required maxlength="24" placeholder="{{ config('region.phone_example') }}" value="{{ old('pickup_phone', $me?->phone_number) }}" @guest data-optional="1" @endguest></div>
                </div>
                <textarea name="pickup_instructions" class="form-control mb-4" rows="2" maxlength="300" placeholder="{{ __('Unit, buzzer, where to find the item (optional)') }}">{{ old('pickup_instructions') }}</textarea>
                @endif

                @foreach($q['extra'] ?? [] as $k => $x)
                <h2 class="h6 fw-bold text-uppercase text-muted">{{ __('Drop-off :n on the way', ['n' => $k + 1]) }}</h2>
                <p class="small mb-2">{{ $x['line1'] ?? '' }}</p>
                <div class="row g-2 mb-2">
                    <div class="col-sm-6"><label class="form-label small fw-semibold" for="xn{{ $k }}">{{ __('Recipient name') }}</label><input id="xn{{ $k }}" name="extra[{{ $k }}][name]" class="form-control" required maxlength="120" value="{{ old("extra.$k.name") }}"></div>
                    <div class="col-sm-6"><label class="form-label small fw-semibold" for="xp{{ $k }}">{{ __('Recipient phone') }}</label><input id="xp{{ $k }}" name="extra[{{ $k }}][phone]" type="tel" class="form-control" required maxlength="24" placeholder="{{ config('region.phone_example') }}" value="{{ old("extra.$k.phone") }}"></div>
                </div>
                <textarea name="extra[{{ $k }}][instructions]" class="form-control mb-4" rows="2" maxlength="300" placeholder="{{ __('Notes for the driver (optional)') }}">{{ old("extra.$k.instructions") }}</textarea>
                @endforeach

                @if($q['abroad'])
                @php $ab = $q['abroad']; $reasons = \App\Modules\CrossBorder\CrossBorderService::REASONS; @endphp
                <h2 class="h6 fw-bold text-uppercase text-muted">{{ __('Receiver in :country', ['country' => $ab['country_name']]) }}</h2>
                <p class="small mb-2">{{ $ab['request']['line1'] }}, {{ $ab['request']['city'] }} {{ $ab['request']['postal_code'] }}</p>
                <div class="row g-2 mb-2">
                    <div class="col-sm-4"><label class="form-label small fw-semibold" for="arn">{{ __('Recipient name') }}</label><input id="arn" name="abroad_receiver[name]" class="form-control" required maxlength="120" value="{{ old('abroad_receiver.name') }}"></div>
                    <div class="col-sm-4"><label class="form-label small fw-semibold" for="arp">{{ __('Recipient phone') }}</label><input id="arp" name="abroad_receiver[phone]" type="tel" class="form-control" required maxlength="24" placeholder="+233 …" value="{{ old('abroad_receiver.phone') }}"></div>
                    <div class="col-sm-4"><label class="form-label small fw-semibold" for="are">{{ __('Recipient email') }}</label><input id="are" name="abroad_receiver[email]" type="email" class="form-control" maxlength="160" value="{{ old('abroad_receiver.email') }}"></div>
                </div>
                <div class="small text-muted mb-4">{{ __('We take it to our export hub (:hub), clear it for export and send it on:', ['hub' => $ab['hub']]) }} {{ $ab['carrier'] ?: __('our own trucks') }}, {{ __(':days days', ['days' => $ab['days'][0] === $ab['days'][1] ? $ab['days'][0] : $ab['days'][0].'–'.$ab['days'][1]]) }}. {{ $ab['duties_paid_by'] === 'sender' ? __('Estimated duties are included in the price.') : __('The receiver pays any duties on arrival.') }}</div>

                <h2 class="h6 fw-bold text-uppercase text-muted">{{ __('Customs form') }}</h2>
                <select name="customs[reason]" class="form-select mb-2" aria-label="{{ __('Reason') }}">@foreach($reasons as $k => $l)<option value="{{ $k }}" @selected(old('customs.reason', 'sale') === $k)>{{ __($l) }}</option>@endforeach</select>
                <div class="table-responsive mb-1"><table class="table table-sm mb-0 small">
                    <thead><tr><th>{{ __('What it is') }}</th><th style="width:16%">{{ __('HS code') }}</th><th style="width:10%">{{ __('Qty') }}</th><th style="width:18%">{{ __('Value each') }}</th><th style="width:10%">{{ __('Made in') }}</th></tr></thead>
                    <tbody>
                    @for($n = 0; $n < 4; $n++)
                        <tr><td><input name="customs[items][{{ $n }}][description]" class="form-control form-control-sm" maxlength="120" @if($n === 0) required @endif placeholder="{{ $n === 0 ? __('e.g. cotton T-shirts') : '' }}" value="{{ old("customs.items.$n.description") }}"></td>
                            <td><input name="customs[items][{{ $n }}][hs_code]" class="form-control form-control-sm" maxlength="14" value="{{ old("customs.items.$n.hs_code") }}"></td>
                            <td><input name="customs[items][{{ $n }}][qty]" type="number" min="0" class="form-control form-control-sm" value="{{ old("customs.items.$n.qty", $n === 0 ? 1 : '') }}"></td>
                            <td><input name="customs[items][{{ $n }}][unit_value]" type="number" step="0.01" min="0" class="form-control form-control-sm" placeholder="{{ Money::symbol() }}" value="{{ old("customs.items.$n.unit_value") }}"></td>
                            <td><input name="customs[items][{{ $n }}][origin]" class="form-control form-control-sm text-uppercase" maxlength="2" value="{{ old("customs.items.$n.origin", config('region.country')) }}"></td></tr>
                    @endfor
                    </tbody>
                </table></div>
                <div class="form-text mb-4">{{ __('Describe each kind of item plainly. Customs can hold or return a parcel with a vague or wrong description. The HS code is optional.') }}</div>
                @else
                <h2 class="h6 fw-bold text-uppercase text-muted">{{ count($q['extra'] ?? []) ? __('Last drop-off') : __('Drop-off') }}</h2>
                <p class="small mb-2">{{ $q['dropoff']['line1'] ?? '' }}</p>
                <div class="row g-2 mb-2">
                    <div class="col-sm-6"><label class="form-label small fw-semibold" for="dn">{{ __('Recipient name') }}</label><input id="dn" name="dropoff_name" class="form-control" required maxlength="120" value="{{ old('dropoff_name') }}"></div>
                    <div class="col-sm-6"><label class="form-label small fw-semibold" for="dp">{{ __('Recipient phone') }}</label><input id="dp" name="dropoff_phone" type="tel" class="form-control" required maxlength="24" placeholder="{{ config('region.phone_example') }}" value="{{ old('dropoff_phone') }}"></div>
                </div>
                <textarea name="dropoff_instructions" class="form-control mb-4" rows="2" maxlength="300" placeholder="{{ __('Leave at the door, call on arrival… (optional)') }}">{{ old('dropoff_instructions') }}</textarea>
                @endif

                <h2 class="h6 fw-bold text-uppercase text-muted">{{ __('The item') }}</h2>
                <input name="description" class="form-control mb-3" required maxlength="200" placeholder="{{ __('What are we delivering? e.g. a box of documents') }}" value="{{ old('description') }}">

                @if($q['service'] === 'scheduled')
                    <label class="form-label small fw-semibold" for="at">{{ __('Pickup time') }}</label>
                    <input id="at" type="datetime-local" name="pickup_at" class="form-control mb-1" value="{{ old('pickup_at', $at?->format('Y-m-d\TH:i')) }}">
                    <div class="form-text mb-3">{{ __('Changing the time may change the price; we\'ll show you before you pay.') }}</div>
                @endif

                <button class="btn btn-brand btn-lg w-100 mt-2">{{ __('Continue to payment') }}</button>
                @if(($options['offers'] ?? false) && ! $q['centre'] && ! $q['abroad'])
                    <div class="text-center small text-muted my-2">{{ __('or') }}</div>
                    <button name="mode" value="offers" class="btn btn-outline-dark w-100">{{ __('Get offers from providers instead') }}</button>
                    <div class="small text-muted text-center mt-1">{{ __('Providers set their own price for this trip. You see each offer next to the :price instant price and choose.', ['price' => $q['total_text']]) }}</div>
                @endif
                <div class="small text-muted text-center mt-2">{{ __('You won\'t be charged until you pay on the next page.') }}</div>
            </form>
        </div>

        <div class="col-lg-5 order-1 order-lg-2">
            <div class="pub-card">
                <div class="text-muted small">{{ __('Your price') }}</div>
                <div class="display-6 fw-bold">{{ $q['total_text'] }}</div>
                <div class="small text-muted mb-3">@if($q['abroad']){{ __('To :country', ['country' => $q['abroad']['country_name']]) }} · {{ $q['abroad']['request']['weight_kg'] }} kg @else{{ $q['distance_km'] }} km · {{ __('about :min min drive', ['min' => $q['duration_min']]) }} · {{ $q['city'] }}@endif</div>
                @foreach($q['lines'] as $l)
                    <div class="d-flex justify-content-between small py-1"><span>{{ $l['label'] }}</span><span>{{ $l['text'] }}</span></div>
                @endforeach
                @if($q['tax'])<div class="d-flex justify-content-between small py-1"><span>{{ $q['tax_name'] }}</span><span>{{ Money::format($q['tax'], true) }}</span></div>@endif
                <hr>
                <dl class="row small mb-0">
                    <dt class="col-5 fw-normal text-muted">{{ __('When') }}</dt><dd class="col-7">{{ $svc['label'] ?? $q['service'] }}@if($at)<br>{{ $at->locale(app()->getLocale())->isoFormat('ddd D MMM, LT') }}@endif</dd>
                    <dt class="col-5 fw-normal text-muted">{{ __('Size') }}</dt><dd class="col-7">{{ $size['label'] ?? $q['size'] }}</dd>
                    @if($veh)<dt class="col-5 fw-normal text-muted">{{ __('Vehicle') }}</dt><dd class="col-7">{{ $veh['name'] }}</dd>@endif
                    @if($q['fragile'])<dt class="col-5 fw-normal text-muted">{{ __('Handling') }}</dt><dd class="col-7">{{ __('Fragile') }}</dd>@endif
                </dl>
                <div class="small mt-3 {{ $expired ? 'text-warning' : 'text-muted' }}">
                    {{ $expired ? __('This price has expired. We will check it again when you continue.') : __('Price held until :time.', ['time' => \Illuminate\Support\Carbon::parse($q['expires_at'])->setTimezone($tz)->locale(app()->getLocale())->isoFormat('LT')]) }}
                </div>
            </div>
        </div>
    </div>
    @endif
</div>
@guest
<script>
// Guests: the pickup contact defaults to the person booking, so those two boxes are optional.
document.querySelectorAll('[data-optional="1"]').forEach(function (el) { el.required = false; });
</script>
@endguest
@endsection
