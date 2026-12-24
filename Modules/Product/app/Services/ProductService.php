<?php

namespace Modules\Product\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductStockAdjustment;

class ProductService
{
    public function __construct(
        private readonly ProductImageService $productImageService,
        private readonly ProductBundleService $productBundleService,
        private readonly ProductStockLayerService $productStockLayerService,
        private readonly ProductStockAdjustmentService $productStockAdjustmentService,
    ) {
    }

    public function listForBusiness(
        ?Business $business,
        string $search = '',
        ?int $categoryId = null,
        ?int $brandId = null,
        ?string $status = null,
        int $perPage = 20,
    ): LengthAwarePaginator|Collection {
        if (!$business instanceof Business) {
            return new Collection();
        }

        $query = $business->products()
            ->with([
                'categories',
                'brands',
                'productUnit',
                'imageFile',
                'productImages.file',
                'bundleItems.itemProduct',
            ])
            ->orderBy('name');

        if ($search !== '') {
            $term = '%' . $search . '%';
            $query->where(function ($q) use ($term): void {
                $q->where('name', 'like', $term)
                  ->orWhere('sku', 'like', $term)
                  ->orWhere('description', 'like', $term);
            });
        }

        if ($categoryId !== null) {
            $query->whereHas('categories', fn ($q) => $q->where('product_categories.id', $categoryId));
        }

        if ($brandId !== null) {
            $query->whereHas('brands', fn ($q) => $q->where('product_brands.id', $brandId));
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        return $query->paginate($perPage);
    }

    public function create(Business $business, array $data): Product
    {
        $categoryIds = $data['product_category_ids'] ?? [];
        $brandIds = $data['product_brand_ids'] ?? [];
        $fileIds = $data['file_manager_file_ids'] ?? null;
        $isBundle = (bool) ($data['is_bundle'] ?? false);
        $bundleItems = $data['bundle_items'] ?? [];
        unset(
            $data['product_category_ids'],
            $data['product_brand_ids'],
            $data['file_manager_file_ids'],
            $data['bundle_items'],
        );
        $data['is_bundle'] = false;

        $product = $business->products()->create($data);
        $product->categories()->sync($categoryIds);
        $product->brands()->sync($brandIds);

        if (is_array($fileIds)) {
            $this->productImageService->syncProductImages($product, $fileIds);
        }

        $this->productBundleService->syncBundleItems($product, $isBundle, is_array($bundleItems) ? $bundleItems : []);

        $product = $product->load(['categories', 'brands', 'productUnit', 'imageFile', 'productImages.file', 'bundleItems.itemProduct']);

        try {
            app(\Modules\AutomationEditor\Services\AutomationRunnerService::class)->dispatch('product.created', $business, [
                'event'   => 'product.created',
                'product' => ['id' => $product->id, 'name' => $product->name, 'sku' => $product->sku, 'price' => (float) $product->unit_price, 'category' => $product->categories->first()?->name],
            ]);
        } catch (\Throwable) {}

        return $product;
    }

    /**
     * $stockBranchId: set when stock is kept per branch. The stock_quantity typed
     * is then that branch's count, so it changes that branch's batches and moves
     * the product's total by the difference instead of replacing it.
     */
    public function update(Product $product, array $data, ?int $stockBranchId = null): Product
    {
        $categoryIds = $data['product_category_ids'] ?? null;
        $brandIds = $data['product_brand_ids'] ?? null;
        $fileIds = $data['file_manager_file_ids'] ?? null;
        $oldPrice = (float) $product->unit_price;
        $isBundle = array_key_exists('is_bundle', $data) ? (bool) $data['is_bundle'] : $product->is_bundle;
        $bundleItems = $data['bundle_items'] ?? null;
        unset(
            $data['product_category_ids'],
            $data['product_brand_ids'],
            $data['file_manager_file_ids'],
            $data['bundle_items'],
        );
        unset($data['is_bundle']);

        // Stock edit extras: the count the form was opened with (to refuse a save
        // that would undo sales made meanwhile), why it changed and who changed it.
        $expectedStock = isset($data['stock_quantity_expected']) ? (float) $data['stock_quantity_expected'] : null;
        $adjustReason = $data['stock_adjustment_reason'] ?? null;
        $adjustedBy = $data['stock_adjusted_by'] ?? auth()->id();
        unset($data['stock_quantity_expected'], $data['stock_adjustment_reason'], $data['stock_adjusted_by']);

        $branchTarget = null;
        if ($stockBranchId !== null && array_key_exists('stock_quantity', $data)) {
            $branchTarget = $data['stock_quantity'] !== null ? max(0.0, (float) $data['stock_quantity']) : null;
            unset($data['stock_quantity']);
        }

        DB::transaction(function () use ($product, $data, $stockBranchId, $branchTarget, $expectedStock, $adjustReason, $adjustedBy): void {
            // Locked so a sale can't land between the check below and the save
            $oldStock = (float) Product::query()->whereKey($product->id)->lockForUpdate()->value('stock_quantity');

            if ($branchTarget !== null) {
                $branchStock = $this->productStockLayerService->branchStock($product, $stockBranchId);
                $this->assertStockUnchanged($expectedStock, $branchStock);

                $product->fill($data);
                $product->save();

                if (abs($branchTarget - $branchStock) > 0.0005) {
                    $changes = $this->productStockLayerService->reconcileLayersToStock($product, $branchTarget, $stockBranchId);
                    $product->stock_quantity = max(0.0, round($oldStock + $branchTarget - $branchStock, 3));
                    $product->save();
                    $this->productStockAdjustmentService->record(
                        $product, $branchStock, $branchTarget, $changes,
                        ProductStockAdjustment::SOURCE_PRODUCT_EDIT, $adjustReason, $adjustedBy, $stockBranchId,
                    );
                }

                return;
            }

            $stockChanged = array_key_exists('stock_quantity', $data)
                && $data['stock_quantity'] !== null
                && abs((float) $data['stock_quantity'] - $oldStock) > 0.0005;
            if (array_key_exists('stock_quantity', $data) && $data['stock_quantity'] !== null) {
                $this->assertStockUnchanged($expectedStock, $oldStock);
            }

            $product->fill($data);
            $product->save();

            if ($stockChanged) {
                $target = (float) $data['stock_quantity'];
                $changes = $this->productStockLayerService->reconcileLayersToStock($product, $target);
                $this->productStockAdjustmentService->record(
                    $product, $oldStock, $target, $changes,
                    ProductStockAdjustment::SOURCE_PRODUCT_EDIT, $adjustReason, $adjustedBy,
                );
            }
        });

        $this->productStockLayerService->moveBatchesToProductPrice($product, $oldPrice);

        if (is_array($categoryIds)) {
            $product->categories()->sync($categoryIds);
        }

        if (is_array($brandIds)) {
            $product->brands()->sync($brandIds);
        }

        if (is_array($fileIds)) {
            $this->productImageService->syncProductImages($product, $fileIds);
        }

        $this->productBundleService->syncBundleItems(
            $product,
            $isBundle,
            is_array($bundleItems) ? $bundleItems : [],
        );

        $product = $product->load(['categories', 'brands', 'productUnit', 'imageFile', 'productImages.file', 'bundleItems.itemProduct']);

        try {
            $business = $product->business ?? \Modules\Business\Models\Business::find($product->business_id);
            if ($business) {
                app(\Modules\AutomationEditor\Services\AutomationRunnerService::class)->dispatch('product.updated', $business, [
                    'event'   => 'product.updated',
                    'product' => ['id' => $product->id, 'name' => $product->name, 'sku' => $product->sku, 'price' => (float) $product->unit_price, 'old_price' => $oldPrice],
                ]);
            }
        } catch (\Throwable) {}

        return $product;
    }

    /**
     * The form sends the count it was opened with. If stock moved since (a sale on
     * another till), saving the typed count would silently undo it.
     */
    private function assertStockUnchanged(?float $expected, float $current): void
    {
        if ($expected === null || abs($expected - $current) <= 0.0005) {
            return;
        }

        $fmt = fn (float $n) => rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.');

        throw ValidationException::withMessages([
            'stock_quantity' => ["Stock changed from {$fmt($expected)} to {$fmt($current)} since you opened this product. Close it and open it again to see the latest count."],
        ]);
    }

    public function delete(Product $product): bool
    {
        if ($product->is_bundle) {
            $product->bundleItems()->delete();
        }

        $snapshot = ['id' => $product->id, 'name' => $product->name, 'sku' => $product->sku ?? null];
        $deleted = (bool) $product->delete();

        if ($deleted) {
            \Modules\Developers\Support\BusinessEvent::fireFor('product.deleted', (int) $product->business_id, ['product' => $snapshot]);
        }

        return $deleted;
    }

    public function productForBusiness(Business $business, Product $product): ?Product
    {
        if ((int) $product->business_id !== (int) $business->id) {
            return null;
        }

        return $product;
    }

    public function loadForShow(Product $product): Product
    {
        return $product->load([
            'categories',
            'brands',
            'productUnit',
            'imageFile',
            'productImages.file',
            'bundleItems.itemProduct.productUnit',
            'bundleItems.itemProduct.imageFile',
            'sellingUnits',
        ]);
    }
}
