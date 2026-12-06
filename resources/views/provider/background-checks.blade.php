@extends('layouts.master')

@section('content')
@php $tz = config('app.timezone'); @endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">
    <x-cb.hero title="Background checks" icon="ri-user-search-line" subtitle="Check your drivers and record the results. A clear check is valid for {{ config('background_checks.valid_months') }} months; you get a reminder before it runs out." :back="route('provider.team')" back-label="Team" />
    @include('provider._flash')
    @if($required)
        <div class="cb-banner warn mb-3"><i class="ri-error-warning-line"></i><div>Drivers without a clear, in-date check are not offered jobs on this platform.</div></div>
    @endif
    <x-cb.card title="Your drivers" icon="ri-steering-2-line" :count="count($drivers)" :flush="true">
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th>Driver</th><th>Check</th><th>Valid until</th><th></th></tr></thead>
            <tbody>
            @forelse($drivers as $d)
                @php $c = $latest[$d->id] ?? null; $ok = \App\Modules\Verification\BackgroundChecks\BackgroundCheckService::passes($c); @endphp
                <tr>
                    <td><div class="fw-semibold">{{ $d->name }}</div><div class="small text-muted">{{ $d->email }}</div></td>
                    <td>
                        @if($c)<span class="badge {{ $ok ? 'bg-success' : (in_array($c->status, ['failed', 'consider'], true) ? 'bg-warning text-dark' : 'bg-light text-dark') }}">{{ $statuses[$c->status] ?? $c->status }}</span>
                            @if($c->summary)<div class="small text-muted">{{ $c->summary }}</div>@endif
                            @if($c->report_path && (int) $c->owner_operator_id === (int) $mine)<a class="small" href="{{ route('provider.bg.report', $c->id) }}" target="_blank">Report</a>@endif
                        @else<span class="text-muted small">None yet</span>@endif
                    </td>
                    <td class="small">{{ $c?->valid_until }}</td>
                    <td style="min-width: 320px">
                        @if($c && ! in_array($c->status, ['clear', 'consider', 'failed', 'cancelled'], true) && (int) $c->owner_operator_id === (int) $mine)
                            <form method="POST" action="{{ route('provider.bg.record', $c->id) }}" enctype="multipart/form-data" class="row g-1">@csrf
                                <div class="col-5"><select name="status" class="form-select form-select-sm">@foreach(['clear' => 'Clear', 'consider' => 'Needs a look', 'failed' => 'Not passed', 'cancelled' => 'Cancelled'] as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                                <div class="col-7"><input type="file" name="report" class="form-control form-control-sm" accept=".pdf,image/*"></div>
                                <div class="col-9"><input name="summary" class="form-control form-control-sm" maxlength="500" placeholder="What it showed (optional)"></div>
                                <div class="col-3"><button class="btn btn-sm btn-primary w-100">Save</button></div>
                            </form>
                        @elseif(! $c || ! $ok)
                            <form method="POST" action="{{ route('provider.bg.open', $d->id) }}" class="d-flex gap-2 align-items-center">@csrf
                                <div class="form-check small mb-0"><input class="form-check-input" type="checkbox" name="consent" value="1" id="cs{{ $d->id }}" required><label class="form-check-label" for="cs{{ $d->id }}">They agreed in writing</label></div>
                                <button class="btn btn-sm btn-outline-primary text-nowrap">Start a check</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-center text-muted py-4">No drivers in your team yet.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </x-cb.card>
</div></div></div>
@endsection
