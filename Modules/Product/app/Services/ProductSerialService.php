<?php

namespace Modules\Product\Services;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Pos\Models\Sale;
use Modules\Pos\Models\SaleItem;
use Modules\Pos\Models\StockTransferLine;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductSerial;
use Modules\Product\Models\ProductStockLayer;
use Modules\Purchase\Models\GoodsReceiveNoteItem;
use Modules\Sales\Models\Invoice;

/**
 * Serial number tracking for "track_serial" products: one product_serials row per unit.
 *
 *  - Serials come into stock when stock is received (GRN, opening stock, "Add serials").
 *  - A POS sale line or a paid invoice line sells one serial. A serial that was never
 *    recorded can still be sold (it is recorded as sold there and then), which covers
 *    stock that was on hand before tracking was switched on.
 *  - Online, a serial that is already sold is refused. An offline sale replayed later
 *    is never refused: its line is flagged (pos_sale_items.serial_conflict) for a manager.
 *  - Returns, reverts and voids put the serial back in stock; branch transfers move it.
 *
 * Serials are compared trimmed and upper-cased, so "ab-12" and "AB-12 " are one serial.
 */
class ProductSerialService
{
    public const MAX_LENGTH = 120;

    public const MAX_PER_REQUEST = 1000;

    public function normalize(?string $serial): string
    {
        $serial = preg_replace('/\s+/u', ' ', trim((string) $serial)) ?? '';

        return mb_strtoupper($serial);
    }

    /**
     * A list of serials from an array or from text (one per line, or comma separated).
     * Blank entries are dropped; a serial entered twice is an error.
     *
     * @return list<string>
     */
    public function parseList(mixed $input, string $field = 'serial_numbers'): array
    {
        if (is_string($input)) {
            $input = preg_split('/[\r\n,;\t]+/', $input) ?: [];
        }
        if (! is_array($input)) {
            return [];
        }

        $out = [];
        foreach ($input as $raw) {
            if (! is_scalar($raw)) {
                continue;
            }
            $serial = $this->normalize((string) $raw);
            if ($serial === '') {
                continue;
            }
            if (mb_strlen($serial) > self::MAX_LENGTH) {
                throw ValidationException::withMessages([$field => 'A serial number can be at most '.self::MAX_LENGTH.' characters.']);
            }
            if (isset($out[$serial])) {
                throw ValidationException::withMessages([$field => "Serial number {$serial} is entered twice."]);
            }
            $out[$serial] = true;
        }

        if (count($out) > self::MAX_PER_REQUEST) {
            throw ValidationException::withMessages([$field => 'Add at most '.self::MAX_PER_REQUEST.' serial numbers at a time.']);
        }

        return array_keys($out);
    }

    // ── Into stock ──────────────────────────────────────────────────────────

    /**
     * Refuse serials that are already recorded for the product (in any status).
     *
     * @param  list<string>  $serials
     */
    public function assertNew(Product $product, array $serials, string $field = 'serial_numbers'): void
    {
        if ($serials === []) {
            return;
        }

        $taken = ProductSerial::query()
            ->where('product_id', $product->id)
            ->whereIn('serial_number', $serials)
            ->orderBy('serial_number')
            ->pluck('serial_number')
            ->all();

        if ($taken !== []) {
            $list = implode(', ', array_slice($taken, 0, 5)).(count($taken) > 5 ? ' and '.(count($taken) - 5).' more' : '');
            throw ValidationException::withMessages([
                $field => (count($taken) === 1 ? "Serial number {$list} is" : "Serial numbers {$list} are")." already recorded for {$product->name}.",
            ]);
        }
    }

