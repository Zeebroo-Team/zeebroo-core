<?php

use Modules\Pos\Http\Controllers\Api\PosInvoiceApiController;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Models\InvoiceItem;

// A reprint loads the invoice from GET /invoices/{id}: its lines must carry the
// warranty and rental details, or the reprint loses what the first print showed.

function posInvoiceDetail(Invoice $invoice): array
{
    $method = new ReflectionMethod(PosInvoiceApiController::class, 'formatDetail');
    $method->setAccessible(true);

    return $method->invoke(app(PosInvoiceApiController::class), $invoice);
}

function posInvoiceWithItems(array $items): Invoice
{
    $invoice = new Invoice([
        'invoice_number' => 'INV-0001',
        'status'         => 'paid',
        'issue_date'     => '2026-12-14',
        'total'          => 1000,
    ]);
    $invoice->id = 1;
    $invoice->setRelation('customer', null);
    $invoice->setRelation('items', collect(array_map(function (array $attrs) {
        $item = new InvoiceItem(array_merge(['quantity' => 1, 'unit_price' => 500, 'line_total' => 500], $attrs));
        $item->setRelation('product', null);

        return $item;
    }, $items)));

    return $invoice;
}

it('returns warranty and rental details on each invoice line', function () {
    $data = posInvoiceDetail(posInvoiceWithItems([
        ['description' => 'Phone',   'warranty_type' => 'date', 'warranty_date' => '2027-12-14'],
        ['description' => 'Charger', 'warranty_type' => 'lifetime'],
        ['description' => 'Drill',   'rental_daily_rate' => 250, 'rental_return_date' => '2026-12-20', 'rental_late_fee_multiplier' => 1.5],
        ['description' => 'Cable'],
    ]));

    [$phone, $charger, $drill, $cable] = $data['items'];

    expect($phone['warranty_type'])->toBe('date')
        ->and($phone['warranty_date'])->toBe('2027-12-14')
        ->and($phone['warranty_expires_at'])->toBe('2027-12-14')
        ->and($phone['warranty_days'])->toBe(365);

    expect($charger['warranty_type'])->toBe('lifetime')
        ->and($charger['warranty_expires_at'])->toBeNull()
        ->and($charger['warranty_days'])->toBeNull();

    expect($drill['rental_return_date'])->toBe('2026-12-20')
        ->and($drill['rental_daily_rate'])->toBe(250.0)
        ->and($drill['rental_late_fee_multiplier'])->toBe(1.5);

    expect($cable['warranty_type'])->toBeNull()
        ->and($cable['rental_return_date'])->toBeNull();
});
