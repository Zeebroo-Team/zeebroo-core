<?php

namespace Modules\Developers\Support;

/**
 * Written example "data" for the most-used events, shown in the event picker
 * when the business has no real delivery of that event yet. Copied from the
 * code that fires each event (named next to it): change both together.
 */
class WebhookEventSamples
{
    public static function dataFor(string $event): ?array
    {
        return self::all()[$event] ?? null;
    }

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        $customer = ['id' => 58, 'name' => 'Nimal Perera', 'email' => 'nimal@example.com', 'phone' => '+94 77 123 4567'];
        $sale = [
            'id'             => 1042,
            'reference'      => 'S-001042',
            'total'          => 4500.0,
            'subtotal'       => 4500.0,
            'payment_method' => 'cash',
            'status'         => 'completed',
            'created_at'     => '2026-12-22T10:15:00+05:30',
            'items'          => [
                ['product_id' => 201, 'name' => 'Widget Pro', 'qty' => 2.0, 'unit_price' => 1500.0, 'total' => 3000.0],
                ['product_id' => 207, 'name' => 'Cable 1m', 'qty' => 3.0, 'unit_price' => 500.0, 'total' => 1500.0],
            ],
        ];
        $invoice = [
            'id'              => 315,
            'reference'       => 'INV-0315',
            'total'           => 27500.0,
            'subtotal'        => 25000.0,
            'tax_amount'      => 2500.0,
            'discount_amount' => 0.0,
            'status'          => 'sent',
            'due_date'        => '2027-01-05',
            'issue_date'      => '2026-12-22',
            'created_at'      => '2026-12-22T10:15:00+05:30',
        ];
        // QuotationService::fire()
        $quotation = fn (string $status) => ['quotation' => [
            'id'          => 88,
            'number'      => 'QT-0088',
            'version'     => 1,
            'status'      => $status,
            'customer_id' => 58,
            'lead_id'     => null,
            'reference'   => 'Office fit-out',
            'quote_date'  => '2026-12-22',
            'expiry_date' => '2027-01-21',
            'subtotal'    => 120000.0,
            'discount'    => 5000.0,
            'tax'         => 0.0,
            'total'       => 115000.0,
        ]];
        // StockLevelEvents::changed()
        $stockLevel = fn (float $after) => [
            'product' => ['id' => 201, 'name' => 'Widget Pro', 'sku' => 'WID-PRO-01', 'branch_id' => 1, 'parent_product_id' => null],
            'stock'   => ['qty_before' => 6.0, 'qty_after' => $after, 'threshold' => StockLevelEvents::THRESHOLD],
        ];

        return [
            // SaleService::salePayload()
            'sale.created' => ['sale' => $sale, 'customer' => $customer],
            'sale.voided'  => ['sale' => array_merge($sale, ['status' => 'voided']), 'customer' => $customer],
            // SaleReturnService::processReturn()
            'sale.refunded' => [
                'sale'     => ['id' => 1042, 'reference' => 'S-001042', 'total' => 4500.0],
                'refund'   => ['amount' => 1500.0, 'reason' => 'Damaged item', 'refunded_at' => '2026-12-22T16:40:00+05:30'],
                'customer' => ['id' => 58, 'name' => 'Nimal Perera', 'email' => 'nimal@example.com'],
            ],
            // PosCustomerApiController::store()
            'customer.created' => ['customer' => $customer + ['created_at' => '2026-12-22T10:15:00+05:30']],
            // PosEndOfDayApiController
            'eod.settled' => [
                'settled'  => ['count' => 47, 'total' => 185600.0, 'date' => '2026-12-22'],
                'business' => ['id' => 7, 'name' => 'ABC Solution'],
            ],
            // InvoiceService::invoicePayload()
            'invoice.created' => ['invoice' => $invoice, 'customer' => $customer],
            'invoice.paid'    => ['invoice' => array_merge($invoice, ['status' => 'paid']), 'customer' => $customer],
            'quotation.created'  => $quotation('draft'),
            'quotation.sent'     => $quotation('sent'),
            'quotation.accepted' => $quotation('accepted'),
            // SalesOrderService::fire()
            'sales_order.created' => ['sales_order' => [
                'id'                     => 41,
                'number'                 => 'SO-0041',
                'status'                 => 'draft',
                'customer_id'            => 58,
                'quotation_id'           => 88,
                'invoice_id'             => null,
                'reference'              => 'Office fit-out',
                'order_date'             => '2026-12-22',
                'expected_delivery_date' => '2027-01-10',
                'subtotal'               => 120000.0,
                'discount'               => 5000.0,
                'tax'                    => 0.0,
                'total'                  => 115000.0,
            ]],
            // ProductService::create() / update() / delete()
            'product.created' => ['product' => ['id' => 201, 'name' => 'Widget Pro', 'sku' => 'WID-PRO-01', 'price' => 1500.0, 'category' => 'Gadgets']],
            'product.updated' => ['product' => ['id' => 201, 'name' => 'Widget Pro', 'sku' => 'WID-PRO-01', 'price' => 1650.0, 'old_price' => 1500.0]],
            'product.deleted' => ['product' => ['id' => 201, 'name' => 'Widget Pro', 'sku' => 'WID-PRO-01']],
            // GoodsReceiveNoteService::receive()
            'stock.updated' => [
                'product' => ['id' => 201, 'name' => 'Widget Pro', 'sku' => 'WID-PRO-01'],
                'stock'   => ['qty_before' => null, 'qty_after' => null, 'reason' => 'grn', 'reference' => 'GRN-0019'],
            ],
            'stock.low' => $stockLevel(4.0),
            'stock.out' => $stockLevel(0.0),
            'grn.created' => [
                'grn' => [
                    'id'          => 19,
                    'reference'   => 'GRN-0019',
                    'total_value' => 60000.0,
                    'received_at' => '2026-12-22',
                    'items'       => [['product_id' => 201, 'name' => 'Widget Pro', 'qty' => 50.0, 'unit_cost' => 1200.0]],
                ],
                'supplier' => ['id' => 12, 'name' => 'Lanka Traders'],
            ],
            // PurchaseService::create()
            'order.created' => [
                'order' => [
                    'id'         => 27,
                    'reference'  => 'PO-0027',
                    'total'      => 60000.0,
                    'created_at' => '2026-12-22T09:00:00+05:30',
                    'items'      => [['product_id' => 201, 'name' => 'Widget Pro', 'qty' => 50.0, 'unit_price' => 1200.0]],
                ],
                'supplier' => ['id' => 12, 'name' => 'Lanka Traders'],
            ],
            // SupplierService::create()
            'supplier.created' => ['supplier' => [
                'id'           => 12,
                'name'         => 'Lanka Traders',
                'contact_name' => 'Kamal Silva',
                'email'        => 'orders@lankatraders.example',
                'phone'        => '+94 11 234 5678',
                'created_at'   => '2026-12-22T09:00:00+05:30',
            ]],
        ];
    }
}