    /**
     * Record serials as in stock.
     *
     * @param  list<string>  $serials  already normalized (parseList)
     * @param  array{branch_id?: ?int, product_stock_layer_id?: ?int, goods_receive_note_item_id?: ?int, source?: string}  $attrs
     * @return EloquentCollection<int, ProductSerial>
     */
    public function addToStock(Product $product, array $serials, array $attrs = []): EloquentCollection
    {
        if (! $product->track_serial) {
            throw ValidationException::withMessages([
                'serial_numbers' => "Turn on Serial Number Tracking for {$product->name} first.",
            ]);
        }

        $this->assertNew($product, $serials);

        $created = new EloquentCollection;
        foreach ($serials as $serial) {
            $created->push(ProductSerial::query()->create([
                'business_id'                => $product->business_id,
                'product_id'                 => $product->id,
                'branch_id'                  => $attrs['branch_id'] ?? null,
                'serial_number'              => $serial,
                'status'                     => ProductSerial::STATUS_IN_STOCK,
                'source'                     => $attrs['source'] ?? 'manual',
                'product_stock_layer_id'     => $attrs['product_stock_layer_id'] ?? null,
                'goods_receive_note_item_id' => $attrs['goods_receive_note_item_id'] ?? null,
            ]));
        }

        return $created;
    }

    /**
     * Serials for units of one stock batch that are already in stock without a serial
     * (stock received before tracking was turned on, or receipts entered without serials).
     *
     * @param  list<string>  $serials  already normalized (parseList)
     * @return EloquentCollection<int, ProductSerial>
     */
    public function addToBatch(Product $product, array $serials, int $layerId): EloquentCollection
    {
        $layer = ProductStockLayer::query()
            ->where('product_id', $product->id)
            ->where('business_id', $product->business_id)
            ->whereKey($layerId)
            ->first();
        if ($layer === null) {
            throw ValidationException::withMessages(['product_stock_layer_id' => 'That stock batch was not found for this product.']);
        }

        $withSerial = ProductSerial::query()
            ->where('product_stock_layer_id', $layer->id)
            ->where('status', ProductSerial::STATUS_IN_STOCK)
            ->count();
        $free = (int) floor((float) $layer->quantity_remaining + 0.0005) - $withSerial;
        if (count($serials) > $free) {
            throw ValidationException::withMessages([
                'serial_numbers' => $free > 0
                    ? "This batch has only {$free} unit".($free === 1 ? '' : 's').' without a serial number.'
                    : 'Every unit left in this batch already has a serial number.',
            ]);
        }

        return $this->addToStock($product, $serials, [
            'branch_id'              => $layer->branch_id !== null ? (int) $layer->branch_id : null,
            'product_stock_layer_id' => (int) $layer->id,
            'source'                 => 'manual',
        ]);
    }

    /** Delete an in-stock serial recorded by mistake. */
    public function remove(ProductSerial $serial): void
    {
        if ($serial->status !== ProductSerial::STATUS_IN_STOCK) {
            throw ValidationException::withMessages([
                'serial' => "Serial number {$serial->serial_number} is ".mb_strtolower($serial->statusLabel()).' and cannot be removed.',
            ]);
        }

        $serial->delete();
    }

    /** GRN stock applied: its line's serials come into stock on the line's batch. */
    public function applyGrnItem(GoodsReceiveNoteItem $item, ?ProductStockLayer $layer, ?int $branchId): void
    {
        $product = $item->product;
        $serials = $this->parseList($item->serial_numbers ?? []);
        if (! $product instanceof Product || ! $product->track_serial || $serials === []) {
            return;
        }

        $this->addToStock($product, $serials, [
            'branch_id'                  => $branchId,
            'product_stock_layer_id'     => $layer?->id,
            'goods_receive_note_item_id' => $item->id,
            'source'                     => 'grn',
        ]);
    }

    /** GRN stock reversed: its serials still in stock go away with the batch. */
    public function reverseGrnItem(GoodsReceiveNoteItem $item): void
    {
        ProductSerial::query()
            ->where('goods_receive_note_item_id', $item->id)
            ->where('status', ProductSerial::STATUS_IN_STOCK)
            ->delete();
    }

    // ── POS sales ───────────────────────────────────────────────────────────

    /**
     * The batch a serial came in on, when it still has stock: the sale takes the
     * unit from that batch so its cost matches.
     */
    public function layerFor(Product $product, string $serial): ?int
    {
        $layerId = ProductSerial::query()
            ->where('product_id', $product->id)
            ->where('serial_number', $this->normalize($serial))
            ->where('status', ProductSerial::STATUS_IN_STOCK)
            ->value('product_stock_layer_id');

        if ($layerId === null) {
            return null;
        }

        $remaining = ProductStockLayer::query()->whereKey($layerId)->value('quantity_remaining');

        return $remaining !== null && (float) $remaining > 0 ? (int) $layerId : null;
    }

