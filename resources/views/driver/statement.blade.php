@extends('layouts.master')

@section('content')
@php $tz = config('app.timezone'); @endphp
<div class="main-content"><div class="page-content"><div class="container-fluid" style="max-width: 860px">
    <x-cb.hero title="Weekly statement" icon="ri-file-list-3-line" :subtitle="$name.' · '.$s['label']" :back="route('driver.history')" back-label="Past jobs">
        <x-slot:actions><button type="button" class="action-btn btn-primary-cb d-print-none" onclick="window.print()"><i class="ri-printer-line"></i>Print or save as PDF</button></x-slot:actions>
    </x-cb.hero>
    <div class="row g-3 mb-3">
        <div class="col-4"><x-cb.stat label="Jobs" :value="$s['count']" icon="ri-route-line" accent="sky" /></div>
        <div class="col-4"><x-cb.stat label="Earned" :value="Money::format($s['earned'], true)" icon="ri-money-dollar-circle-line" accent="teal" /></div>
        <div class="col-4"><x-cb.stat label="Withdrawn" :value="Money::format($s['withdrawn'], true)" icon="ri-bank-line" accent="violet" /></div>
    </div>
    <x-cb.card title="Jobs" icon="ri-list-check-2" :flush="true">
        <div class="table-responsive"><table class="table table-sm mb-0">
            <thead><tr><th>Finished</th><th>Order</th><th>Tracking</th><th class="text-end">Pay</th></tr></thead>
            <tbody>
            @forelse($s['jobs'] as $j)
                <tr><td class="small">{{ \Illuminate\Support\Carbon::parse($j->completed_at)->setTimezone($tz)->format('D j M, g:i a') }}</td><td>{{ $j->order_number }}</td>
                    <td class="font-monospace small">{{ $j->tracking_code }}</td><td class="text-end">{{ $j->payout_amount !== null ? Money::format((int) $j->payout_amount, true) : '-' }}</td></tr>
            @empty
                <tr><td colspan="4" class="text-center text-muted py-3">No jobs finished this week.</td></tr>
            @endforelse
            </tbody>
            @if($s['count'])<tfoot><tr class="fw-semibold"><td colspan="3">Total</td><td class="text-end">{{ Money::format($s['earned'], true) }}</td></tr></tfoot>@endif
        </table></div>
    </x-cb.card>
    <p class="small text-muted mt-2">Wallet balance now: {{ Money::format($s['wallet'], true) }}. Jobs given by hand without a pay figure show "-". Times are {{ $tz }}.</p>
</div></div></div>
@endsection
