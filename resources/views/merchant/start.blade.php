@extends('layouts.master')

@section('content')
<div class="main-content"><div class="page-content"><div class="container-fluid">
    <x-cb.hero title="Set up your shop" icon="ri-store-3-line" subtitle="Connect your online shop to deliveries: price at checkout, book from your orders, and send your customers live tracking." />
    @include('merchant._flash')
    <div class="row justify-content-center"><div class="col-xl-7 col-lg-9">
        <x-cb.card title="About your shop" icon="ri-information-line">
            <form method="POST" action="{{ route('merchant.start.store') }}" class="row g-3">@csrf
                <div class="col-md-6"><label class="form-label" for="mn">Shop name <span class="text-danger">*</span></label><input id="mn" name="display_name" class="form-control @error('display_name') is-invalid @enderror" required maxlength="120" value="{{ old('display_name') }}">@error('display_name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-md-6"><label class="form-label" for="ml">Registered business name</label><input id="ml" name="legal_name" class="form-control" maxlength="160" value="{{ old('legal_name') }}" placeholder="If different"></div>
                <div class="col-md-6"><label class="form-label" for="mw">Website</label><input id="mw" name="website" type="url" class="form-control @error('website') is-invalid @enderror" maxlength="200" value="{{ old('website') }}" placeholder="https://">@error('website')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-md-6"><label class="form-label" for="mi">What you sell</label><input id="mi" name="industry" class="form-control" maxlength="60" value="{{ old('industry') }}" placeholder="e.g. fashion, electronics, food"></div>
                <div class="col-md-6"><label class="form-label" for="me">Support email <span class="text-danger">*</span></label><input id="me" name="support_email" type="email" class="form-control @error('support_email') is-invalid @enderror" required maxlength="160" value="{{ old('support_email', auth()->user()->email) }}">@error('support_email')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-md-6"><label class="form-label" for="mp">Support phone <span class="text-danger">*</span></label><input id="mp" name="support_phone" type="tel" class="form-control @error('support_phone') is-invalid @enderror" required maxlength="24" value="{{ old('support_phone', auth()->user()->phone_number) }}" placeholder="{{ config('region.phone_example') }}">@error('support_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-md-6"><label class="form-label" for="mo">Orders a month</label><select id="mo" name="monthly_orders" class="form-select"><option value="">Not sure</option>@foreach(['1-50', '51-300', '301-1000', '1000+'] as $o)<option value="{{ $o }}" @selected(old('monthly_orders') === $o)>{{ $o }}</option>@endforeach</select></div>
                <div class="col-12 form-check ms-2"><input class="form-check-input @error('terms') is-invalid @enderror" type="checkbox" name="terms" value="1" id="mt" required><label class="form-check-label" for="mt">I accept the <a href="{{ route('terms') }}" target="_blank">terms</a> for business customers.</label></div>
                <div class="col-12"><button class="btn btn-primary">Create my shop</button></div>
                <div class="col-12 small text-muted">You can try everything with test keys straight away. Live deliveries start once our team has checked your shop. Deliveries are paid from your shop wallet; ask us about monthly invoicing.</div>
            </form>
        </x-cb.card>
    </div></div>
</div></div></div>
@endsection