    /**
     * Before a sale is saved: refuse serials that can't be sold online. Offline
     * replays are never refused (see claimForSaleItem).
     */
    public function assertSellable(Product $product, string $serial): void
    {
        $row = ProductSerial::query()
            ->where('product_id', $product->id)
            ->where('serial_number', $this->normalize($serial))
            ->first();

        $this->assertRowSellable($row, $product, $this->normalize($serial));
    }

    /**
     * Mark a serial sold on a POS line. Returns false when an offline replay found
     * the serial already sold (the line is flagged instead).
     */
    public function claimForSaleItem(SaleItem $item, Product $product, string $serial, ?int $branchId, bool $offline): bool
    {
        $serial = $this->normalize($serial);
        $row    = ProductSerial::query()
            ->where('product_id', $product->id)
            ->where('serial_number', $serial)
            ->lockForUpdate()
            ->first();

        if ($row !== null && $row->status === ProductSerial::STATUS_SOLD) {
            if (! $offline) {
                $this->assertRowSellable($row, $product, $serial);
            }
            $item->forceFill(['serial_conflict' => true])->save();

            return false;
        }

        if (! $offline) {
            $this->assertRowSellable($row, $product, $serial);
        }

        if ($row === null) {
            ProductSerial::query()->create([
                'business_id'            => $product->business_id,
                'product_id'             => $product->id,
                'branch_id'              => $branchId,
                'serial_number'          => $serial,
                'status'                 => ProductSerial::STATUS_SOLD,
                'source'                 => 'sale',
                'product_stock_layer_id' => $item->product_stock_layer_id,
                'pos_sale_item_id'       => $item->id,
                'sold_at'                => $item->sale?->sold_at ?? now(),
            ]);

            return true;
        }

        $row->update([
            'status'                 => ProductSerial::STATUS_SOLD,
            'pos_sale_item_id'       => $item->id,
            'invoice_id'             => null,
            'stock_transfer_line_id' => null,
            'sold_at'                => $item->sale?->sold_at ?? now(),
        ]);

        return true;
    }

    /** A returned POS line: its serial is back in stock. */
    public function releaseSaleItem(SaleItem $item): void
    {
        ProductSerial::query()
            ->where('pos_sale_item_id', $item->id)
            ->where('status', ProductSerial::STATUS_SOLD)
            ->update([
                'status'           => ProductSerial::STATUS_IN_STOCK,
                'pos_sale_item_id' => null,
                'sold_at'          => null,
                'updated_at'       => now(),
            ]);
    }

    /** A reverted / voided bill: all its serials are back in stock. */
    public function releaseForSale(Sale $sale): void
    {
        $itemIds = SaleItem::query()->where('pos_sale_id', $sale->id)->pluck('id');
        if ($itemIds->isEmpty()) {
            return;
        }

        ProductSerial::query()
            ->whereIn('pos_sale_item_id', $itemIds)
            ->where('status', ProductSerial::STATUS_SOLD)
            ->update([
                'status'           => ProductSerial::STATUS_IN_STOCK,
                'pos_sale_item_id' => null,
                'sold_at'          => null,
                'updated_at'       => now(),
            ]);
    }

