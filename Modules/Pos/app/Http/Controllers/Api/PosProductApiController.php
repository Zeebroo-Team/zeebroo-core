<?php

namespace Modules\Pos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;
use Modules\Pos\Services\PosProductExportService;
use Modules\Pos\Services\PosProductQuickCreateService;
use Modules\Pos\Services\PosSettingsService;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductBrand;
use Modules\Product\Models\ProductCategory;
use Modules\Product\Services\ProductCountryService;
use Modules\Product\Services\ProductInstallmentService;
use Modules\Product\Services\ProductLoyaltyPricingService;
use Modules\Product\Services\ProductService;
use Modules\Product\Services\ProductStockLayerService;
use Modules\Product\Services\ProductVariantService;

class PosProductApiController extends Controller
{
    use ResolvesPosBusinessForApi;

    public function __construct(
        private readonly PosProductQuickCreateService $quickCreate,
        private readonly ProductService $productService,
        private readonly ProductStockLayerService $stockLayers,
        private readonly PosSettingsService $posSettings,
        private readonly PosProductExportService $exporter,
        private readonly ProductCountryService $countries,
        private readonly ProductVariantService $variants,
        private readonly \Modules\Pos\Services\PosProductImportService $importer,
        private readonly ProductLoyaltyPricingService $loyalty,
        private readonly ProductInstallmentService $installments,
        private readonly \Modules\Product\Services\ProductSerialService $serials,
    ) {
    }

    /**
     * Filter a client-submitted delivery_methods payload down to partners the
     * business currently has enabled, and dedupe by key.
     *
     * @param  array<int, array{key?: string, price?: mixed}>  $submitted
     * @return list<array{key: string, price: float}>
     */
    private function filterDeliveryMethods(\Modules\Business\Models\Business $business, array $submitted): array
    {
        $enabledKeys = $this->posSettings->enabledDeliveryMethodKeys($business);
        $out = [];
        foreach ($submitted as $row) {
            $key = $row['key'] ?? null;
            if (! is_string($key) || ! in_array($key, $enabledKeys, true) || isset($out[$key])) {
                continue;
            }
            $out[$key] = ['key' => $key, 'price' => isset($row['price']) ? (float) $row['price'] : 0.0];
        }

        return array_values($out);
    }

    /**
     * Normalize a client-submitted tags payload: trim, drop blanks, dedupe (case-insensitive).
     *
     * @param  array<int, mixed>  $submitted
     * @return list<string>
     */
    private function normalizeTags(array $submitted): array
    {
        $seen = [];
        $out  = [];
        foreach ($submitted as $tag) {
            $tag = trim((string) $tag);
            if ($tag === '') {
                continue;
            }
            $key = mb_strtolower($tag);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $tag;
        }

        return $out;
    }

    /**
     * Reject origin/manufacture country ids that aren't this business's.
     */
    private function validateCountries(\Modules\Business\Models\Business $business, Request $request): ?JsonResponse
    {
        $errors = [];
        foreach (['origin_country_id' => 'Country of Origin', 'manufacture_country_id' => 'Country of Manufacture'] as $key => $label) {
            $id = $request->input($key);
            if ($id !== null && $id !== '' && (! is_numeric($id) || ! $this->countries->belongsToBusiness($business, $id))) {
                $errors[$key] = ["The selected {$label} is invalid."];
            }
        }

        return $errors
            ? response()->json(['message' => reset($errors)[0], 'errors' => $errors], 422)
            : null;
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'inv_products');

        if ($bad = $this->validateCountries($business, $request)) {
            return $bad;
        }

        // Checked before the product exists so a bad loyalty offer saves nothing.
        $loyaltyFill = $this->loyalty->fromRequest($request);
        $installmentFill = $this->installments->fromRequest($request, $business->id);

        // The desktop/POS clients scope stock to the branch the user currently has
        // selected via the X-Branch-Id header (or a branch query/body param), rather
        // than requiring every caller to pass branch_id explicitly.
        $branchId = $request->input('branch_id') ?? $request->query('branch') ?? $request->header('X-Branch-Id');
        $branchId = is_numeric($branchId) ? (int) $branchId : null;

        $input = $request->all();
        if ($branchId !== null && ! isset($input['branch_id'])) {
            $input['branch_id'] = $branchId;
        }

