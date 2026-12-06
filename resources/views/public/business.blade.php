@extends('public._layout', ['title' => __('Business plans').' · '.$brand['name'], 'description' => __('Monthly delivery plans for businesses: deliveries included, priority dispatch, live tracking and one fixed monthly price.')])
@section('content')
<section style="background: linear-gradient(135deg, var(--brand2), var(--brand));" class="text-white">
    <div class="container py-5 text-center" style="max-width: 860px">
        <h1 class="display-6 fw-bold">{{ __('Plans for businesses') }}</h1>
        <p class="lead opacity-75 mb-0">{{ __('A monthly plan with deliveries included. Book on the website or the app, track every parcel, and pay one fixed amount.') }}</p>
    </div>
</section>
<div class="container py-5" style="max-width: 1100px">
    <div class="row g-4 justify-content-center">
        @forelse($plans as $p)
            <div class="col-md-6 col-lg-4">
                <div class="pub-card h-100 d-flex flex-column {{ $p['priority'] && ! $p['contact_only'] ? 'border border-2' : '' }}" @if($p['priority'] && ! $p['contact_only']) style="border-color: var(--brand) !important" @endif>
                    <div class="d-flex justify-content-between align-items-start">
                        <h2 class="h4 fw-bold mb-1">{{ $p['name'] }}</h2>
                        @if($p['priority'] && ! $p['contact_only'])<span class="badge" style="background: var(--brand)">{{ __('Most popular') }}</span>@endif
                    </div>
                    <p class="text-muted small">{{ $p['tagline'] }}</p>
                    @if($p['contact_only'])
                        <div class="fs-3 fw-bold mb-3">{{ __('Custom pricing') }}</div>
                    @else
                        <div class="mb-1"><span class="display-6 fw-bold">{{ $p['price_text'] }}</span><span class="text-muted">{{ __('/month') }}</span></div>
                        <div class="small text-muted mb-3">{{ __(':n deliveries included', ['n' => $p['included']]) }}{{ $p['overage_text'] ? __(', then :price each', ['price' => $p['overage_text']]) : '' }}</div>
                    @endif
                    <ul class="list-unstyled small flex-grow-1">
                        @foreach($p['features'] as $f)<li class="mb-2">✓ {{ $f }}</li>@endforeach
                        @if($p['max_km'] && ! $p['contact_only'])<li class="mb-2 text-muted">{{ __('Covers trips up to :km km', ['km' => $p['max_km']]) }}</li>@endif
                    </ul>
                    @if($p['contact_only'])
                        @if($salesEmail)<a class="btn btn-outline-dark w-100" href="mailto:{{ $salesEmail }}?subject={{ rawurlencode($p['name'].' plan') }}">{{ __('Talk to us') }}</a>@endif
                        @if($salesPhone)<div class="small text-center mt-2">{{ __('or call :phone', ['phone' => \App\Support\Phone::display($salesPhone)]) }}</div>@endif
                    @else
                        <a class="btn btn-brand w-100" href="{{ route('account.plan', ['plan' => $p['code']]) }}">{{ __('Choose :plan', ['plan' => $p['name']]) }}</a>
                    @endif
                </div>
            </div>
        @empty
            <div class="col-12 text-center text-muted">{{ __('Business plans are coming soon.') }}</div>
        @endforelse
    </div>
    <div class="pub-card mt-4 d-flex flex-wrap justify-content-between align-items-center gap-2"><div><strong>{{ __('Selling online?') }}</strong> <span class="text-muted">{{ __('Connect your shop: prices at checkout, bookings from your orders and live tracking for your customers.') }}</span></div><a class="btn btn-outline-dark" href="{{ route('register', ['as' => 'merchant']) }}">{{ __('Connect my shop') }}</a></div>
    <div class="text-center small text-muted mt-4">{{ config('region.country') === 'CA' ? __('The monthly fee is taken from your account wallet, which you can top up by card or Interac e-Transfer.') : __('The monthly fee is taken from your account wallet, which you can top up by card.') }} {{ __('Cancel any time; your plan runs to the end of the month you paid for.') }}</div>
</div>
@endsection
