@extends('layouts.master')

@section('content')
@php $tz = config('app.timezone'); @endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">
    <x-cb.hero title="Risk events" icon="ri-alarm-warning-line" subtitle="Fraud flags from the fixed rules and from the nightly unusual-pattern check. Nobody is blocked automatically: look at the evidence and decide." :back="route('ops.dashboard')" back-label="Operations" />
    @include('partials.flash')

    <ul class="nav nav-pills mb-3">
        @foreach(['open' => 'Open', 'reviewed' => 'Reviewed', 'actioned' => 'Actioned', 'dismissed' => 'Dismissed', 'all' => 'All'] as $k => $l)
            <li class="nav-item"><a class="nav-link {{ $status === $k ? 'active' : '' }}" href="{{ route('ops.risk', ['status' => $k]) }}">{{ $l }}</a></li>
        @endforeach
    </ul>

    <x-cb.card title="Flags" icon="ri-flag-line" :count="count($events)" :flush="true">
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th>Who</th><th>What</th><th>Evidence</th><th>When</th>@if($status === 'open')<th></th>@endif</tr></thead>
            <tbody>
            @forelse($events as $e)
                @php $ev = json_decode((string) $e->evidence, true) ?: []; @endphp
                <tr>
                    <td class="fw-semibold">{{ $name($e) }}</td>
                    <td><span class="badge {{ $e->severity === 'high' ? 'bg-danger' : ($e->severity === 'medium' ? 'bg-warning text-dark' : 'bg-secondary') }}">{{ $e->severity }}</span> {{ $types[$e->type] ?? str_replace('_', ' ', $e->type) }}</td>
                    <td class="small">
                        @if($e->type === 'unusual_pattern' && ! empty($ev['stood_out']))
                            @foreach($ev['stood_out'] as $m => $x)
                                <div>{{ ucfirst($metrics[$m] ?? str_replace('_', ' ', $m)) }}: <strong>{{ round($x['rate'] * 100) }}%</strong> of {{ $x['n'] }} (most people: {{ round($x['typical'] * 100) }}%)</div>
                            @endforeach
                        @else
                            <span class="text-muted">{{ \Illuminate\Support\Str::limit(collect($ev)->map(fn ($v, $k) => $k.': '.(is_scalar($v) ? $v : json_encode($v)))->implode(' · '), 220) }}</span>
                        @endif
                    </td>
                    <td class="small text-nowrap">{{ \Illuminate\Support\Carbon::parse($e->updated_at ?? $e->created_at)->setTimezone($tz)->format('j M H:i') }}</td>
                    @if($status === 'open')
                    <td class="text-end text-nowrap">
                        @foreach(['actioned' => ['Act on it', 'btn-danger'], 'reviewed' => ['Looked at', 'btn-light'], 'dismissed' => ['Dismiss', 'btn-light']] as $st => [$label, $cls])
                            <form method="POST" action="{{ route('ops.risk.review', $e->id) }}" class="d-inline">@csrf<input type="hidden" name="status" value="{{ $st }}"><button class="btn btn-sm {{ $cls }}">{{ $label }}</button></form>
                        @endforeach
                    </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-4">Nothing here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </x-cb.card>

    <x-cb.card title="What the system has learned" icon="ri-brain-line" class="mt-3" :flush="true">
        @php $about = ['dispatch_accept' => 'Which drivers accept a job offer (used to order offers)', 'price_win' => 'How price affects winning a job (best-price hint for providers)']; @endphp
        @if($models->isEmpty())
            <div class="p-3 small text-muted">Nothing trained yet. Models train every night once there is enough history: dispatch needs 300 answered offers, pricing 60 finished negotiations. Until then the fixed rules are used.</div>
        @else
        <div class="table-responsive"><table class="table table-sm mb-0 small">
            <thead><tr><th>Model</th><th class="text-end">Trained on</th><th class="text-end">Ranking quality (AUC)</th><th>Last trained</th></tr></thead>
            <tbody>
            @foreach($models as $m)
                @php $mx = json_decode((string) $m->metrics, true) ?: []; @endphp
                <tr><td>{{ $about[$m->name] ?? $m->name }}</td><td class="text-end">{{ number_format($m->samples) }}</td>
                    <td class="text-end">{{ isset($mx['auc']) ? number_format($mx['auc'], 2) : '' }}</td>
                    <td>{{ \Illuminate\Support\Carbon::parse($m->trained_at)->setTimezone($tz)->format('j M H:i') }}</td></tr>
            @endforeach
            </tbody>
        </table></div>
        <div class="p-3 small text-muted">AUC 0.5 is no better than chance; above 0.7 is useful. A model is only used once it has enough data.</div>
        @endif
    </x-cb.card>
</div></div></div>
@endsection
