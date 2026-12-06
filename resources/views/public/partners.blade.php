@extends('public._layout', ['title' => __('Become a drop-off partner').' · '.$brand['name'], 'description' => __('Earn on every parcel senders drop at your store. Apply to become a drop-off point.')])
@section('content')
<section style="background: linear-gradient(135deg, var(--brand2), var(--brand));" class="text-white">
    <div class="container py-5" style="max-width: 980px">
        <h1 class="display-6 fw-bold">{{ __('Become a drop-off partner') }}</h1>
        <p class="lead opacity-75 mb-0">{{ __('Let senders hand in parcels at your counter. A driver collects them, and you earn on every parcel, with more people walking through your door.') }}</p>
    </div>
</section>
<div class="container py-4" style="max-width: 980px">
    <div class="row g-4">
        <div class="col-lg-4">
            <div class="pub-card">
                <h2 class="h6 fw-bold">{{ __('How it works') }}</h2>
                <ol class="small text-muted ps-3 mb-0">
                    <li class="mb-2">{{ __('A sender books online and chooses your store.') }}</li>
                    <li class="mb-2">{{ __('They bring the parcel. You type its code on the counter screen.') }}</li>
                    <li class="mb-2">{{ __('A driver collects it, usually the same day. You mark it handed over.') }}</li>
                    <li>{{ __('You\'re paid your commission every month.') }}</li>
                </ol>
            </div>
        </div>
        <div class="col-lg-8">
            @if($sent)
                <div class="pub-card text-center py-5">
                    <div class="display-6">✓</div>
                    <h2 class="h4 fw-bold">{{ __('Thanks, we\'ve got your application.') }}</h2>
                    <p class="text-muted mb-0">{{ __('We\'ll be in touch within a few business days. Once you\'re approved, you\'ll get an email to sign in to your counter screen.') }}</p>
                </div>
            @else
            <form method="post" action="{{ route('partners.store') }}" class="pub-card" id="pform">
                @csrf
                @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
                <input type="text" name="website" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">
                <div class="row g-3">
                    <div class="col-md-7"><label class="form-label small fw-semibold" for="bn">{{ __('Business name') }}</label><input id="bn" name="business_name" class="form-control" required maxlength="120" value="{{ old('business_name') }}"></div>
                    <div class="col-md-5"><label class="form-label small fw-semibold" for="bt">{{ __('Type of business') }}</label>
                        <select id="bt" name="business_type" class="form-select"><option value="">{{ __('Choose…') }}</option>@foreach($types as $k => $v)<option value="{{ $k }}" @selected(old('business_type') === $k)>{{ __($v) }}</option>@endforeach</select></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold" for="cn">{{ __('Your name') }}</label><input id="cn" name="contact_name" class="form-control" required maxlength="120" value="{{ old('contact_name') }}"></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold" for="ph">{{ __('Phone') }}</label><input id="ph" name="phone" type="tel" class="form-control" required maxlength="24" placeholder="{{ config('region.phone_example') }}" value="{{ old('phone') }}"></div>
                    <div class="col-12"><label class="form-label small fw-semibold" for="em">{{ __('Email') }}</label><input id="em" name="email" type="email" class="form-control" required maxlength="160" value="{{ old('email') }}"><div class="form-text">{{ __('We\'ll send your sign-in to this address.') }}</div></div>
                    <div class="col-12 position-relative"><label class="form-label small fw-semibold" for="ad">{{ __('Store address') }}</label><input id="ad" name="line1" class="form-control" required maxlength="200" autocomplete="off" value="{{ old('line1') }}" placeholder="{{ __('Street and number') }}">
                        <div id="adSug" class="list-group position-absolute w-100 shadow-sm" style="z-index:10; display:none"></div></div>
                    <div class="col-md-5"><label class="form-label small fw-semibold" for="ci">{{ __('City') }}</label><input id="ci" name="city" class="form-control" required maxlength="80" value="{{ old('city') }}"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold" for="sd">{{ __(config('region.subdivision_label', 'Province')) }}</label>
                        <select id="sd" name="subdivision" class="form-select"><option value=""></option>@foreach($subdivisions as $k => $v)<option value="{{ $k }}" @selected(old('subdivision') === $k)>{{ $v }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold" for="pc">{{ __('Postal code') }}</label><input id="pc" name="postal_code" class="form-control text-uppercase" maxlength="12" value="{{ old('postal_code') }}"></div>
                    <input type="hidden" name="lat" id="lat" value="{{ old('lat') }}"><input type="hidden" name="lng" id="lng" value="{{ old('lng') }}">
                    <div class="col-12"><label class="form-label small fw-semibold" for="oh">{{ __('Opening hours') }}</label><input id="oh" name="opening_hours" class="form-control" maxlength="160" placeholder="{{ __('e.g. Mon–Sat 9am–9pm, Sun 11am–6pm') }}" value="{{ old('opening_hours') }}"></div>
                    <div class="col-12"><label class="form-label small fw-semibold" for="ms">{{ __('Anything else? (optional)') }}</label><textarea id="ms" name="message" class="form-control" rows="3" maxlength="1000">{{ old('message') }}</textarea></div>
                    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="consent" value="1" id="cs" @checked(old('consent')) required><label class="form-check-label small" for="cs">{{ __('You can contact me by email, phone or text about this application.') }}</label></div></div>
                </div>
                <button class="btn btn-brand btn-lg w-100 mt-4">{{ __('Send my application') }}</button>
            </form>
            @endif
        </div>
    </div>
</div>
@unless($sent)
@include('partials.address-search')
<script>
(function () {
    AddressSearch.attach(document.getElementById('ad'), document.getElementById('adSug'), {
        item: 'button', itemClass: 'list-group-item list-group-item-action small',
        onClear: function () { document.getElementById('lat').value = ''; document.getElementById('lng').value = ''; },
        onPick: function (p) {
            document.getElementById('ad').value = (p.label || '').split(',')[0];
            if (p.city) document.getElementById('ci').value = p.city;
            if (p.postal_code) document.getElementById('pc').value = p.postal_code;
            document.getElementById('lat').value = p.lat; document.getElementById('lng').value = p.lng;
        }
    });
})();
</script>
@endunless
@endsection
