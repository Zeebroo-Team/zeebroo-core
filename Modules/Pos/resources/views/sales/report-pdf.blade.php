{{-- Sales → Report as a PDF (SalesReportExportService::pdf). dompdf: tables and inline styles only. --}}
@php
    $isRight = fn (array $column) => ! in_array($column['type'], ['text', 'date', 'month', 'datetime'], true);
    // The list goes on a bigger page as columns grow (SalesReportExportService::paper): the
    // text grows with the page so it reads the same size once the page is fitted to a screen
    $n = $detail ? 0 : count($columns);
    $wide = $n > 9;
    $font = match (true) { $n > 19 => '11px', $n > 12 => '8.5px', $n > 9 => '7.5px', default => '9px' };
    $head = match (true) { $n > 19 => 1.5, $n > 12 => 1.2, default => 1 };
    $fieldCell = fn (array $f) => $cell(['type' => $f['type']], $f['value']);
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>{{ $report['title'] }}</title>
<style>
    @page { margin: 54px 32px 40px 32px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: {{ $font }}; color: #1e293b; }
    .page-head { position: fixed; top: -38px; left: 0; right: 0; height: 26px; border-bottom: 1px solid #e2e8f0; font-size: {{ 8 * $head }}px; color: #64748b; }
    .page-head b { color: #1e293b; font-size: {{ 9 * $head }}px; }
    .page-foot { position: fixed; bottom: -26px; left: 0; right: 0; height: 14px; font-size: {{ 7.5 * $head }}px; color: #94a3b8; }
    .page-foot .num:after { content: counter(page); }
    h1 { font-size: {{ 16 * $head }}px; margin: 0 0 2px; }
    .tiles b { font-size: {{ 13 * $head }}px !important; }
    .muted { color: #64748b; }
    .tiles { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 10px -6px 0; }
    .tiles td { border: 1px solid #e2e8f0; border-radius: 4px; padding: 6px 8px; vertical-align: top; }
    .tiles b { display: block; font-size: 13px; }
    .tiles .bad b { color: #dc2626; }
    .tiles .good b { color: #16a34a; }
    table.data { width: 100%; border-collapse: collapse; margin-top: 12px; }
    table.data th { background: #f1f5f9; text-align: left; font-weight: bold; }
    table.data th, table.data td { padding: {{ $wide ? '3px 3px' : '4px 5px' }}; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
    td.r, table.data th.r, table.lines th.r { text-align: right; }
    tr.total td { font-weight: bold; border-top: 2px solid #cbd5e1; background: #f8fafc; }

    /* In detail: one block per record */
    .rec { margin-top: 14px; border: 1px solid #e2e8f0; border-radius: 6px; page-break-inside: auto; }
    .rec-head { width: 100%; border-collapse: collapse; background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
    .rec-head td { padding: 7px 9px; vertical-align: middle; }
    .rec-title { font-size: 11.5px; font-weight: bold; }
    .rec-amount { text-align: right; white-space: nowrap; }
    .rec-amount b { font-size: 12px; display: block; }
    .pill { display: inline-block; padding: 1px 7px; border-radius: 8px; font-size: 7.5px; font-weight: bold; background: #e2e8f0; color: #334155; margin-left: 6px; }
    .pill.good { background: #dcfce7; color: #15803d; }
    .pill.bad { background: #fee2e2; color: #b91c1c; }
    .pill.warn { background: #fef3c7; color: #b45309; }
    .rec-body { padding: 4px 9px 9px; }
    table.fields { width: 100%; border-collapse: collapse; margin-top: 4px; }
    table.fields td { padding: 2.5px 4px; vertical-align: top; width: 16.6%; }
    table.fields td.l { color: #64748b; }
    table.fields td.v { font-weight: bold; }
    .sec-title { margin-top: 9px; font-weight: bold; font-size: 9.5px; color: #334155; }
    table.lines { width: 100%; border-collapse: collapse; margin-top: 3px; font-size: 8px; }
    table.lines th { background: #f1f5f9; text-align: left; font-weight: bold; }
    table.lines th, table.lines td { padding: 3px 4px; border-bottom: 1px solid #eef2f7; }
    .notes { margin-top: 8px; padding: 5px 7px; background: #fffbeb; border-radius: 4px; }
</style>
</head>
<body>
    <div class="page-head"><b>{{ $business->name }}</b> · {{ $report['title'] }} · {{ $report['filter_line'] }}</div>
    <div class="page-foot">Generated {{ now()->format('M j, Y g:i A') }} · Page <span class="num"></span></div>

    <h1>{{ $business->name }} - {{ $report['title'] }}</h1>
    <div class="muted">{{ $report['filter_line'] }} · {{ $detail ? count($report['records']) : count($report['rows']) }} {{ $detail ? 'records' : (count($report['rows']) === 1 ? 'row' : 'rows') }} · generated {{ now()->format('M j, Y g:i A') }}</div>
    @if ($report['description'])
        <div class="muted">{{ $report['description'] }}</div>
    @endif

    @if (count($report['rows']) && count($report['tiles']))
        <table class="tiles">
            <tr>
                @foreach ($report['tiles'] as $tile)
                    <td class="{{ $tile['tone'] ?? '' }}">
                        <b>{{ $cell(['type' => $tile['type']], $tile['value']) }}</b>
                        {{ $tile['label'] }}@if (! empty($tile['sub']))<br><span class="muted">{{ $tile['sub'] }}</span>@endif
                        @if (isset($tile['before']))<br><span class="muted">Before: {{ $cell(['type' => $tile['type']], $tile['before']) }}</span>@endif
                    </td>
                @endforeach
            </tr>
        </table>
    @endif

    @if ($detail)
        @forelse ($report['records'] as $rec)
            <div class="rec">
                <table class="rec-head">
                    <tr>
                        <td>
                            <span class="rec-title">{{ $rec['title'] }}</span>
                            @if ($rec['status'])<span class="pill {{ $rec['tone'] }}">{{ $rec['status'] }}</span>@endif
                            @if ($rec['subtitle'])<br><span class="muted">{{ $rec['subtitle'] }}</span>@endif
                        </td>
                        <td class="rec-amount">
                            <span class="muted">{{ $rec['amount']['label'] }}</span>
                            <b>{{ $cell(['type' => 'money'], $rec['amount']['value']) }}</b>
                        </td>
                    </tr>
                </table>
                <div class="rec-body">
                    <table class="fields">
                        @foreach (array_chunk($rec['fields'], 3) as $trio)
                            <tr>
                                @foreach ($trio as $f)
                                    <td class="l">{{ $f['label'] }}</td><td class="v">{{ $fieldCell($f) }}</td>
                                @endforeach
                                @for ($i = count($trio); $i < 3; $i++)<td></td><td></td>@endfor
                            </tr>
                        @endforeach
                    </table>

                    @foreach ($rec['sections'] as $sec)
                        <div class="sec-title">{{ $sec['title'] }} ({{ count($sec['rows']) }})</div>
                        @if (count($sec['rows']))
                            <table class="lines">
                                <tr>
                                    @foreach ($sec['columns'] as $c)<th class="{{ $isRight($c) ? 'r' : '' }}">{{ $c['label'] }}</th>@endforeach
                                </tr>
                                @foreach ($sec['rows'] as $line)
                                    <tr>
                                        @foreach ($sec['columns'] as $c)<td class="{{ $isRight($c) ? 'r' : '' }}">{{ $cell($c, $line[$c['key']] ?? null) }}</td>@endforeach
                                    </tr>
                                @endforeach
                                @if ($sec['totals'])
                                    <tr class="total">
                                        @foreach ($sec['columns'] as $i => $c)
                                            <td class="{{ $isRight($c) ? 'r' : '' }}">{{ $i === 0 ? 'Total' : (array_key_exists($c['key'], $sec['totals']) ? $cell($c, $sec['totals'][$c['key']]) : '') }}</td>
                                        @endforeach
                                    </tr>
                                @endif
                            </table>
                        @else
                            <div class="muted">None.</div>
                        @endif
                    @endforeach

                    @if ($rec['notes'])
                        <div class="notes"><b>Notes:</b> {{ $rec['notes'] }}</div>
                    @endif
                </div>
            </div>
        @empty
            <p class="muted">Nothing matches these filters.</p>
        @endforelse
        @if (! empty($report['records_truncated']))
            <p class="muted">Only the first {{ count($report['records']) }} records are shown. Pick a shorter period or a filter for the rest.</p>
        @endif
    @else
        <table class="data">
            <thead>
                <tr>
                    @foreach ($columns as $column)
                        <th class="{{ $isRight($column) ? 'r' : '' }}">{{ $column['label'] }}</th>
                    @endforeach
                </tr>
            </thead>
            @forelse ($report['rows'] as $row)
                <tr>
                    @foreach ($columns as $column)
                        <td class="{{ $isRight($column) ? 'r' : '' }}">{{ $cell($column, $row[$column['key']] ?? null) }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) }}" class="muted">Nothing matches these filters.</td></tr>
            @endforelse
            @if (count($report['rows']))
                <tr class="total">
                    @foreach ($columns as $i => $column)
                        <td class="{{ $isRight($column) ? 'r' : '' }}">{{ $i === 0 ? 'Total' : (array_key_exists($column['key'], $report['totals']) ? $cell($column, $report['totals'][$column['key']]) : '') }}</td>
                    @endforeach
                </tr>
            @endif
        </table>
    @endif
</body>
</html>
