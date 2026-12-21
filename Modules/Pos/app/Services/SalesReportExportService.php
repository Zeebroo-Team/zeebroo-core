<?php

namespace Modules\Pos\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Modules\Business\Models\Business;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sales → Report downloads: the report from SalesTabReportService as PDF or CSV.
 * Both have every column (the window can hide some); "In detail" writes each
 * record with its lines (items, payments, schedule...).
 */
class SalesReportExportService
{
    public function __construct(private readonly SalesTabReportService $reports) {}

    public function pdf(Business $business, array $report): Response
    {
        $detail = isset($report['records']);
        $columns = $report['columns'];
        // dompdf keeps the whole layout in memory: a few hundred records in full needs ~300 MB
        if ($detail || count($report['rows']) > 1000) {
            $this->raiseLimit('768M');
            @set_time_limit(180);
        }

        $binary = Pdf::loadView('pos::sales.report-pdf', [
            'business' => $business,
            'report'   => $report,
            'columns'  => $columns,
            'detail'   => $detail,
            'cell'     => fn (array $column, $value) => $this->reports->formatCell($column['type'], $value),
        ])->setPaper(...$this->paper($detail ? 0 : count($columns)))->output();

        return response($binary, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $this->fileName($report, 'pdf') . '"',
        ]);
    }

    /** Raw numbers and Y-m-d dates, so the file opens straight into a spreadsheet. */
    public function csv(array $report): StreamedResponse
    {
        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows non-ASCII names correctly
            $this->row($out, [$report['title']]);
            $this->row($out, [$report['filter_line']]);
            fwrite($out, "\n");
            $this->table($out, $report['columns'], $report['rows'], $report['totals'] ?? []);

            // In detail: then one block per kind of line, each line carrying its record
            if (! empty($report['records'])) {
                foreach ($this->sectionBlocks($report['records']) as $title => $block) {
                    fwrite($out, "\n");
                    $this->row($out, [$title]);
                    $this->row($out, array_merge(['Record', 'Name', 'Date', 'Status'], array_column($block['columns'], 'label')));
                    foreach ($block['rows'] as [$record, $line]) {
                        $this->row($out, array_merge(
                            [$record['title'], $record['subtitle'] ?? '', $record['date'] ?? '', $record['status'] ?? ''],
                            array_map(fn ($c) => $line[$c['key']] ?? '', $block['columns'])
                        ));
                    }
                }
            }
            fclose($out);
        }, $this->fileName($report, 'csv'), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** A page wide enough for every column of the list: [size, orientation]. */
    private function paper(int $columns): array
    {
        return match (true) {
            $columns <= 7  => ['a4', 'portrait'],
            $columns <= 12 => ['a4', 'landscape'],
            $columns <= 19 => ['a3', 'landscape'],
            default        => ['a2', 'landscape'],
        };
    }

    private function table($out, array $columns, array $rows, array $totals): void
    {
        $this->row($out, array_column($columns, 'label'));
        foreach ($rows as $row) {
            $this->row($out, array_map(fn ($c) => $row[$c['key']] ?? '', $columns));
        }
        if ($rows) {
            $this->row($out, array_map(
                fn ($c, $i) => $i === 0 ? 'Total' : ($totals[$c['key']] ?? ''),
                $columns, array_keys($columns)
            ));
        }
    }

    /** Lines of every record grouped by section title, with the columns any record used. */
    private function sectionBlocks(array $records): array
    {
        $blocks = [];
        foreach ($records as $record) {
            foreach ($record['sections'] as $section) {
                $b = &$blocks[$section['title']];
                $b['columns'] ??= [];
                foreach ($section['columns'] as $c) {
                    if (! in_array($c['key'], array_column($b['columns'], 'key'), true)) {
                        $b['columns'][] = $c;
                    }
                }
                foreach ($section['rows'] as $line) {
                    $b['rows'][] = [$record, $line];
                }
                unset($b);
            }
        }

        return array_filter($blocks, fn ($b) => ! empty($b['rows']));
    }

    private function raiseLimit(string $to): void
    {
        $bytes = fn (string $v) => match (strtoupper(substr(trim($v), -1))) {
            'G' => (int) $v * 1073741824, 'M' => (int) $v * 1048576, 'K' => (int) $v * 1024, default => (int) $v,
        };
        $now = (string) ini_get('memory_limit');
        if ($now !== '-1' && $bytes($now) < $bytes($to)) {
            @ini_set('memory_limit', $to);
        }
    }

    private function row($out, array $fields): void
    {
        fputcsv($out, $fields, ',', '"', '');
    }

    private function fileName(array $report, string $ext): string
    {
        $f = $report['filters'];
        $span = ! empty($f['from']) || ! empty($f['to'])
            ? ($f['from'] ?? 'start') . '-to-' . ($f['to'] ?? now()->toDateString())
            : 'all-dates';

        // Reports from other modules bring their own file name
        if (! empty($report['file_base'])) {
            return $report['file_base'] . '-' . $span . '.' . $ext;
        }

        $by = match ($report['view']) {
            $report['views'][0]['key'] ?? '' => '',
            'detail' => '-in-detail',
            default  => '-by-' . $report['view'],
        };

        $name = match ($report['report']) {
            'customers' => 'customers-report',
            'customer'  => 'customer-' . (\Illuminate\Support\Str::slug($report['customer']['name'] ?? '') ?: 'statement'),
            default     => 'sales-' . str_replace('_', '-', $report['report']) . '-report',
        };
        if ($report['report'] === 'customer') {
            $by = '-' . str_replace('_', '-', $report['view'] === 'list' ? 'statement' : $report['view']);
        }

        return $name . $by . '-' . $span . '.' . $ext;
    }
}