        try {
            $quickResult = $this->quickCreate->create($business, $input);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => $e->getMessage() ?: 'Could not save product.',
                'errors'  => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Could not save the product because of a server problem. Please try again. If it keeps happening, contact support.',
            ], 500);
        }

        // Sync extended fields when provided
        if (isset($quickResult['id'])) {
            $product = $business->products()->find($quickResult['id']);
            if ($product) {
                $fill = [];
                if ($request->filled('description'))         $fill['description']          = $request->input('description');
                if ($request->has('tags'))                   $fill['tags']                 = $this->normalizeTags((array) $request->input('tags', []));
                if ($request->filled('model_no'))            $fill['model_no']             = $request->input('model_no');
                if ($request->filled('size'))                $fill['size']                 = $request->input('size');
                if ($request->filled('origin_country_id'))   $fill['origin_country_id']    = (int) $request->input('origin_country_id');
                if ($request->filled('manufacture_country_id')) $fill['manufacture_country_id'] = (int) $request->input('manufacture_country_id');
                // Importers send country names instead of ids.
                foreach (['origin_country' => 'origin_country_id', 'manufacture_country' => 'manufacture_country_id'] as $nameKey => $idKey) {
                    if (! isset($fill[$idKey]) && is_string($request->input($nameKey))) {
                        $country = $this->countries->findOrCreateByName($business, $request->input($nameKey));
                        if ($country) $fill[$idKey] = $country->id;
                    }
                }
                if ($request->filled('mfg_date'))            $fill['mfg_date']             = $request->input('mfg_date');
                if ($request->filled('exp_date'))            $fill['exp_date']             = $request->input('exp_date');
                if ($request->has('cost_price'))             $fill['cost_price']           = $request->input('cost_price') !== null ? (float) $request->input('cost_price') : null;
                if ($request->has('wholesale_price'))        $fill['wholesale_price']      = $request->input('wholesale_price') !== null ? (float) $request->input('wholesale_price') : null;
                if ($request->has('is_active'))              $fill['is_active']            = $request->boolean('is_active');
                if ($request->has('has_warranty'))           $fill['has_warranty']         = $request->boolean('has_warranty');
                if ($request->filled('warranty_duration'))   $fill['warranty_duration']    = $request->input('warranty_duration');
                if ($request->has('warranty_duration') && !$request->filled('warranty_duration')) $fill['warranty_duration'] = null;
                if ($request->has('track_expiry'))           $fill['track_expiry']         = $request->boolean('track_expiry');
                if ($request->has('delivery_methods')) {
                    $fill['delivery_methods'] = $this->filterDeliveryMethods($business, (array) $request->input('delivery_methods', []));
                    $fill['courier_delivery'] = ! empty($fill['delivery_methods']);
                } elseif ($request->has('courier_delivery')) {
                    $fill['courier_delivery'] = $request->boolean('courier_delivery');
                }
                if ($request->has('loyalty_redeemable'))     $fill['loyalty_redeemable']   = $request->boolean('loyalty_redeemable');
                if ($request->has('is_customer_required'))   $fill['is_customer_required'] = $request->boolean('is_customer_required');
                if ($request->has('is_rental'))              $fill['is_rental']            = $request->boolean('is_rental');
                if ($request->has('rental_daily_rate'))      $fill['rental_daily_rate']     = $request->input('rental_daily_rate') !== null ? (float) $request->input('rental_daily_rate') : null;
                if ($request->has('rental_max_days'))        $fill['rental_max_days']       = $request->input('rental_max_days') !== null ? (int) $request->input('rental_max_days') : null;
                if ($request->has('rental_late_fee_multiplier')) $fill['rental_late_fee_multiplier'] = $request->input('rental_late_fee_multiplier') !== null ? (float) $request->input('rental_late_fee_multiplier') : null;
                if ($request->has('rental_needs_cleaning'))  $fill['rental_needs_cleaning'] = $request->boolean('rental_needs_cleaning');
                if ($request->has('is_subscription'))        $fill['is_subscription']      = $request->boolean('is_subscription');
                if ($request->has('subscription_recurring_period')) $fill['subscription_recurring_period'] = $request->input('subscription_recurring_period') ?: null;
                if ($request->has('subscription_free_trial')) $fill['subscription_free_trial'] = $request->boolean('subscription_free_trial');
                if ($request->has('item_wise_tax'))          $fill['item_wise_tax']        = $request->boolean('item_wise_tax');
                if ($request->has('item_wise_discount'))     $fill['item_wise_discount']   = $request->boolean('item_wise_discount');
                if ($request->has('is_dynamic_pricing'))     $fill['is_dynamic_pricing']   = $request->boolean('is_dynamic_pricing');
                if ($request->has('dynamic_price_qty_linked')) $fill['dynamic_price_qty_linked'] = $request->boolean('dynamic_price_qty_linked');
                if ($request->has('is_changeable_price'))    $fill['is_changeable_price']  = $request->boolean('is_changeable_price');
                if ($request->has('track_serial'))           $fill['track_serial']         = $request->boolean('track_serial');
                $fill += $loyaltyFill;
                $fill += $installmentFill;
                if ($fill) $product->fill($fill)->save();

                if ($request->has('product_category_ids')) {
                    $ids = array_filter(array_map('intval', (array) $request->input('product_category_ids', [])), fn ($id) => $id > 0);
                    $product->categories()->sync($ids);
                }
                if ($request->has('product_brand_ids')) {
                    $ids = array_filter(array_map('intval', (array) $request->input('product_brand_ids', [])), fn ($id) => $id > 0);
                    $product->brands()->sync($ids);
                }
                if ($request->has('file_manager_file_ids')) {
                    $fileIds = array_filter(array_map('intval', (array) $request->input('file_manager_file_ids', [])), fn ($id) => $id > 0);
                    if ($fileIds) {
                        $this->productService->update($product, ['file_manager_file_ids' => $fileIds]);
                    }
                }
                if ($request->has('is_bundle')) {
                    $isBundle    = $request->boolean('is_bundle');
                    $bundleItems = (array) $request->input('bundle_items', []);
                    $this->productService->update($product, ['is_bundle' => $isBundle, 'bundle_items' => $bundleItems]);
                }

                // Create one stock layer per opening batch
                $openingBatches = (array) $request->input('opening_batches', []);
                foreach ($openingBatches as $batch) {
                    $qty = (float) ($batch['quantity'] ?? 0);
                    if ($qty <= 0) continue;
                    $cost     = isset($batch['cost_price'])      && $batch['cost_price']      !== null ? (float) $batch['cost_price']      : (float) ($product->cost_price ?? 0);
                    $selling  = isset($batch['selling_price'])   && $batch['selling_price']   !== null ? (float) $batch['selling_price']   : null;
                    // Linked dynamic pricing (1 unit = 1.00): the batch is always sold at 1.00,
                    // not at the default cost-plus-markup price.
                    if ($selling === null && $request->boolean('is_dynamic_pricing') && $request->boolean('dynamic_price_qty_linked')) {
                        $selling = 1.0;
                    }
                    $wholesale = isset($batch['wholesale_price']) && $batch['wholesale_price'] !== null ? (float) $batch['wholesale_price'] : ($product->wholesale_price !== null ? (float) $product->wholesale_price : null);
                    $layer = $this->stockLayers->createManualLayer($business, $product, $qty, $cost, $selling, $wholesale, $branchId);

                    // Serial-tracked product: the opening batch's serials come into stock with it
                    if ($product->track_serial && ! empty($batch['serial_numbers'])) {
                        try {
                            $serials = $this->serials->parseList($batch['serial_numbers']);
                            $this->serials->addToStock($product, $serials, [
                                'branch_id'              => $branchId,
                                'product_stock_layer_id' => $layer->id,
                                'source'                 => 'opening',
                            ]);
                        } catch (ValidationException $e) {
                            // The product is saved: report the serial problem without losing it
                            $quickResult['serial_warning'] = collect($e->errors())->flatten()->first();
                        }
                    }
                }
            }
        }

        return response()->json([
            'message' => 'Product added.',
            'data'    => $quickResult,
        ], 201);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'inv_products');

        if (! $this->productService->productForBusiness($business, $product)) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        if ($bad = $this->validateCountries($business, $request)) {
            return $bad;
        }

        $data = $request->validate([
            'name'                      => 'sometimes|required|string|max:255',
            'sku'                       => 'nullable|string|max:120',
            'model_no'                  => 'nullable|string|max:120',
            'size'                      => 'nullable|string|max:120',
            'origin_country_id'         => 'nullable|integer',
            'manufacture_country_id'    => 'nullable|integer',
            'mfg_date'                  => 'nullable|date',
            'exp_date'                  => 'nullable|date',
            'description'               => 'nullable|string|max:5000',
            'tags'                      => 'nullable|array',
            'tags.*'                    => 'string|max:60',
            'unit_price'                => 'nullable|numeric|min:0',
            'cost_price'                => 'nullable|numeric|min:0',
            'wholesale_price'           => 'nullable|numeric|min:0',
            'stock_quantity'            => 'nullable|numeric|min:0',
            // The count the form was opened with: refused if stock moved since
            'stock_quantity_expected'   => 'nullable|numeric',
            'stock_adjustment_reason'   => 'nullable|string|max:255',
            'product_unit_id'           => 'nullable|integer',
            'is_active'                 => 'boolean',
            'is_bundle'                 => 'boolean',
            'has_warranty'              => 'boolean',
            'warranty_duration'         => 'nullable|string|max:120',
            'track_expiry'              => 'boolean',
            'courier_delivery'          => 'boolean',
            'delivery_methods'          => 'nullable|array',
            'delivery_methods.*.key'    => 'required_with:delivery_methods|string|in:' . implode(',', PosSettingsService::DELIVERY_METHOD_KEYS),
            'delivery_methods.*.price'  => 'nullable|numeric|min:0',
            'loyalty_redeemable'        => 'boolean',
            'is_customer_required'      => 'boolean',
            'is_rental'                 => 'boolean',
            'rental_daily_rate'         => 'nullable|numeric|min:0',
            'rental_max_days'           => 'nullable|integer|min:1',
            'rental_late_fee_multiplier' => 'nullable|numeric|min:0',
            'rental_needs_cleaning'     => 'boolean',
            'is_subscription'           => 'boolean',
            'subscription_recurring_period' => 'nullable|string|in:weekly,monthly,quarterly,yearly',
            'subscription_free_trial'   => 'boolean',
            'item_wise_tax'             => 'boolean',
            'item_wise_discount'        => 'boolean',
            'is_dynamic_pricing'        => 'boolean',
            'dynamic_price_qty_linked'  => 'boolean',
            'is_changeable_price'       => 'boolean',
            'track_serial'              => 'boolean',
            'product_category_ids'      => 'nullable|array',
            'product_category_ids.*'    => 'integer',
            'product_brand_ids'         => 'nullable|array',
            'product_brand_ids.*'       => 'integer',
            'file_manager_file_ids'     => 'nullable|array',
            'file_manager_file_ids.*'   => 'integer',
            'bundle_items'              => 'nullable|array',
            'bundle_items.*.product_id' => 'required_with:bundle_items|integer',
            'bundle_items.*.quantity'   => 'required_with:bundle_items|numeric|min:0.001',
        ]);
        $data['stock_adjusted_by'] = $request->user()?->id;

        if ($request->has('tags'))                   $data['tags']                 = $this->normalizeTags((array) $request->input('tags', []));
        if ($request->has('is_active'))              $data['is_active']            = $request->boolean('is_active');
        if ($request->has('is_bundle'))              $data['is_bundle']            = $request->boolean('is_bundle');
        if ($request->has('has_warranty'))           $data['has_warranty']         = $request->boolean('has_warranty');
        if ($request->has('track_expiry'))           $data['track_expiry']         = $request->boolean('track_expiry');
        if ($request->has('delivery_methods')) {
            $data['delivery_methods'] = $this->filterDeliveryMethods($business, (array) $request->input('delivery_methods', []));
            $data['courier_delivery'] = ! empty($data['delivery_methods']);
        } elseif ($request->has('courier_delivery')) {
            $data['courier_delivery'] = $request->boolean('courier_delivery');
        }
        if ($request->has('loyalty_redeemable'))     $data['loyalty_redeemable']   = $request->boolean('loyalty_redeemable');
        if ($request->has('is_customer_required'))   $data['is_customer_required'] = $request->boolean('is_customer_required');
        if ($request->has('is_rental'))              $data['is_rental']            = $request->boolean('is_rental');
        if ($request->has('rental_daily_rate'))      $data['rental_daily_rate']     = $request->input('rental_daily_rate') !== null ? (float) $request->input('rental_daily_rate') : null;
        if ($request->has('rental_max_days'))        $data['rental_max_days']       = $request->input('rental_max_days') !== null ? (int) $request->input('rental_max_days') : null;
        if ($request->has('rental_late_fee_multiplier')) $data['rental_late_fee_multiplier'] = $request->input('rental_late_fee_multiplier') !== null ? (float) $request->input('rental_late_fee_multiplier') : null;
        if ($request->has('rental_needs_cleaning'))  $data['rental_needs_cleaning'] = $request->boolean('rental_needs_cleaning');
        if ($request->has('is_subscription'))        $data['is_subscription']      = $request->boolean('is_subscription');
        if ($request->has('subscription_recurring_period')) $data['subscription_recurring_period'] = $request->input('subscription_recurring_period') ?: null;
        if ($request->has('subscription_free_trial')) $data['subscription_free_trial'] = $request->boolean('subscription_free_trial');
        if ($request->has('item_wise_tax'))          $data['item_wise_tax']        = $request->boolean('item_wise_tax');
        if ($request->has('item_wise_discount'))     $data['item_wise_discount']   = $request->boolean('item_wise_discount');
        if ($request->has('is_dynamic_pricing'))     $data['is_dynamic_pricing']   = $request->boolean('is_dynamic_pricing');
        if ($request->has('dynamic_price_qty_linked')) $data['dynamic_price_qty_linked'] = $request->boolean('dynamic_price_qty_linked');
        if ($request->has('is_changeable_price'))    $data['is_changeable_price']  = $request->boolean('is_changeable_price');
        if ($request->has('track_serial'))           $data['track_serial']         = $request->boolean('track_serial');
        $data = $this->loyalty->fromRequest($request) + $data;
        $data = $this->installments->fromRequest($request, $business->id) + $data;

        // A main product with variants holds no stock and can't become a
        // bundle / rental / subscription / dynamic-pricing product.
        if ($product->has_variants) {
            unset($data['stock_quantity'], $data['stock_quantity_expected'], $data['bundle_items']);
            // Variants have their own prices; only the loyalty offer (inherited by them) applies.
            $data['loyalty_price'] = null;
            $data['loyalty_wholesale_price'] = null;
            foreach (['is_bundle' => 'Bundle', 'is_rental' => 'Rental', 'is_subscription' => 'Subscription', 'is_dynamic_pricing' => 'Dynamic Pricing'] as $flag => $label) {
                if (! empty($data[$flag])) {
                    return response()->json([
                        'message' => "A product with variants cannot be a $label product.",
                        'errors'  => [$flag => ["A product with variants cannot be a $label product."]],
                    ], 422);
                }
            }
        }

        $oldPrice = (float) $product->unit_price;

        // Stock kept per branch: the typed count is the current branch's
        $branchId = $request->query('branch') ?? $request->header('X-Branch-Id');
        $stockBranchId = is_numeric($branchId) && (bool) get_settings('business.branch_stock_separate', false, $business)
            ? (int) $branchId
            : null;

        $this->productService->update($product, $data, $stockBranchId);

        // Keep variants' name, category, brand and shared options in step with the main product
        if ($product->has_variants) {
            $this->variants->propagateFromParent($product);
        }

        // Only after a price change: products priced per batch on purpose shouldn't prompt on every save.
        $otherPriced = (float) $product->unit_price !== $oldPrice ? $this->stockLayers->batchesOnOtherPrice($product) : collect();

        return response()->json([
            'message' => 'Product updated.',
            'data'    => [
                'id'   => $product->id,
                'name' => $product->fresh()->name,
                'batches_on_other_price' => $otherPriced->map(fn ($layer) => [
                    'id'                 => (int) $layer->id,
                    'batch_sku'          => $layer->batch_sku,
                    'selling_unit_price' => (float) $layer->selling_unit_price,
                    'quantity_remaining' => (float) $layer->quantity_remaining,
                ])->values(),
            ],
        ]);
    }

    /**
     * Set the selling price and opening stock of an unpriced product from the POS
     * grid (used for products brought in by the SQL dump import).
     */
    public function quickSetup(Request $request, Product $product): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'inv_products');

        if (! $this->productService->productForBusiness($business, $product)) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        $branchId = $request->input('branch_id') ?? $request->query('branch') ?? $request->header('X-Branch-Id');
        $input = $request->all();
        $input['branch_id'] = is_numeric($branchId) ? (int) $branchId : null;

        try {
            $card = $this->quickCreate->setup($business, $product, $input);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => $e->getMessage() ?: 'Could not set up product.',
                'errors'  => $e->errors(),
            ], 422);
        }

        return response()->json([
            'message' => 'Product ready to sell.',
            'data'    => $card,
        ]);
    }

    public function destroy(Request $request, Product $product): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'inv_products');

        if (! $this->productService->productForBusiness($business, $product)) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        // Product variants: a main product can't be deleted while it has variants
        // (that would cascade into their sales), and a variant only without history.
        if ($product->has_variants && $product->variants()->exists()) {
            return response()->json([
                'message' => 'This product has variants. Delete or deactivate its variants first, or deactivate the product.',
            ], 422);
        }
        if ($product->isVariant()) {
            try {
                $this->variants->deleteVariant($product);
            } catch (ValidationException $e) {
                return response()->json([
                    'message' => collect($e->errors())->flatten()->first(),
                    'errors'  => $e->errors(),
                ], 422);
            }

            return response()->json(['message' => 'Product deleted.']);
        }

        $this->productService->delete($product);

        return response()->json(['message' => 'Product deleted.']);
    }

    /**
     * Inventory → Export Products: paged, full-detail product rows for CSV / PDF export.
     * Same filters as the inventory list, plus `ids[]` to export a hand-picked set.
     */
    public function export(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $data = $request->validate([
            'q'            => ['nullable', 'string', 'max:255'],
            'category'     => ['nullable', 'integer', 'min:0'],
            'brand_id'     => ['nullable', 'integer', 'min:0'],
            'stock_status' => ['nullable', 'in:in_stock,low_stock,out_of_stock'],
            'sort'         => ['nullable', 'in:name_asc,name_desc,price_asc,price_desc,stock_asc,stock_desc'],
            'ids'          => ['nullable', 'array', 'max:'.PosProductExportService::MAX_PER_PAGE],
            'ids.*'        => ['integer'],
            'page'         => ['nullable', 'integer', 'min:1'],
            'per_page'     => ['nullable', 'integer', 'min:1', 'max:'.PosProductExportService::MAX_PER_PAGE],
        ]);

        $branchId = $request->query('branch') ?? $request->header('X-Branch-Id');

        $result = $this->exporter->rows(
            $business,
            [
                'q'            => $data['q'] ?? null,
                'category_id'  => $data['category'] ?? null,
                'brand_id'     => $data['brand_id'] ?? null,
                'stock_status' => $data['stock_status'] ?? null,
                'sort'         => $data['sort'] ?? 'name_asc',
                'ids'          => $data['ids'] ?? [],
            ],
            (int) ($data['page'] ?? 1),
            (int) ($data['per_page'] ?? 500),
            is_numeric($branchId) ? (int) $branchId : null,
        );

        return response()->json($result);
    }

    public function import(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $request->validate([
            'rows'                  => ['required', 'array', 'min:1', 'max:1000'],
            'rows.*.name'           => ['required', 'string', 'max:255'],
            'rows.*.sku'            => ['nullable', 'string', 'max:120'],
            'rows.*.unit_price'     => ['required', 'numeric', 'min:0'],
            'rows.*.stock_quantity' => ['nullable', 'numeric', 'min:0'],
            'rows.*.wholesale_price' => ['nullable', 'numeric', 'min:0'],
            'rows.*.cost_price'     => ['nullable', 'numeric', 'min:0'],
            'rows.*.category'       => ['nullable', 'string', 'max:255'],
            'rows.*.brand'          => ['nullable', 'string', 'max:255'],
            'rows.*.description'    => ['nullable', 'string', 'max:5000'],
            'rows.*.origin_country'      => ['nullable', 'string', 'max:120'],
            'rows.*.manufacture_country' => ['nullable', 'string', 'max:120'],
            'rows.*.has_warranty'        => ['nullable', 'boolean'],
            'rows.*.warranty_duration'   => ['nullable', 'string', 'max:120'],
            // Product variants (optional): see PosProductImportService
            'rows.*.parent_sku'          => ['nullable', 'string', 'max:120'],
            'rows.*.variant_label'       => ['nullable', 'string', 'max:255'],
            'rows.*.variant_options'     => ['nullable', 'string', 'max:1000'],
            // Branches that receive each row's opening stock (the full quantity per branch).
            'branch_ids'            => ['nullable', 'array'],
            'branch_ids.*'          => [
                'integer',
                \Illuminate\Validation\Rule::exists('branches', 'id')->where(fn ($q) => $q->where('business_id', $business->id)),
            ],
        ]);

        $branchIds = array_values(array_unique(array_map('intval', (array) $request->input('branch_ids', []))));

        // {imported, skipped, errors[]} - same shape as always
        return response()->json($this->importer->import($business, array_values($request->input('rows')), $branchIds));
    }

    /**
     * CSV import preview: which of these SKUs are already products, and the
     * option values of their variants. {data: {"<lower sku>": {...}}}
     */
    public function importCheckSkus(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $data = $request->validate([
            'skus'   => ['required', 'array', 'max:1000'],
            'skus.*' => ['nullable', 'string', 'max:120'],
        ]);

        return response()->json(['data' => $this->importer->existingSkus($business, $data['skus'])]);
    }
}
