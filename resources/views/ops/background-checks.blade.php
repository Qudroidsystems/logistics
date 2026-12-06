@extends('layouts.master')

@section('content')
@php $tz = config('app.timezone'); @endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">
    <x-cb.hero title="Background checks" icon="ri-user-search-line" subtitle="Checks on driver applicants: start one from the application, then record the result (or let a connected service send it)." :back="route('ops.driver-apps')" back-label="Driver applications" />
    @include('partials.flash')
    <div class="cb-banner info mb-3"><i class="ri-information-line"></i><div>
        Service: <strong>{{ $provider === 'manual' ? 'none connected — staff record results by hand' : $provider }}</strong>.
        {{ $required ? 'A clear check is required before approving a driver.' : 'Checks are optional (set BACKGROUND_CHECK_REQUIRED=true to require one).' }}
        A clear result is valid for {{ config('background_checks.valid_months') }} months; you get a reminder 30 days before it runs out.
    </div></div>
    <form method="POST" action="{{ route('ops.driver.bg') }}" class="d-flex flex-wrap gap-2 align-items-center mb-3">@csrf
        <input name="who" class="form-control" style="max-width: 300px" placeholder="Check an existing driver: email or phone" required maxlength="160">
        <div class="form-check small mb-0"><input class="form-check-input" type="checkbox" name="consent" value="1" id="bgw" required><label class="form-check-label" for="bgw">They agreed in writing</label></div>
        <button class="btn btn-outline-primary">Start a check</button>
    </form>
    <ul class="nav nav-pills mb-3">
        @foreach(['open' => 'Waiting for a result', 'renew' => 'To renew', 'all' => 'All'] as $k => $l)
            <li class="nav-item"><a class="nav-link {{ $filter === $k ? 'active' : '' }}" href="{{ route('ops.bg-checks', ['show' => $k]) }}">{{ $l }}</a></li>
        @endforeach
    </ul>
    <x-cb.card title="Checks" icon="ri-list-check-2" :count="count($rows)" :flush="true">
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th>Person</th><th>Status</th><th>Result</th><th>Valid until</th><th>Record the result</th></tr></thead>
            <tbody>
            @forelse($rows as $c)
                <tr>
                    <td><div class="fw-semibold">{{ $c->name }}</div><div class="small text-muted">{{ $c->email }} {{ $c->phone }}</div><div class="small text-muted">{{ $c->driver_application_id ? 'Drive with us applicant' : ($c->subject_operator_id ? 'Provider sign-up: '.$c->subject_name : ($c->company ? 'Driver at '.$c->company : 'Driver')) }}</div><div class="small text-muted">Started {{ \Illuminate\Support\Carbon::parse($c->created_at)->setTimezone($tz)->format('j M Y') }}</div></td>
                    <td><span class="badge {{ $c->status === 'clear' ? 'bg-success' : (in_array($c->status, ['failed', 'consider'], true) ? 'bg-warning text-dark' : 'bg-light text-dark') }}">{{ $statuses[$c->status] ?? $c->status }}</span></td>
                    <td class="small">{{ $c->summary }}
                        @if($c->report_path)<div><a href="{{ route('ops.bg-checks.report', $c->id) }}" target="_blank">Report file</a></div>@endif
                        @if($c->report_url)<div><a href="{{ $c->report_url }}" target="_blank" rel="noopener">Report at the service</a></div>@endif</td>
                    <td class="small">{{ $c->valid_until }}</td>
                    <td style="min-width: 320px">
                        <form method="POST" action="{{ route('ops.bg-checks.record', $c->id) }}" enctype="multipart/form-data" class="row g-1">@csrf
                            <div class="col-5"><select name="status" class="form-select form-select-sm">@foreach(['clear' => 'Clear', 'consider' => 'Needs a look', 'failed' => 'Not passed', 'cancelled' => 'Cancelled'] as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                            <div class="col-7"><input type="file" name="report" class="form-control form-control-sm" accept=".pdf,image/*"></div>
                            <div class="col-9"><input name="summary" class="form-control form-control-sm" maxlength="500" placeholder="What it showed (optional)"></div>
                            <div class="col-3"><button class="btn btn-sm btn-primary w-100">Save</button></div>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-4">Nothing here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </x-cb.card>
</div></div></div>
@endsection
