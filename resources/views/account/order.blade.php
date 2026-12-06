@extends('layouts.master')

@section('content')
@php $naira = fn ($k) => Money::symbol().number_format(((int) $k) / 100, ((int) $k) % 100 ? 2 : 0); @endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">
    <x-cb.hero :title="'Order '.$s->order_number" icon="ri-shopping-bag-3-line" :subtitle="$s->provider.' · tracking '.$s->tracking_code" :back="route('account.orders')" back-label="Orders">
        <x-slot:pills><span class="cb-meta-pill">{{ str_replace('_', ' ', $s->status) }}</span><span class="cb-meta-pill">{{ $naira($s->total) }}</span><span class="cb-meta-pill"><a class="text-reset" href="{{ route('account.help', ['order' => $s->public_id]) }}"><i class="ri-customer-service-2-line"></i> Get help with this order</a></span></x-slot:pills>
        <x-slot:actions><a href="{{ route('account.order.receipt', $s->public_id) }}" class="action-btn btn-primary-cb"><i class="ri-download-2-line"></i>Receipt (PDF)</a></x-slot:actions>
    </x-cb.hero>
    @include('account._flash')

    <div class="row g-3">
        <div class="col-lg-7">
            @if($storage)
            <x-cb.card title="Storage at {{ $storage['store'] }}" icon="ri-archive-drawer-line" class="mb-3">
                <p class="small mb-2">{{ $storage['days'] }} {{ $storage['days'] === 1 ? 'day' : 'days' }} of storage.
                    @if($storage['storing'])The store keeps it until {{ \Illuminate\Support\Carbon::parse($storage['until'])->setTimezone(config('app.timezone'))->format('D j M, g:i a') }}, then it goes out for delivery.
                    @elseif(! $storage['until'])Storage starts when you hand it in at the store.@endif</p>
                @if($storage['can_release'])
                <form method="POST" action="{{ route('account.order.release', $s->public_id) }}" onsubmit="return confirm('Deliver it now? Unused storage days are not refunded.')">@csrf
                    <button class="btn btn-sm btn-primary">Deliver now</button></form>
                @endif
            </x-cb.card>
            @endif
            @if($abroad ?? null)
            <x-cb.card :title="__('Going to :country', ['country' => $abroad['country']])" icon="ri-global-line" class="mb-3">
                <div class="d-flex flex-wrap gap-1 mb-2">@foreach($abroad['steps'] as $st)<span class="badge {{ $st['done'] ? 'bg-success-subtle text-success' : 'bg-light text-muted' }}">{{ $st['label'] }}</span>@endforeach</div>
                @if($abroad['stage'] === 'customs_hold')<div class="alert alert-warning small py-2 mb-2">{{ __('Held at customs') }}: {{ $abroad['note'] }}</div>@elseif($abroad['note'])<p class="small mb-1">{{ $abroad['note'] }}</p>@endif
                <p class="small text-muted mb-0">{{ __('To') }} {{ $abroad['receiver'] }}@if($abroad['tracking']) · {{ $abroad['carrier'] }} {{ __('tracking') }}: <strong>{{ $abroad['tracking'] }}</strong>@endif</p>
            </x-cb.card>
            @endif
            @include('partials.booking-details', ['bookingShipmentId' => $s->id])
            @include('partials.proofs')
            @if($canConfirm)
            <x-cb.card title="Delivered. Is everything right?" icon="ri-checkbox-circle-line" class="mb-3">
                <p class="small text-muted">Confirming pays the provider. If something is wrong, report it instead and we hold the money while we look into it.</p>
                <form method="POST" action="{{ route('account.order.confirm', $s->public_id) }}">@csrf
                    <label class="form-label small">Rate the provider <span class="text-muted">(optional)</span></label>
                    <select name="rating" class="form-select mb-2"><option value="">No rating</option>@foreach([5 => '5 - Excellent', 4 => '4 - Good', 3 => '3 - Okay', 2 => '2 - Poor', 1 => '1 - Bad'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    <input name="comment" class="form-control mb-2" placeholder="Say a few words (optional)" maxlength="500">
                    <button class="btn btn-success w-100">Yes, confirm and pay</button>
                </form>
                <hr>
                <form method="POST" action="{{ route('account.order.object', $s->public_id) }}">@csrf
                    <label class="form-label small">Something is wrong</label>
                    <select name="type" class="form-select mb-2" required>@foreach(['damage' => 'Item damaged', 'lost' => 'Item lost or missing', 'quality' => 'Not what I asked for', 'late' => 'Very late', 'price' => 'Charged wrongly', 'driver_conduct' => 'Rider behaviour', 'fraud' => 'Suspected fraud'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    <textarea name="reason" rows="3" class="form-control mb-2" placeholder="Tell us what happened (at least 10 characters)" minlength="10" maxlength="1000" required></textarea>
                    <button class="btn btn-outline-danger w-100">Report a problem</button>
                </form>
            </x-cb.card>
            @endif

            @if($canRate)
            <x-cb.card title="Rate this delivery" icon="ri-star-line" class="mb-3">
                <form method="POST" action="{{ route('account.order.rate', $s->public_id) }}">@csrf
                    <select name="rating" class="form-select mb-2" required>@foreach([5 => '5 - Excellent', 4 => '4 - Good', 3 => '3 - Okay', 2 => '2 - Poor', 1 => '1 - Bad'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    <input name="comment" class="form-control mb-2" placeholder="Say a few words (optional)" maxlength="500">
                    <button class="btn btn-primary w-100">Send rating</button>
                </form>
            </x-cb.card>
            @endif

            @if(!empty($links['customer']))
            <x-cb.card title="Follow your delivery" icon="ri-map-pin-time-line" class="mb-3">
                <a class="btn btn-primary w-100 mb-2" target="_blank" rel="noopener" href="{{ route('track', $links['customer']) }}">Open live map</a>
                @if(!empty($links['recipient']))
                <label class="form-label small">Send this link to the person receiving the goods</label>
                <input class="form-control form-control-sm" readonly onclick="this.select()" value="{{ route('track', $links['recipient']) }}">
                @endif
            </x-cb.card>
            @endif

            <x-cb.card title="Progress" icon="ri-time-line" :flush="true">
                <table class="table mb-0"><tbody>
                @forelse($timeline as $e)<tr><td>{{ ucfirst(str_replace('_', ' ', $e->type)) }}</td><td class="small text-muted text-end">{{ \Illuminate\Support\Carbon::parse($e->created_at)->format('d M H:i') }}</td></tr>
                @empty<tr><td class="text-center text-muted py-3">Waiting to start.</td></tr>@endforelse
                </tbody></table>
            </x-cb.card>
        </div>

        <div class="col-lg-5">
            @if($code)
            <x-cb.card title="Delivery code" icon="ri-key-2-line" class="mb-3">
                <div class="display-6 fw-bold text-center letter-spacing" style="letter-spacing:.3em">{{ $code }}</div>
                <div class="small text-muted text-center">Give this to the person receiving the goods, only when they have the parcel. The rider needs it to finish the delivery. It works once.</div>
                <form method="post" action="{{ route('account.order.code', $s->public_id) }}" class="text-center mt-2">@csrf<button class="btn btn-sm btn-link">Shared it with the wrong person? Get a new code</button></form>
            </x-cb.card>
            @endif
            @if(!empty($agreedProofs))
            <x-cb.card title="How the hand-over is confirmed" icon="ri-shield-check-line" class="mb-3">
                <ul class="small mb-0">@foreach($agreedProofs as $p)<li>{{ $p }}</li>@endforeach</ul>
                <div class="small text-muted mt-1">Agreed with the provider. The rider cannot finish without these.</div>
            </x-cb.card>
            @endif
            @if(in_array($s->status, ['failed_attempt', 'returning', 'returned'], true))
            <x-cb.card title="We could not deliver" icon="ri-error-warning-line" class="mb-3">
                <p class="small mb-0">{{ $s->status === 'returning' ? 'The rider could not hand the parcel over and is taking it back to the pickup address.' : ($s->status === 'returned' ? 'The parcel has been returned to the pickup address.' : 'The rider could not hand the parcel over, so this delivery has ended.') }} Your payment was settled under the terms below.</p>
            </x-cb.card>
            @endif
            <x-cb.card title="If a delivery fails" icon="ri-file-list-3-line" class="mb-3">
                @foreach($terms as $line)<p class="small mb-2">{{ $line }}</p>@endforeach
            </x-cb.card>
            @if(!empty($preview['cancellable']))
            <x-cb.card title="Need to cancel?" icon="ri-close-circle-line">
                <p class="small mb-2">Cancelling now costs <strong>{{ $naira($preview['fee'] ?? 0) }}</strong>. The rest is refunded to your wallet.</p>
                <form method="POST" action="{{ route('account.order.cancel', $s->public_id) }}" onsubmit="return confirm('Cancel this order?')">@csrf
                    <select name="reason" class="form-select mb-2" required><option value="">Why?</option>@foreach(['changed_mind' => 'I changed my mind', 'wrong_details' => 'Wrong details', 'too_slow' => 'Taking too long', 'other' => 'Other'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    <button class="btn btn-outline-danger w-100">Cancel order</button>
                </form>
            </x-cb.card>
            @endif
        </div>
    </div>
</div></div></div>
@endsection
