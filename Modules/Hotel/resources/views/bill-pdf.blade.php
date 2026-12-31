{{-- The guest's bill for an email (HotelBillPdfService). dompdf: tables and simple styles only. --}}
@php
    $company = $b->companyPart();
    $due = round($b->guestPart() - $b->paid(), 2);
    $day = fn ($d) => $d->format('j M Y');
    $extra = $bill['discount'] > 0 || $bill['add_ons'] || $bill['restaurant'] > 0 || $bill['tours'] > 0;
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>{{ \Modules\Hotel\Models\HotelBooking::reference($b->number) }}</title>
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
    .items .dish td { padding: 2px 5px 2px 16px; border-bottom: 0; color: #4b5563; }
    .items .n, .sums .n { text-align: right; white-space: nowrap; }
    .sums { width: 56%; margin: 12px 0 0 44%; }
    .sums td { padding: 4px 5px; }
    .sums .big td { border-top: 2px solid #1d4ed8; font-size: 13px; font-weight: bold; }
    .sums .last td { border-top: 1px solid #9ca3af; font-weight: bold; }
    .foot { margin-top: 28px; text-align: center; color: #6b7280; }
</style>
</head>
<body>
<table class="head"><tr>
    <td><div class="biz">{{ $business->name }}</div><div class="muted">{!! nl2br(e($address)) !!}</div></td>
    <td style="text-align:right"><div class="title">GUEST BILL</div>
        <div><span class="muted">Booking</span> {{ \Modules\Hotel\Models\HotelBooking::reference($b->number) }}</div>
        @if ($b->sale)<div><span class="muted">Bill number</span> {{ $b->sale->sale_number }}</div>@endif
        @if ($printed['tax_number'])<div><span class="muted">Tax number</span> {{ $printed['tax_number'] }}</div>@endif</td>
</tr></table>
<table class="facts"><tr>
    <td width="50%"><h2>Guest</h2><div class="name">{{ $b->customer?->name ?? $b->guest_name }}</div>
        @foreach (array_filter([$b->customer?->phone ?? $b->guest_phone, $b->customer?->email]) as $line)<div>{{ $line }}</div>@endforeach</td>
    <td><h2>Stay</h2><div><span class="muted">Arrival</span> {{ $day($b->check_in) }}</div><div><span class="muted">Departure</span> {{ $day($b->check_out) }}</div>
        <div><span class="muted">Rooms</span> {{ $b->stays->pluck('room_name')->unique()->sort(SORT_NATURAL)->join(', ') }}</div></td>
</tr></table>
<table class="items">
    <thead><tr><th>Description</th><th class="n">Quantity</th><th class="n">Amount</th></tr></thead>
    <tbody>
    @foreach ($b->lines as $l)
        <tr><td>{{ $l->type_name }}, {{ $nights }} {{ $nights === 1 ? 'night' : 'nights' }}</td><td class="n">{{ $l->rooms }}</td><td class="n">{{ $money((float) $l->total) }}</td></tr>
    @endforeach
    @if ($b->package_name)
        <tr><td>{{ $b->package_name }}</td><td class="n">1</td><td class="n">{{ $money((float) $b->package_total) }}</td></tr>
    @endif
    @foreach ($b->charges->sortBy('id') as $c)
        <tr><td>{{ $c->name }} <span class="muted">{{ $c->charged_on->format('j M') }}</span></td><td class="n">{{ $qty((float) $c->quantity) }}</td><td class="n">{{ $money((float) $c->total) }}</td></tr>
    @endforeach
    @foreach ($orders as $o)
        <tr><td>{{ $o['name'] }}</td><td class="n">1</td><td class="n">{{ $money($o['amount']) }}</td></tr>
        @foreach ($o['dishes'] as $d)
            <tr class="dish"><td>{{ $d['quantity'] }} x {{ $d['name'] }}</td><td></td><td></td></tr>
        @endforeach
    @endforeach
    @foreach ($b->roomTours->sortBy('service_date') as $t)
        <tr><td>{{ $t->name }} <span class="muted">{{ $t->service_date->format('j M') }}</span></td><td class="n">1</td><td class="n">{{ $money((float) $t->price) }}</td></tr>
    @endforeach
    </tbody>
</table>
<table class="sums">
    @if ($extra)<tr><td class="muted">Subtotal</td><td class="n">{{ $money($bill['subtotal']) }}</td></tr>@endif
    @if ($bill['discount'] > 0)<tr><td class="muted">Discount</td><td class="n">- {{ $money($bill['discount']) }}</td></tr>@endif
    @foreach ($bill['add_ons'] as $a)<tr><td class="muted">{{ $a['name'] }}</td><td class="n">{{ $money($a['amount']) }}</td></tr>@endforeach
    @if ($bill['restaurant'] > 0)<tr><td class="muted">Restaurant</td><td class="n">{{ $money($bill['restaurant']) }}</td></tr>@endif
    @if ($bill['tours'] > 0)<tr><td class="muted">Tours and taxis</td><td class="n">{{ $money($bill['tours']) }}</td></tr>@endif
    <tr class="big"><td>Total</td><td class="n">{{ $money($bill['total']) }}</td></tr>
    @if ($company > 0)<tr><td class="muted">{{ $b->company->name }} pays</td><td class="n">- {{ $money($company) }}</td></tr>@endif
    @if ($b->websitePart() > 0)<tr><td class="muted">Paid to {{ $b->sourceName() }}</td><td class="n">- {{ $money($b->websitePart()) }}</td></tr>@endif
    @foreach ($b->payments->sortBy('id') as $p)
        <tr><td class="muted">{{ $p->amount < 0 ? 'Given back' : 'Paid' }}, {{ \Modules\Hotel\Models\HotelBooking::PAY_METHODS[$p->method] ?? 'Other' }}{{ $p->currency ? ', '.$p->foreignText() : '' }}</td><td class="n">{{ $p->amount < 0 ? '+' : '-' }} {{ $money(abs((float) $p->amount)) }}</td></tr>
    @endforeach
    <tr class="last"><td>{{ $due > 0 ? 'On customer credit' : ($due < 0 ? 'To give back' : 'To pay') }}</td><td class="n">{{ $money(abs($due)) }}</td></tr>
</table>
<div class="foot">{{ $printed['note'] ?: 'Thank you for staying with us.' }}</div>
</body>
</html>