    /**
     * Offline sales whose serial had already been sold elsewhere when they synced.
     *
     * @return EloquentCollection<int, SaleItem>
     */
    public function conflicts(Business $business): EloquentCollection
    {
        return SaleItem::query()
            ->where('serial_conflict', true)
            ->whereHas('sale', fn ($q) => $q->where('business_id', $business->id))
            ->with(['sale.customer', 'product'])
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Fix a flagged line: give it the serial that was really sold, or keep the
     * printed serial as it is and just clear the flag.
     */
    public function resolveConflict(SaleItem $item, ?string $newSerial): SaleItem
    {
        return DB::transaction(function () use ($item, $newSerial): SaleItem {
            $newSerial = $newSerial !== null ? $this->normalize($newSerial) : '';
            if ($newSerial !== '') {
                $product = $item->product;
                if (! $product instanceof Product) {
                    throw ValidationException::withMessages(['serial_number' => 'This line has no product.']);
                }
                $item->forceFill(['serial_number' => $newSerial])->save();
                $this->claimForSaleItem($item, $product, $newSerial, $item->sale?->branch_id, offline: false);
            }

            $item->forceFill(['serial_conflict' => false])->save();

            return $item->refresh();
        });
    }

    // ── Invoices ────────────────────────────────────────────────────────────

    /**
     * Check an invoice's lines before saving: one unit per serial line, no serial
     * twice, and none already sold on another bill or invoice.
     *
     * @param  list<array{product_id: ?int, quantity: float, serial_number?: ?string}>  $lines
     */
    public function assertInvoiceLines(Business $business, array $lines, ?Invoice $invoice = null): void
    {
        $seen = [];
        foreach ($lines as $line) {
            $serial = $line['serial_number'] ?? null;
            if ($serial === null || $serial === '' || empty($line['product_id'])) {
                continue;
            }
            $product = Product::query()->where('business_id', $business->id)->find($line['product_id']);
            if (! $product instanceof Product || ! $product->track_serial) {
                continue;
            }
            if (abs((float) $line['quantity'] - 1.0) > 0.0005) {
                throw ValidationException::withMessages(['items' => "The line for {$product->name} with serial number {$serial} must have quantity 1."]);
            }
            $key = $product->id.'|'.$serial;
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(['items' => "Serial number {$serial} of {$product->name} is on the invoice twice."]);
            }
            $seen[$key] = true;

            $row = ProductSerial::query()->where('product_id', $product->id)->where('serial_number', $serial)->first();
            if ($row !== null && $invoice !== null && (int) $row->invoice_id === (int) $invoice->id) {
                continue; // already this invoice's
            }
            $this->assertRowSellable($row, $product, $serial);
        }
    }

    /**
     * A paid invoice holds exactly the serials on its lines: new ones are sold,
     * ones taken off the invoice go back in stock.
     */
    public function syncInvoice(Invoice $invoice): void
    {
        $invoice->load('items.product');

        $wanted = [];
        foreach ($invoice->items as $item) {
            $product = $item->product;
            $serial  = $this->normalize($item->serial_number);
            if ($product instanceof Product && $product->track_serial && $serial !== '') {
                $wanted[$product->id.'|'.$serial] = [$product, $serial];
            }
        }

        foreach (ProductSerial::query()->where('invoice_id', $invoice->id)->lockForUpdate()->get() as $row) {
            $key = $row->product_id.'|'.$row->serial_number;
            if (isset($wanted[$key])) {
                unset($wanted[$key]);
                continue;
            }
            $row->update(['status' => ProductSerial::STATUS_IN_STOCK, 'invoice_id' => null, 'sold_at' => null]);
        }

        foreach ($wanted as [$product, $serial]) {
            $row = ProductSerial::query()
                ->where('product_id', $product->id)
                ->where('serial_number', $serial)
                ->lockForUpdate()
                ->first();
            $this->assertRowSellable($row, $product, $serial);

            if ($row === null) {
                ProductSerial::query()->create([
                    'business_id'   => $product->business_id,
                    'product_id'    => $product->id,
                    'branch_id'     => $invoice->branch_id,
                    'serial_number' => $serial,
                    'status'        => ProductSerial::STATUS_SOLD,
                    'source'        => 'invoice',
                    'invoice_id'    => $invoice->id,
                    'sold_at'       => now(),
                ]);
            } else {
                $row->update([
                    'status'                 => ProductSerial::STATUS_SOLD,
                    'invoice_id'             => $invoice->id,
                    'pos_sale_item_id'       => null,
                    'stock_transfer_line_id' => null,
                    'sold_at'                => now(),
                ]);
            }
        }
    }

    // ── Branch transfers ────────────────────────────────────────────────────

