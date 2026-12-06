<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Commercial invoice {{ $x->order_number ?? $x->public_id }}</title>
<style>
    body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #111; margin: 32px; font-size: 13px; }
    h1 { font-size: 20px; margin: 0 0 4px; }
    .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin: 16px 0; }
    .box { border: 1px solid #ccc; padding: 10px 12px; border-radius: 6px; }
    .box h2 { font-size: 11px; text-transform: uppercase; letter-spacing: .05em; color: #555; margin: 0 0 6px; }
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    th, td { border: 1px solid #ccc; padding: 6px 8px; text-align: left; }
    th { background: #f4f4f4; font-size: 11px; text-transform: uppercase; }
    td.n, th.n { text-align: right; font-variant-numeric: tabular-nums; }
    .sign { margin-top: 36px; display: flex; gap: 40px; }
    .sign div { border-top: 1px solid #333; padding-top: 4px; min-width: 220px; }
    @media print { .noprint { display: none; } body { margin: 12mm; } }
</style>
</head>
<body>
<p class="noprint"><button onclick="window.print()">Print or save as PDF</button></p>
<h1>Commercial invoice</h1>
<div>Reference {{ $x->order_number ?? $x->public_id }} · {{ \Illuminate\Support\Carbon::parse($x->created_at)->setTimezone(config('app.timezone'))->format('j M Y') }}@if($x->carrier_tracking) · {{ $x->carrier_name }} {{ $x->carrier_tracking }}@endif</div>
<div class="grid">
    <div class="box"><h2>Sender / exporter</h2>{{ $sender['name'] }}<br>{{ $sender['line1'] }}<br>{{ config('region.country_name') }}<br>{{ $sender['phone'] }} @if($sender['email'])· {{ $sender['email'] }}@endif</div>
    <div class="box"><h2>Receiver / importer</h2>{{ $receiver['name'] ?? '' }}<br>{{ $receiver['line1'] ?? '' }}<br>{{ $receiver['city'] ?? '' }} {{ $receiver['postal_code'] ?? '' }}<br>{{ $x->destination_name }} ({{ $receiver['country'] ?? '' }})<br>{{ $receiver['phone'] ?? '' }} @if(! empty($receiver['email']))· {{ $receiver['email'] }}@endif</div>
</div>
<div>Reason for export: <strong>{{ $reasons[$x->reason] ?? $x->reason }}</strong> · Weight: <strong>{{ round($x->weight_g / 1000, 2) }} kg</strong> · Duties and taxes: <strong>{{ $x->duties_paid_by === 'sender' ? 'paid by sender (DDP)' : 'paid by receiver (DAP)' }}</strong> · Currency: <strong>{{ config('region.currency') }}</strong></div>
<table>
    <thead><tr><th>Description</th><th>HS code</th><th>Origin</th><th class="n">Qty</th><th class="n">Unit value</th><th class="n">Total</th></tr></thead>
    <tbody>
    @foreach($items as $i)
        <tr><td>{{ $i['description'] }}</td><td>{{ $i['hs_code'] ?? '' }}</td><td>{{ $i['origin'] }}</td><td class="n">{{ $i['qty'] }}</td>
            <td class="n">{{ number_format($i['unit_value'] / 100, 2) }}</td><td class="n">{{ number_format($i['qty'] * $i['unit_value'] / 100, 2) }}</td></tr>
    @endforeach
    <tr><th colspan="5" class="n">Total declared value</th><th class="n">{{ number_format($x->declared_value / 100, 2) }}</th></tr>
    </tbody>
</table>
<p>I declare that the information on this invoice is true and correct, and that the contents of this shipment are as stated above.</p>
<div class="sign"><div>Signature</div><div>Name and date</div></div>
</body>
</html>
