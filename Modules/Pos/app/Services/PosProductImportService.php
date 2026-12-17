<?php

namespace Modules\Pos\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductBrand;
use Modules\Product\Models\ProductCategory;
use Modules\Product\Models\ProductStockLayer;
use Modules\Product\Services\ProductAttributeService;
use Modules\Product\Services\ProductCountryService;
use Modules\Product\Services\ProductStockLayerService;
use Modules\Product\Services\ProductVariantService;

/**
 * CSV product import (POST online/products/import).
 *
 * Rows without the variant columns are imported exactly as before: one new
 * product per row through PosProductQuickCreateService.
 *
 * Product variants (optional columns):
 *   parent_sku       SKU of the main product the row is a variant of
 *   variant_options  the variant's options in attribute order: "Color=Red;Size=M"
 *   variant_label    informational only (rebuilt from the options)
 *
 * A row whose SKU is referenced by another row's parent_sku is that group's
 * main product (it holds no stock). When the file has no such row, an existing
 * product with that SKU is used. Each group is created / updated through
 * ProductVariantService::sync (never by inserting variant rows directly) in one
 * transaction, so SKU checks, batch SKUs, stock layers and every phase 1 guard
 * apply, and a failing group leaves nothing behind.
 */
class PosProductImportService
{
    private array $catCache = [];

    private array $brandCache = [];

    private array $countryCache = [];

