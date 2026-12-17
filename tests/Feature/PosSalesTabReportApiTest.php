<?php

use Illuminate\Http\Request;
use Modules\Business\Models\Business;
use Modules\Pos\Http\Controllers\Api\PosSalesTabReportApiController;
use Modules\Pos\Services\SaleService;
use Modules\Pos\Services\SalesReportExportService;
use Modules\Pos\Services\SalesTabReportRecordService;
use Modules\Pos\Services\SalesTabReportService;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Sales → Report window: the detail endpoints, without the application's database.
function salesTabReportFixture(): array
{
    $reports = Mockery::mock(SalesTabReportService::class);
    $exports = Mockery::mock(SalesReportExportService::class);
    $controller = new class($reports, $exports) extends PosSalesTabReportApiController {
        protected function businessOrAbort(Request $request): Business
        {
            return (new Business)->forceFill(['id' => 7]);
        }
    };

    return [$controller, $reports, $exports];
}

function salesTabDetailReport(): array
{
    $record = fn (string $title, array $lines) => [
        'id' => $title, 'title' => $title, 'subtitle' => 'Nimal', 'date' => '2026-12-01', 'status' => 'Active', 'tone' => 'good',
        'amount' => ['label' => 'Balance', 'value' => 10], 'fields' => [], 'notes' => null,
        'sections' => [['title' => 'Payment schedule', 'columns' => $lines['columns'], 'rows' => $lines['rows'], 'totals' => []]],
    ];

    return [
        'report' => 'installments', 'title' => 'Installment plans - In detail', 'filter_line' => 'All dates', 'filters' => [],
        'view' => 'detail', 'views' => [['key' => 'list'], ['key' => 'detail']],
        'columns' => [['key' => 'number', 'label' => 'Plan #', 'type' => 'text'], ['key' => 'phone', 'label' => 'Phone', 'type' => 'text', 'extra' => true]],
        'rows' => [['_id' => 1, 'number' => 'INS-1', 'phone' => '077']], 'totals' => [],
        'records' => [
            $record('INS-1', ['columns' => [['key' => 'no', 'label' => '#', 'type' => 'int'], ['key' => 'amount', 'label' => 'Amount', 'type' => 'money']], 'rows' => [['no' => 1, 'amount' => 50]]]),
            // A later record uses a column the first did not: the CSV block gets both
            $record('INS-2', ['columns' => [['key' => 'no', 'label' => '#', 'type' => 'int'], ['key' => 'interest', 'label' => 'Interest', 'type' => 'money']], 'rows' => [['no' => 1, 'interest' => 5]]]),
        ],
    ];
}

test('a clicked row comes back in full with the report filters', function () {
    [$controller, $reports] = salesTabReportFixture();
    $reports->shouldReceive('record')->once()
        ->withArgs(fn ($business, $key, $id, $f) => $business->id === 7 && $key === 'installments' && $id === '42' && $f['status'] === 'overdue')
        ->andReturn(['id' => '42', 'title' => 'INS-0042']);

    $response = $controller->record(Request::create('/x', 'GET', ['status' => 'overdue']), 'installments', '42');

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getData(true)['data']['title'])->toBe('INS-0042');
});

test('a record of another business or a deleted one is a 404', function () {
    [$controller, $reports] = salesTabReportFixture();
    $reports->shouldReceive('record')->once()->andReturnNull();

    expect(fn () => $controller->record(Request::create('/x'), 'cheques', '9'))
        ->toThrow(fn (HttpException $e) => expect($e->getStatusCode())->toBe(404));
});

test('the list PDF has every column, also the ones the window hides', function () {
    $export = new SalesReportExportService(Mockery::mock(SalesTabReportService::class));
    $report = salesTabDetailReport();
    unset($report['records']);
    $report['view'] = 'list';
    $report += ['description' => '', 'tiles' => []];

    $html = view('pos::sales.report-pdf', [
        'business' => (new Business)->forceFill(['name' => 'Shop']), 'report' => $report, 'columns' => $report['columns'],
        'detail' => false, 'cell' => fn ($c, $v) => (string) $v,
    ])->render();

    expect($html)->toContain('>Phone</th>')->toContain('>077</td>');
    expect((fn () => $this->paper(28))->call($export))->toBe(['a2', 'landscape'])
        ->and((fn () => $this->paper(10))->call($export))->toBe(['a4', 'landscape']);
});

test('the CSV in detail has every list column, then one block per kind of line', function () {
    $export = new SalesReportExportService(Mockery::mock(SalesTabReportService::class));
    ob_start();
    $export->csv(salesTabDetailReport())->sendContent();
    $csv = ob_get_clean();

    expect($csv)->toContain("\"Plan #\",Phone\nINS-1,077")   // extra columns are not left out
        ->toContain("\"Payment schedule\"\nRecord,Name,Date,Status,#,Amount,Interest")
        ->toContain('INS-1,Nimal,2026-12-01,Active,1,50,')
        ->toContain('INS-2,Nimal,2026-12-01,Active,1,,5');
});

test('only a day or a numeric id can name a record', function () {
    $records = new SalesTabReportRecordService(Mockery::mock(SaleService::class));
    $business = (new Business)->forceFill(['id' => 7]);

    expect($records->find($business, 'history', '2026-12-17'))->toBe('2026-12-17')
        ->and($records->find($business, 'history', '17/12/2026'))->toBeNull()
        ->and($records->find($business, 'installments', '1 or 1=1'))->toBeNull()
        ->and($records->find($business, 'nope', '5'))->toBeNull();
});