    /**
     * Serials leaving a branch on a transfer line. When serials are sent they
     * must match the quantity and be in stock at the source branch.
     *
     * @param  list<string>  $serials
     */
    public function reserveForTransfer(StockTransferLine $line, Product $product, array $serials, int $fromBranchId): void
    {
        if ($serials === []) {
            return;
        }
        if (! $product->track_serial) {
            throw ValidationException::withMessages(['lines' => "{$product->name} does not track serial numbers."]);
        }
        if (abs(count($serials) - (float) $line->quantity) > 0.0005) {
            throw ValidationException::withMessages([
                'lines' => 'Pick '.(float) $line->quantity." serial numbers for {$product->name} (".count($serials).' picked).',
            ]);
        }

        $rows = ProductSerial::query()
            ->where('product_id', $product->id)
            ->whereIn('serial_number', $serials)
            ->lockForUpdate()
            ->get()
            ->keyBy('serial_number');

        foreach ($serials as $serial) {
            $row = $rows->get($serial);
            if ($row === null || $row->status !== ProductSerial::STATUS_IN_STOCK) {
                throw ValidationException::withMessages(['lines' => "Serial number {$serial} of {$product->name} is not in stock."]);
            }
            if ($row->branch_id !== null && (int) $row->branch_id !== $fromBranchId) {
                throw ValidationException::withMessages(['lines' => "Serial number {$serial} of {$product->name} is at another branch."]);
            }
        }

        ProductSerial::query()
            ->whereIn('id', $rows->pluck('id'))
            ->update([
                'status'                 => ProductSerial::STATUS_IN_TRANSIT,
                'stock_transfer_line_id' => $line->id,
                'updated_at'             => now(),
            ]);
    }

    public function receiveTransfer(StockTransferLine $line, int $toBranchId, ?int $layerId): void
    {
        ProductSerial::query()
            ->where('stock_transfer_line_id', $line->id)
            ->where('status', ProductSerial::STATUS_IN_TRANSIT)
            ->update([
                'status'                 => ProductSerial::STATUS_IN_STOCK,
                'branch_id'              => $toBranchId,
                'product_stock_layer_id' => $layerId,
                'updated_at'             => now(),
            ]);
    }

    public function cancelTransfer(StockTransferLine $line): void
    {
        ProductSerial::query()
            ->where('stock_transfer_line_id', $line->id)
            ->where('status', ProductSerial::STATUS_IN_TRANSIT)
            ->update([
                'status'                 => ProductSerial::STATUS_IN_STOCK,
                'stock_transfer_line_id' => null,
                'updated_at'             => now(),
            ]);
    }

    // ── Reading ─────────────────────────────────────────────────────────────

    /**
     * A product's serials, newest first.
     *
     * @return EloquentCollection<int, ProductSerial>
     */
    public function listForProduct(Product $product, ?string $status = null, ?string $search = null, ?int $branchId = null, int $limit = 500): EloquentCollection
    {
        $query = ProductSerial::query()
            ->where('product_id', $product->id)
            ->where('business_id', $product->business_id);

        if ($status !== null && array_key_exists($status, ProductSerial::STATUS_LABELS)) {
            $query->where('status', $status);
        }
        if ($branchId !== null) {
            // Serials recorded without a branch are available everywhere
            $query->where(fn ($q) => $q->where('branch_id', $branchId)->orWhereNull('branch_id'));
        }
        $search = $this->normalize($search);
        if ($search !== '') {
            $query->where('serial_number', 'like', '%'.addcslashes($search, '%_\\').'%');
        }

        return $query->with(['branch:id,name', 'saleItem.sale:id,sale_number', 'invoice:id,invoice_number'])
            ->orderByDesc('id')
            ->limit(max(1, min(2000, $limit)))
            ->get();
    }