    public function __construct(
        private readonly PosProductQuickCreateService $quickCreate,
        private readonly ProductCountryService $countries,
        private readonly ProductVariantService $variants,
        private readonly ProductAttributeService $attributes,
        private readonly ProductStockLayerService $stockLayers,
    ) {
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<int>  $branchIds
     * @return array{imported: int, skipped: int, errors: list<array{row: int, name: string, message: string}>}
     */
    public function import(Business $business, array $rows, array $branchIds): array
    {
        $this->catCache = $this->brandCache = $this->countryCache = [];
        $rows = array_values($rows);

        // Split variant groups from plain rows. Without variant columns every
        // row is plain and the loop below is the import as it always was.
        $groups = [];      // lower(parent sku) => ['sku' => string, 'main' => ?int, 'variants' => list<int>]
        foreach ($rows as $idx => $row) {
            if ($this->isVariantRow($row)) {
                $parentSku = trim((string) ($row['parent_sku'] ?? ''));
                $key = mb_strtolower($parentSku);
                $groups[$key] ??= ['sku' => $parentSku, 'main' => null, 'variants' => []];
                $groups[$key]['variants'][] = $idx;
            }
        }
        foreach ($rows as $idx => $row) {
            if ($this->isVariantRow($row)) {
                continue;
            }
            $key = mb_strtolower(trim((string) ($row['sku'] ?? '')));
            if ($key !== '' && isset($groups[$key]) && $groups[$key]['main'] === null) {
                $groups[$key]['main'] = $idx;
            }
        }
        $mainRows = [];
        foreach ($groups as $group) {
            if ($group['main'] !== null) {
                $mainRows[$group['main']] = true;
            }
        }

        $imported = 0;
        $skipped  = 0;
        $errors   = [];

        foreach ($rows as $idx => $row) {
            if ($this->isVariantRow($row) || isset($mainRows[$idx])) {
                continue;
            }
            try {
                $this->importPlainRow($business, $row, $branchIds);
                $imported++;
            } catch (ValidationException $e) {
                $skipped++;
                $errors[] = $this->error($idx, $row, collect($e->errors())->flatten()->first() ?? 'Validation failed.');
            } catch (\Throwable $e) {
                $skipped++;
                $errors[] = $this->error($idx, $row, $e->getMessage());
            }
        }

        foreach ($groups as $group) {
            $result = $this->importGroup($business, $rows, $group, $branchIds);
            $imported += $result['imported'];
            $skipped  += count($result['errors']);
            array_push($errors, ...$result['errors']);
        }

        usort($errors, fn ($a, $b) => $a['row'] <=> $b['row']);

        return ['imported' => $imported, 'skipped' => $skipped, 'errors' => $errors];
    }

    /**
     * One product per row - unchanged from the original import.
     *
     * @param  array<string, mixed>  $row
     * @param  list<int>  $branchIds
     */
    private function importPlainRow(Business $business, array $row, array $branchIds): ?Product
    {
        $result  = $this->quickCreate->create($business, [
            'name'           => $row['name'],
            'sku'            => $row['sku'] ?? null,
            'unit_price'     => (float) $row['unit_price'],
            'cost_price'     => $this->costOf($row),
            'stock_quantity' => isset($row['stock_quantity']) ? (float) $row['stock_quantity'] : 0,
            'branch_ids'     => $branchIds,
        ]);

        $product = $business->products()->find($result['id'] ?? null);

        if ($product) {
            $fill2 = [];
            if (!empty($row['description']))    $fill2['description']    = $row['description'];
            if (isset($row['wholesale_price']) && $row['wholesale_price'] !== '') {
                $fill2['wholesale_price'] = (float) $row['wholesale_price'];
            }
            if (! empty($row['has_warranty'])) {
                $fill2['has_warranty']      = true;
                $fill2['warranty_duration'] = trim((string) ($row['warranty_duration'] ?? '')) ?: null;
            }
            foreach (['origin_country' => 'origin_country_id', 'manufacture_country' => 'manufacture_country_id'] as $nameKey => $idKey) {
                $countryName = trim((string) ($row[$nameKey] ?? ''));
                if ($countryName === '') continue;
                $cacheKey = mb_strtolower($countryName);
                $this->countryCache[$cacheKey] ??= $this->countries->findOrCreateByName($business, $countryName)?->id;
                if ($this->countryCache[$cacheKey]) $fill2[$idKey] = $this->countryCache[$cacheKey];
            }
            if ($fill2) $product->fill($fill2)->save();

            if (!empty($row['category'])) {
                $catName = trim($row['category']);
                if (!isset($this->catCache[$catName])) {
                    $cat = ProductCategory::firstOrCreate(
                        ['business_id' => $business->id, 'name' => $catName],
                        ['is_active' => true],
                    );
                    $this->catCache[$catName] = $cat->id;
                }
                $product->categories()->syncWithoutDetaching([$this->catCache[$catName]]);
            }

            if (!empty($row['brand'])) {
                $brandName = trim($row['brand']);
                if (!isset($this->brandCache[$brandName])) {
                    $brand = ProductBrand::firstOrCreate(
                        ['business_id' => $business->id, 'name' => $brandName],
                        ['is_active' => true],
                    );
                    $this->brandCache[$brandName] = $brand->id;
                }
                $product->brands()->syncWithoutDetaching([$this->brandCache[$brandName]]);
            }
        }

        return $product;
    }

    /**
     * A main product + its variant rows, all or nothing.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array{sku: string, main: ?int, variants: list<int>}  $group
     * @param  list<int>  $branchIds
     * @return array{imported: int, errors: list<array{row: int, name: string, message: string}>}
     */
    private function importGroup(Business $business, array $rows, array $group, array $branchIds): array
    {
        $groupIdx = $group['main'] !== null ? [$group['main'], ...$group['variants']] : $group['variants'];
        $failAll = function (string $message) use ($rows, $groupIdx): array {
            return ['imported' => 0, 'errors' => array_map(fn ($i) => $this->error($i, $rows[$i], $message), $groupIdx)];
        };

        if (! $this->variants->enabled($business)) {
            return $failAll('Product variants are turned off. Turn them on in Settings to import variant rows.');
        }
        if ($group['sku'] === '') {
            return $failAll('Enter the main product SKU in "parent_sku" for this variant row.');
        }

        // Parse "Color=Red;Size=M" per row; the first valid row fixes the attribute order
        $rowErrors = [];
        $parsed = [];          // idx => [lower attr => value name]
        $attrNames = null;     // lower attr => display name, in order
        foreach ($group['variants'] as $i) {
            try {
                $options = $this->parseOptions((string) ($rows[$i]['variant_options'] ?? ''));
            } catch (\InvalidArgumentException $e) {
                $rowErrors[$i] = $e->getMessage();
                continue;
            }
            if ($attrNames === null) {
                $attrNames = array_map(fn ($o) => $o['attribute'], $options);
            } elseif (array_keys($options) !== array_keys($attrNames)) {
                $rowErrors[$i] = 'Every variant of a product needs the same options in the same order ('.implode(', ', $attrNames).').';
                continue;
            }
            $parsed[$i] = $options;
        }

        if ($attrNames !== null && count($attrNames) > ProductVariantService::MAX_ATTRIBUTES) {
            return $failAll('A product can have at most '.ProductVariantService::MAX_ATTRIBUTES.' variant options (for example Color, Size, Material).');
        }
        if (count($group['variants']) > ProductVariantService::MAX_VARIANTS) {
            return $failAll('A product can have at most '.ProductVariantService::MAX_VARIANTS.' variants.');
        }
        if ($rowErrors !== []) {
            return $this->groupErrors($rows, $groupIdx, $rowErrors);
        }

        $mainRow = $group['main'] !== null ? $rows[$group['main']] : null;
        if ($mainRow !== null && (float) ($mainRow['stock_quantity'] ?? 0) > 0) {
            return $this->groupErrors($rows, $groupIdx, [
                $group['main'] => 'A product with variants holds no stock itself. Put the stock on its variant rows and set this row to 0.',
            ]);
        }

        // A rolled-back group must not leave category / brand / country ids it
        // created in the caches used by later rows.
        $caches = [$this->catCache, $this->brandCache, $this->countryCache];
        $restore = function () use ($caches) {
            [$this->catCache, $this->brandCache, $this->countryCache] = $caches;
        };

        try {
            $imported = DB::transaction(function () use ($business, $rows, $group, $mainRow, $parsed, $attrNames, $branchIds) {
                $imported = 0;
                $parent = $business->products()->where('sku', $group['sku'])->lockForUpdate()->first();

                if ($parent !== null && $parent->parent_product_id !== null) {
                    throw new PosProductImportGroupException([], 'The product with SKU "'.$group['sku'].'" is itself a variant and cannot have variants.');
                }
                if ($parent === null) {
                    if ($mainRow === null) {
                        throw new PosProductImportGroupException([], 'Main product with SKU "'.$group['sku'].'" was not found. Add a row for it with this SKU, or create it first.');
                    }
                    $parent = $this->importPlainRow($business, array_merge($mainRow, ['stock_quantity' => 0]), []);
                    if ($parent === null) {
                        throw new PosProductImportGroupException([], 'The main product could not be created.');
                    }
                    $imported++;
                } elseif ($mainRow !== null) {
                    // Existing main product: its own fields are left as they are; the row is matched.
                    $imported++;
                }

                // Attributes / values: matched by name (case-insensitive), missing ones created
                $attributeIds = [];
                $valueIdsByAttr = [];
                foreach ($attrNames as $attrKey => $attrName) {
                    $names = array_values(array_unique(array_map(fn ($opts) => $opts[$attrKey]['value'], $parsed)));
                    $found = $this->attributes->findOrCreateValues($business, $attrName, $names);
                    $attributeIds[] = (int) $found['attribute']->id;
                    $valueIdsByAttr[$attrKey] = array_map(fn ($v) => (int) $v->id, $found['values']);
                }

                // An existing main product keeps its attribute order
                $current = array_map('intval', (array) ($parent->variant_attribute_ids ?? []));
                if ($parent->has_variants && $current !== [] && count($current) === count($attributeIds)
                    && array_diff($current, $attributeIds) === []) {
                    $attributeIds = $current;
                }

                $firstBranch = $branchIds[0] ?? null;
                $syncRows = [];
                $syncIdx = [];
                foreach ($parsed as $i => $options) {
                    $row = $rows[$i];
                    $valueIds = [];
                    foreach ($options as $attrKey => $opt) {
                        $valueIds[] = $valueIdsByAttr[$attrKey][mb_strtolower($opt['value'])];
                    }
                    $syncRows[] = [
                        'value_ids'        => $valueIds,
                        'sku'              => filled($row['sku'] ?? null) ? trim((string) $row['sku']) : null,
                        'unit_price'       => $row['unit_price'],
                        'cost_price'       => $this->costOf($row),
                        'wholesale_price'  => isset($row['wholesale_price']) && $row['wholesale_price'] !== '' ? $row['wholesale_price'] : null,
                        'opening_quantity' => isset($row['stock_quantity']) ? (float) $row['stock_quantity'] : 0,
                    ];
                    $syncIdx[] = $i;
                }

                $before = $parent->variants()->pluck('id')->map(fn ($id) => (int) $id)->all();

                try {
                    $variants = $this->variants->sync($business, $parent, $attributeIds, $syncRows, $firstBranch);
                } catch (ValidationException $e) {
                    $byRow = [];
                    $general = null;
                    foreach ($e->errors() as $key => $messages) {
                        if (preg_match('/^variants\.(\d+)\./', $key, $m) && isset($syncIdx[(int) $m[1]])) {
                            $byRow[$syncIdx[(int) $m[1]]] ??= $messages[0];
                        } else {
                            $general ??= $messages[0];
                        }
                    }
                    throw new PosProductImportGroupException($byRow, $general);
                }

                // Opening stock for every other selected branch (same rule as a plain
                // row: each branch receives the full quantity) - new variants only.
                if (count($branchIds) > 1) {
                    $newIds = array_diff($variants->pluck('id')->map(fn ($id) => (int) $id)->all(), $before);
                    foreach ($variants->whereIn('id', $newIds) as $variant) {
                        $layer = ProductStockLayer::query()->where('product_id', $variant->id)->first();
                        if ($layer === null) {
                            continue; // no opening stock on this row
                        }
                        foreach (array_slice($branchIds, 1) as $branchId) {
                            $this->stockLayers->createManualLayer(
                                $business, $variant, (float) $layer->quantity_received, (float) $layer->unit_cost,
                                (float) $variant->unit_price, $variant->wholesale_price !== null ? (float) $variant->wholesale_price : null, $branchId,
                            );
                        }
                    }
                }

                return $imported + count($syncRows);
            });
        } catch (PosProductImportGroupException $e) {
            $restore();
            if ($e->byRow === []) {
                return $failAll($e->getMessage());
            }

            return $this->groupErrors($rows, $groupIdx, $e->byRow, $e->getMessage() ?: null);
        } catch (ValidationException $e) {
            $restore();

            return $failAll(collect($e->errors())->flatten()->first() ?? 'Validation failed.');
        } catch (\Throwable $e) {
            $restore();

            return $failAll($e->getMessage());
        }

        return ['imported' => $imported, 'errors' => []];
    }

    /**
     * Rows with their own message, the rest of the group explained.
     *
     * @param  list<int>  $groupIdx
     * @param  array<int, string>  $byRow
     */
    private function groupErrors(array $rows, array $groupIdx, array $byRow, ?string $general = null): array
    {
        $errors = [];
        foreach ($groupIdx as $i) {
            $message = $byRow[$i]
                ?? $general
                ?? 'Not imported because another row of this product has an error. Fix it and import the product again.';
            $errors[] = $this->error($i, $rows[$i], $message);
        }

        return ['imported' => 0, 'errors' => $errors];
    }

    /**
     * "Color=Red;Size=M" -> [color => [attribute: Color, value: Red], size => [...]]
     *
     * @return array<string, array{attribute: string, value: string}>
     */
    private function parseOptions(string $raw): array
    {
        $out = [];
        foreach (preg_split('/\s*;\s*/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) as $pair) {
            $parts = explode('=', $pair, 2);
            $attr = trim(preg_replace('/\s+/', ' ', $parts[0]) ?? '');
            $value = trim(preg_replace('/\s+/', ' ', $parts[1] ?? '') ?? '');
            if (count($parts) < 2 || $attr === '' || $value === '') {
                throw new \InvalidArgumentException('Write the variant options as Name=Value pairs separated by ";" (for example Color=Red;Size=M).');
            }
            $key = mb_strtolower($attr);
            if (isset($out[$key])) {
                throw new \InvalidArgumentException("The option \"$attr\" is listed twice.");
            }
            $out[$key] = ['attribute' => $attr, 'value' => $value];
        }

        if ($out === []) {
            throw new \InvalidArgumentException('Enter the variant options (for example Color=Red;Size=M).');
        }

        return $out;
    }

    /**
     * For the import preview: the products that already use these SKUs.
     *
     * kind: main (has variants) | variant | product (plain). A main product
     * lists its variants' options (lower-cased attribute => value) so the
     * preview can tell an update of an existing variant from a new one.
     *
     * @param  list<string|null>  $skus
     * @return array<string, array<string, mixed>>
     */
    public function existingSkus(Business $business, array $skus): array
    {
        $wanted = [];
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku !== '') {
                $wanted[mb_strtolower($sku)] = $sku;
            }
        }
        if ($wanted === []) {
            return [];
        }

        $out = [];
        foreach (array_chunk(array_keys($wanted), 500) as $chunk) {
            // Case-insensitive on every database (SQLite compares case-sensitively)
            $products = $business->products()
                ->whereIn(DB::raw('LOWER(sku)'), $chunk)
                ->with(['variants.variantValues.attribute', 'variants.variantValues.value'])
                ->get(['id', 'business_id', 'name', 'sku', 'parent_product_id', 'has_variants', 'stock_quantity']);

            foreach ($products as $product) {
                $key = mb_strtolower((string) $product->sku);
                if (! isset($wanted[$key])) {
                    continue;
                }
                $kind = $product->parent_product_id !== null ? 'variant' : ($product->has_variants ? 'main' : 'product');
                $entry = [
                    'id'        => (int) $product->id,
                    'name'      => $product->name,
                    'sku'       => $product->sku,
                    'kind'      => $kind,
                    'has_stock' => abs((float) $product->stock_quantity) > 0.0005,
                    'variants'  => [],
                ];
                if ($kind === 'main') {
                    foreach ($product->variants as $variant) {
                        $options = [];
                        foreach ($variant->variantValues as $vv) {
                            if ($vv->attribute && $vv->value) {
                                $options[mb_strtolower($vv->attribute->name)] = mb_strtolower($vv->value->name);
                            }
                        }
                        $entry['variants'][] = ['sku' => $variant->sku, 'options' => $options];
                    }
                }
                $out[$key] = $entry;
            }
        }

        return $out;
    }

    /**
     * Optional cost price; blank means none.
     *
     * @param  array<string, mixed>  $row
     */
    private function costOf(array $row): ?float
    {
        $cost = $row['cost_price'] ?? null;

        return $cost === null || $cost === '' ? null : (float) $cost;
    }

    /** @param array<string, mixed> $row */
    private function isVariantRow(array $row): bool
    {
        return filled($row['parent_sku'] ?? null) || filled($row['variant_options'] ?? null);
    }

    /** @param array<string, mixed> $row */
    private function error(int $idx, array $row, string $message): array
    {
        return ['row' => $idx + 1, 'name' => (string) ($row['name'] ?? ''), 'message' => $message];
    }
}

