{{-- A company invoice for an email (HotelBillPdfService). $i: HotelInvoiceService::details(). dompdf: tables and simple styles only. --}}
@php $day = fn (string $d) => \Carbon\CarbonImmutable::parse($d)->format('j M Y'); @endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>{{ $i['reference'] }}</title>
<style>
    @page { margin: 42px 46px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; line-height: 1.45; color: #1f2937; }
    table { width: 100%; border-collapse: collapse; }
    td { vertical-align: top; }
    .muted { color: #6b7280; }
    .head { border-bottom: 2px solid #1d4ed8; }
    .head td { padding-bottom: 12px; }
    .biz { font-size: 16px; font-weight: bold; }
    .title { font-size: 17px; font-weight: bold; color: #1d4ed8; }
    .facts { margin: 16px 0; }
    .name { font-size: 13px; font-weight: bold; }
    h2 { margin: 0 0 3px; font-size: 8.5px; text-transform: uppercase; color: #6b7280; }
    .items { margin-top: 12px; }
    .items th { padding: 6px 5px; border-bottom: 1px solid #9ca3af; font-size: 8.5px; text-align: left; text-transform: uppercase; color: #6b7280; }
    .items td { padding: 6px 5px; border-bottom: 1px solid #e5e7eb; }
    .items tr, .sums tr { page-break-inside: avoid; }
    .items .n, .sums .n { text-align: right; white-space: nowrap; }
    .sums { width: 46%; margin: 12px 0 0 54%; }
    .sums td { padding: 4px 5px; }
    .sums .big td { border-top: 2px solid #1d4ed8; font-size: 13px; font-weight: bold; }
    .foot { margin-top: 28px; text-align: center; color: #6b7280; }
</style>
</head>
<body>
<table class="head"><tr>
    <td><div class="biz">{{ $business->name }}</div><div class="muted">{!! nl2br(e($address)) !!}</div></td>
    <td style="text-align:right"><div class="title">INVOICE</div>
        <div><span class="muted">Invoice</span> {{ $i['reference'] }}</div>
        @if ($i['printed']['tax_number'])<div><span class="muted">Tax number</span> {{ $i['printed']['tax_number'] }}</div>@endif</td>
</tr></table>
<table class="facts"><tr>
    <td width="50%"><h2>Invoice to</h2><div class="name">{{ $i['contact']['name'] }}</div>
        @foreach (array_filter([$i['contact']['contact_person'], $i['contact']['address'], $i['contact']['phone'], $i['contact']['email']]) as $line)<div>{{ $line }}</div>@endforeach
        @if ($i['contact']['tax_number'])<div><span class="muted">Tax number</span> {{ $i['contact']['tax_number'] }}</div>@endif</td>
    <td><h2>Details</h2><div><span class="muted">For</span> {{ $i['month_name'] }}</div><div><span class="muted">Date</span> {{ $day($i['issued_on']) }}</div>
        <div><span class="muted">Pay before</span> {{ $day($i['due_on']) }}</div></td>
</tr></table>
<table class="items">
    <thead><tr><th>Guest</th><th>Booking</th><th>Stay</th><th>Room</th><th class="n">Amount</th></tr></thead>
    <tbody>
    @foreach ($i['lines'] as $l)
        <tr><td>{{ $l['guest'] }}@if ($l['covers'] === 'stay')<div class="muted">Rooms and package</div>@endif</td><td>{{ $l['booking'] }}</td><td>{{ $day($l['check_in']) }} - {{ $day($l['check_out']) }}</td>
            <td>{{ $l['rooms'] }}</td><td class="n">{{ $money($l['amount']) }}</td></tr>
    @endforeach
    </tbody>
</table>
<table class="sums">
    <tr class="big"><td>Total</td><td class="n">{{ $money($i['total']) }}</td></tr>
    @if ($i['paid'] > 0)
        <tr><td class="muted">Paid</td><td class="n">- {{ $money($i['paid']) }}</td></tr>
        <tr><td><b>To pay</b></td><td class="n"><b>{{ $money($i['left']) }}</b></td></tr>
    @endif
</table>
<div class="foot">{{ $i['printed']['note'] ?: 'Thank you for your business.' }}</div>
</body>
</html>