    /**
     * Serials matching a search across the business (exact matches first).
     *
     * @return EloquentCollection<int, ProductSerial>
     */
    public function lookup(Business $business, string $search, int $limit = 25): EloquentCollection
    {
        $search = $this->normalize($search);
        if ($search === '') {
            return new EloquentCollection;
        }

        return ProductSerial::query()
            ->where('business_id', $business->id)
            ->where('serial_number', 'like', '%'.addcslashes($search, '%_\\').'%')
            ->with([
                'product:id,name,sku,parent_product_id',
                'branch:id,name',
                'saleItem.sale.customer',
                'invoice.customer',
            ])
            ->orderByRaw('CASE WHEN serial_number = ? THEN 0 ELSE 1 END', [$search])
            ->orderByDesc('id')
            ->limit(max(1, min(100, $limit)))
            ->get();
    }

    /** One in-stock serial by exact value, for a barcode scan at the till. */
    public function findInStock(Business $business, string $serial): ?ProductSerial
    {
        return ProductSerial::query()
            ->where('business_id', $business->id)
            ->where('serial_number', $this->normalize($serial))
            ->where('status', ProductSerial::STATUS_IN_STOCK)
            ->orderBy('id')
            ->first();
    }

    /** @return array<string, mixed> */
    public function format(ProductSerial $serial, bool $withHistory = false): array
    {
        $out = [
            'id'            => (int) $serial->id,
            'product_id'    => (int) $serial->product_id,
            'serial_number' => $serial->serial_number,
            'status'        => $serial->status,
            'status_label'  => $serial->statusLabel(),
            'source'        => $serial->source,
            'branch_id'     => $serial->branch_id !== null ? (int) $serial->branch_id : null,
            'branch_name'   => $serial->branch?->name,
            'product_stock_layer_id' => $serial->product_stock_layer_id !== null ? (int) $serial->product_stock_layer_id : null,
            'sold_on'       => $this->soldOn($serial),
            'sold_at'       => $serial->sold_at?->toIso8601String(),
            'created_at'    => $serial->created_at?->toIso8601String(),
        ];

        if (! $withHistory) {
            return $out;
        }

        $saleItem = $serial->saleItem;
        $sale     = $saleItem?->sale;
        $invoice  = $serial->invoice;
        $invoiceItem = $invoice?->items()->where('serial_number', $serial->serial_number)->first();

        $warrantyType = $saleItem?->warranty_type ?? $invoiceItem?->warranty_type;
        $warrantyEnd  = $saleItem?->warranty_expires_at ?? $invoiceItem?->warranty_date;

        return $out + [
            'product_name'        => $serial->product?->name,
            'product_sku'         => $serial->product?->sku,
            'sale_id'             => $sale?->id,
            'sale_number'         => $sale?->sale_number,
            'invoice_id'          => $invoice?->id,
            'invoice_number'      => $invoice?->invoice_number,
            'customer_name'       => $sale?->customer?->name ?? $invoice?->customer?->name,
            'customer_phone'      => $sale?->customer?->phone ?? $invoice?->customer?->phone,
            'warranty_type'       => $warrantyType,
            'warranty_expires_at' => $warrantyEnd?->toDateString(),
            'warranty_days_left'  => $warrantyEnd !== null
                ? (int) now()->startOfDay()->diffInDays($warrantyEnd->copy()->startOfDay(), false)
                : null,
        ];
    }

    private function soldOn(ProductSerial $serial): ?string
    {
        if ($serial->status !== ProductSerial::STATUS_SOLD) {
            return null;
        }

        $saleNumber = $serial->pos_sale_item_id !== null ? $serial->saleItem?->sale?->sale_number : null;
        if ($saleNumber) {
            return $saleNumber;
        }

        return $serial->invoice_id !== null ? $serial->invoice?->invoice_number : null;
    }

    private function assertRowSellable(?ProductSerial $row, Product $product, string $serial): void
    {
        if ($row === null || $row->status === ProductSerial::STATUS_IN_STOCK) {
            return;
        }

        if ($row->status === ProductSerial::STATUS_IN_TRANSIT) {
            throw ValidationException::withMessages([
                'items' => "Serial number {$serial} of {$product->name} is on the way to another branch.",
            ]);
        }

        $where = $this->soldOn($row);
        throw ValidationException::withMessages([
            'items' => "Serial number {$serial} of {$product->name} is already sold".($where ? " on {$where}" : '').'.',
        ]);
    }
}
