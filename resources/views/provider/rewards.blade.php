@extends('layouts.master')

@section('content')
@php $tz = config('app.timezone'); @endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">
    <x-cb.hero title="Driver rewards" icon="ri-trophy-line" subtitle="Bonuses that keep your drivers busy when you need them: a quest for a number of jobs, or extra pay for every job in busy hours. Paid from your wallet as they are earned." :back="route('provider.dashboard')" back-label="Dashboard" />
    @include('provider._flash')
    <div class="row g-3">
        <div class="col-xl-8">
            <x-cb.card title="Start a reward" icon="ri-add-line" class="mb-3">
                <form method="POST" action="{{ route('provider.rewards.store') }}" class="row g-2">@csrf
                    <div class="col-md-5"><select name="type" class="form-select" id="rwType">@foreach($types as $k => $l)<option value="{{ $k }}" @selected(old('type') === $k)>{{ $l }}</option>@endforeach</select></div>
                    <div class="col-md-7"><input name="name" class="form-control" placeholder="Name drivers see, e.g. Weekend warrior" required maxlength="120" value="{{ old('name') }}"></div>
                    <div class="col-md-3"><label class="form-label small mb-0">Starts</label><input name="valid_from" type="date" class="form-control" required value="{{ old('valid_from', now($tz)->toDateString()) }}"></div>
                    <div class="col-md-3"><label class="form-label small mb-0">Ends</label><input name="valid_to" type="date" class="form-control" required value="{{ old('valid_to', now($tz)->endOfWeek()->toDateString()) }}"></div>
                    <div class="col-md-3"><label class="form-label small mb-0">Bonus ({{ Money::symbol() }})</label><input name="reward" class="form-control" required value="{{ old('reward') }}" placeholder="25.00"></div>
                    <div class="col-md-3"><label class="form-label small mb-0">Budget (optional)</label><input name="budget" class="form-control" value="{{ old('budget') }}" placeholder="Most to pay in total"></div>
                    <div class="col-md-4 rw-quest"><label class="form-label small mb-0">Jobs to finish</label><input name="target" type="number" min="1" class="form-control" value="{{ old('target', 20) }}"></div>
                    <div class="col-12 rw-peak small" hidden>Hours: @for($h = 0; $h < 24; $h++)<label class="me-2"><input type="checkbox" name="hours[]" value="{{ $h }}" @checked(in_array($h, [7, 8, 16, 17, 18]))> {{ $h }}</label>@endfor
                        <div>Days: @foreach([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'] as $n => $l)<label class="me-2"><input type="checkbox" name="days[]" value="{{ $n }}" checked> {{ $l }}</label>@endforeach</div></div>
                    <div class="col-12"><button class="btn btn-primary">Start reward</button></div>
                </form>
            </x-cb.card>
            <x-cb.card title="Rewards" icon="ri-gift-line" :count="count($rows)" :flush="true">
                <div class="table-responsive"><table class="table align-middle mb-0">
                    <thead><tr><th>Reward</th><th>When</th><th class="text-end">Bonus</th><th class="text-end">Paid</th><th></th></tr></thead>
                    <tbody>
                    @forelse($rows as $r)
                        <tr><td><div class="fw-semibold">{{ $r['name'] }}</div><div class="small text-muted">{{ $r['type'] === 'quest' ? 'Finish '.$r['criteria']['target'].' jobs' : 'Busy hours: '.\App\Modules\Drivers\RewardsService::hoursLabel($r['criteria']['hours'] ?? []) }} · {{ $r['winners'] }} driver(s) earned it</div></td>
                            <td class="small">{{ \Illuminate\Support\Carbon::parse($r['valid_from'])->setTimezone($tz)->format('j M') }} – {{ \Illuminate\Support\Carbon::parse($r['valid_to'])->setTimezone($tz)->format('j M') }}@if($r['running'])<span class="badge bg-success-subtle text-success ms-1">Running</span>@endif</td>
                            <td class="text-end">{{ Money::format((int) $r['reward'], true) }}</td><td class="text-end">{{ Money::format($r['paid'], true) }}@if($r['budget'])<div class="small text-muted">of {{ Money::format((int) $r['budget'], true) }}</div>@endif</td>
                            <td class="text-end">@if($r['running'])<form method="POST" action="{{ route('provider.rewards.end', $r['id']) }}" onsubmit="return confirm('End this reward now?')">@csrf<button class="btn btn-sm btn-outline-secondary">End</button></form>@endif</td></tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">No rewards yet.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </x-cb.card>
        </div>
        <div class="col-xl-4">
            <x-cb.card title="This week's leaderboard" icon="ri-bar-chart-horizontal-line" :flush="true">
                <ol class="list-group list-group-flush list-group-numbered">
                    @forelse($leaders as $l)<li class="list-group-item d-flex justify-content-between"><span>{{ $l['name'] }}</span><strong>{{ $l['jobs'] }}</strong></li>
                    @empty<li class="list-group-item text-muted small">No finished jobs this week yet.</li>@endforelse
                </ol>
            </x-cb.card>
        </div>
    </div>
</div></div></div>
<script>
(function () { var t = document.getElementById('rwType'); function sync() { var q = t.value === 'quest';
    document.querySelectorAll('.rw-quest').forEach(function (e) { e.hidden = !q; }); document.querySelectorAll('.rw-peak').forEach(function (e) { e.hidden = q; }); }
    t.addEventListener('change', sync); sync(); })();
</script>
@endsection
