<?php

namespace Modules\Pos\Services;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Business\Models\Business;
use Modules\Pos\Models\StockAudit;
use Modules\Pos\Models\StockAuditLine;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductStockAdjustment;
use Modules\Product\Services\ProductStockAdjustmentService;
use Modules\Product\Services\ProductStockLayerService;

class StockAuditService
{
    private const PER_PAGE = 25;

    public function __construct(
        private readonly ProductStockLayerService $stockLayers,
        private readonly ProductStockAdjustmentService $adjustments,
    ) {}

    // ── Queries ────────────────────────────────────────────────────

    public function listForBusiness(Business $business): LengthAwarePaginator
    {
        return StockAudit::query()
            ->where('business_id', $business->id)
            ->withCount('lines')
            ->orderByDesc('audit_date')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);
    }

    public function businessHasAudits(Business $business): bool
    {
        return StockAudit::query()->where('business_id', $business->id)->exists();
    }

    public function auditForBusiness(Business $business, StockAudit $audit): StockAudit
    {
        abort_unless((int) $audit->business_id === (int) $business->id, 404);

        return $audit;
    }

    public function productsForPreview(Business $business): int
    {
        return Product::query()
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->where('is_bundle', false)
            ->where('has_variants', false) // stock is counted per variant
            ->count();
    }

    // ── Mutations ──────────────────────────────────────────────────

    public function create(Business $business, array $data, User $user): StockAudit
    {
        return DB::transaction(function () use ($business, $data, $user): StockAudit {
            $audit = StockAudit::create([
                'business_id'  => $business->id,
                'audit_number' => $this->nextAuditNumber($business),
                'audit_date'   => $data['audit_date'],
                'status'       => StockAudit::STATUS_OPEN,
                'notes'        => $data['notes'] ?? null,
                'created_by'   => $user->id,
            ]);

            // Snapshot all active, non-bundle products
            $products = Product::query()
                ->where('business_id', $business->id)
                ->where('is_active', true)
                ->where('is_bundle', false)
                ->where('has_variants', false) // stock is counted per variant
                ->orderBy('name')
                ->get(['id', 'name', 'sku', 'unit', 'stock_quantity']);

            $lines = $products->values()->map(fn ($p, $i) => [
                'stock_audit_id' => $audit->id,
                'product_id'     => $p->id,
                'product_name'   => $p->name,
                'sku'            => $p->sku,
                'unit'           => $p->unit,
                'expected_qty'   => (float) $p->stock_quantity,
                'counted_qty'    => null,
                'notes'          => null,
                'sort_order'     => $i,
                'created_at'     => now(),
                'updated_at'     => now(),
            ])->all();

            foreach (array_chunk($lines, 500) as $chunk) {
                StockAuditLine::insert($chunk);
            }

            return $audit;
        });
    }

    public function saveLines(StockAudit $audit, array $lines): void
    {
        abort_if($audit->isFinalized(), 422, 'Cannot edit a finalized audit.');

        DB::transaction(function () use ($audit, $lines): void {
            foreach ($lines as $lineId => $data) {
                $countedRaw = $data['counted_qty'] ?? null;
                $counted    = ($countedRaw !== null && $countedRaw !== '')
                    ? max(0, (float) $countedRaw)
                    : null;

                StockAuditLine::where('stock_audit_id', $audit->id)
                    ->where('id', (int) $lineId)
                    ->update([
                        'counted_qty' => $counted,
                        'notes'       => isset($data['notes']) ? substr((string) $data['notes'], 0, 500) : null,
                        'updated_at'  => now(),
                    ]);
            }
        });
    }

    public function finalize(StockAudit $audit, User $user): void
    {
        abort_if($audit->isFinalized(), 422, 'Audit is already finalized.');

        DB::transaction(function () use ($audit, $user): void {
            // Apply counted quantities to product stock
            $lines = StockAuditLine::query()
                ->where('stock_audit_id', $audit->id)
                ->whereNotNull('counted_qty')
                ->whereNotNull('product_id')
                ->get();

            // Checkout sells from batches, so the counted figure must reach them too,
            // not just stock_quantity. Each change is logged against this audit.
            foreach ($lines as $line) {
                $product = Product::query()
                    ->where('business_id', $audit->business_id)
                    ->whereKey($line->product_id)
                    ->lockForUpdate()
                    ->first();
                if ($product === null) {
                    continue;
                }

                $before = (float) $product->stock_quantity;
                $counted = max(0.0, (float) $line->counted_qty);
                if (abs($counted - $before) <= 0.0005) {
                    continue;
                }

                $product->stock_quantity = $counted;
                $product->save();

                $changes = $this->stockLayers->reconcileLayersToStock($product, $counted);
                $this->adjustments->record(
                    $product, $before, $counted, $changes,
                    ProductStockAdjustment::SOURCE_STOCK_AUDIT,
                    'Stock audit '.$audit->audit_number,
                    $user->id,
                    null,
                    (int) $audit->id,
                );
            }

            $audit->update([
                'status'       => StockAudit::STATUS_FINALIZED,
                'finalized_at' => now(),
                'finalized_by' => $user->id,
            ]);
        });

        try {
            $audit->refresh();
            $business = \Modules\Business\Models\Business::find($audit->business_id);
            if ($business) {
                $lineCount    = StockAuditLine::where('stock_audit_id', $audit->id)->whereNotNull('counted_qty')->count();
                $varianceCount = StockAuditLine::where('stock_audit_id', $audit->id)
                    ->whereNotNull('counted_qty')
                    ->whereColumn('counted_qty', '!=', 'expected_qty')
                    ->count();
                app(\Modules\AutomationEditor\Services\AutomationRunnerService::class)->dispatch('stock.audit.finalized', $business, [
                    'event' => 'stock.audit.finalized',
                    'audit' => [
                        'id'             => $audit->id,
                        'reference'      => $audit->audit_number,
                        'audit_date'     => $audit->audit_date,
                        'finalized_at'   => $audit->finalized_at?->toIso8601String(),
                        'lines_counted'  => $lineCount,
                        'variance_count' => $varianceCount,
                    ],
                ]);
            }
        } catch (\Throwable) {}
    }

    public function delete(StockAudit $audit): void
    {
        abort_if($audit->isFinalized(), 422, 'Cannot delete a finalized audit.');
        $audit->delete();
    }

    // ── Private helpers ────────────────────────────────────────────

    private function nextAuditNumber(Business $business): string
    {
        $last = StockAudit::query()
            ->where('business_id', $business->id)
            ->orderByDesc('id')
            ->value('audit_number');

        if ($last && preg_match('/AUD-(\d+)$/i', $last, $m)) {
            return 'AUD-' . str_pad((int) $m[1] + 1, 4, '0', STR_PAD_LEFT);
        }

        return 'AUD-0001';
    }
}
