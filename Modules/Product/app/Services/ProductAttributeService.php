<?php

namespace Modules\Product\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductAttribute;
use Modules\Product\Models\ProductAttributeValue;
use Modules\Product\Models\ProductVariantValue;

/**
 * Variant attribute library of a business: attributes (Color, Size) and their
 * values (Red, Blue / S, M, L). Value codes become part of variant SKUs, so a
 * code that is already used by a variant is locked and the value can't be deleted.
 */
class ProductAttributeService
{
    public const MAX_CODE_LENGTH = 10;

    /**
     * @return Collection<int, ProductAttribute>
     */
    public function list(Business $business): Collection
    {
        return ProductAttribute::query()
            ->where('business_id', $business->id)
            ->with('values')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * @param  array{name: string, code?: ?string, values?: list<array{id?: ?int, name: string, code?: ?string}>}  $data
     */
    public function create(Business $business, array $data): ProductAttribute
    {
        return DB::transaction(function () use ($business, $data) {
            $name = $this->cleanName($data['name'] ?? '', 'name');
            $this->assertAttributeNameFree($business, $name, null);

            $existingCodes = ProductAttribute::query()->where('business_id', $business->id)->pluck('code')->all();
            $code = $this->resolveCode($data['code'] ?? null, $name, $existingCodes, 'code');

            $attribute = ProductAttribute::query()->create([
                'business_id' => $business->id,
                'name'        => $name,
                'code'        => $code,
                'sort_order'  => (int) ProductAttribute::query()->where('business_id', $business->id)->max('sort_order') + 1,
            ]);

            $this->syncValues($business, $attribute, $data['values'] ?? []);

            return $attribute->load('values');
        });
    }

    /**
     * Full update: values listed with an id are updated, values without an id are
     * added, and values left out are deleted (only when no variant uses them).
     *
     * @param  array{name?: string, code?: ?string, values?: list<array{id?: ?int, name: string, code?: ?string}>}  $data
     */
    public function update(Business $business, ProductAttribute $attribute, array $data): ProductAttribute
    {
        return DB::transaction(function () use ($business, $attribute, $data) {
            if (array_key_exists('name', $data)) {
                $name = $this->cleanName($data['name'], 'name');
                $this->assertAttributeNameFree($business, $name, $attribute->id);
                $attribute->name = $name;
            }

            if (array_key_exists('code', $data) && filled($data['code'])) {
                $existingCodes = ProductAttribute::query()
                    ->where('business_id', $business->id)
                    ->whereKeyNot($attribute->id)
                    ->pluck('code')->all();
                $attribute->code = $this->resolveCode($data['code'], $attribute->name, $existingCodes, 'code');
            }

            $attribute->save();

            if (array_key_exists('values', $data)) {
                $this->syncValues($business, $attribute, (array) $data['values']);
            }

            return $attribute->load('values');
        });
    }

    public function delete(ProductAttribute $attribute): void
    {
        if (ProductVariantValue::query()->where('product_attribute_id', $attribute->id)->exists()) {
            throw ValidationException::withMessages([
                'attribute' => 'This attribute is used by product variants and cannot be deleted.',
            ]);
        }

        DB::transaction(function () use ($attribute) {
            ProductAttributeValue::query()->where('product_attribute_id', $attribute->id)->delete();
            $attribute->delete();
        });
    }

    /**
     * Find an attribute by name (case-insensitive) and the given values in it,
     * creating whatever is missing with generated codes (CSV import). Append-only:
     * existing attributes / values / codes are never changed or removed.
     *
     * @param  list<string>  $valueNames
     * @return array{attribute: ProductAttribute, values: array<string, ProductAttributeValue>} values keyed by lower-case name
     */
    public function findOrCreateValues(Business $business, string $attributeName, array $valueNames): array
    {
        return DB::transaction(function () use ($business, $attributeName, $valueNames) {
            $name = $this->cleanName($attributeName, 'attribute');

            $attribute = ProductAttribute::query()
                ->where('business_id', $business->id)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->lockForUpdate()
                ->first();

            if ($attribute === null) {
                $attribute = $this->create($business, ['name' => $name, 'values' => []]);
            }

            $existing = ProductAttributeValue::query()
                ->where('product_attribute_id', $attribute->id)
                ->orderBy('sort_order')
                ->get();

            $byName = [];
            foreach ($existing as $value) {
                $byName[mb_strtolower($value->name)] = $value;
            }
            $codes = $existing->pluck('code')->map(fn ($c) => strtoupper((string) $c))->all();
            $sort = (int) $existing->max('sort_order');

            foreach ($valueNames as $raw) {
                $valueName = $this->cleanName($raw, 'value');
                $key = mb_strtolower($valueName);
                if (isset($byName[$key])) {
                    continue;
                }

                $code = $this->generateCode($valueName, $codes);
                $codes[] = $code;
                $byName[$key] = ProductAttributeValue::query()->create([
                    'business_id'          => $business->id,
                    'product_attribute_id' => $attribute->id,
                    'name'                 => $valueName,
                    'code'                 => $code,
                    'sort_order'           => ++$sort,
                ]);
            }

            return ['attribute' => $attribute->load('values'), 'values' => $byName];
        });
    }

    /**
     * Value ids that are used by at least one variant (their code is locked).
     *
     * @param  list<int>  $valueIds
     * @return array<int, true>
     */
    public function usedValueIds(array $valueIds): array
    {
        if ($valueIds === []) {
            return [];
        }

        return ProductVariantValue::query()
            ->whereIn('product_attribute_value_id', $valueIds)
            ->distinct()
            ->pluck('product_attribute_value_id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])
            ->all();
    }

    /**
     * Number of variant rows using each value.
     *
     * @param  list<int>  $valueIds
     * @return array<int, int>
     */
    public function variantCountsByValue(array $valueIds): array
    {
        if ($valueIds === []) {
            return [];
        }

        return ProductVariantValue::query()
            ->whereIn('product_attribute_value_id', $valueIds)
            ->selectRaw('product_attribute_value_id, COUNT(*) as aggregate')
            ->groupBy('product_attribute_value_id')
            ->pluck('aggregate', 'product_attribute_value_id')
            ->mapWithKeys(fn ($count, $id) => [(int) $id => (int) $count])
            ->all();
    }

    /**
     * Main products whose variants use this attribute, each with the variants and
     * the value every variant has for it (Color: Polo T-Shirt -> Red / M, Blue / M).
     *
     * @return list<array<string, mixed>>
     */
    public function productsUsing(Business $business, ProductAttribute $attribute): array
    {
        $links = ProductVariantValue::query()
            ->where('product_attribute_id', $attribute->id)
            ->get(['product_id', 'product_attribute_value_id']);

        if ($links->isEmpty()) {
            return [];
        }

        $valueByVariant = $links->mapWithKeys(fn ($l) => [(int) $l->product_id => (int) $l->product_attribute_value_id]);

        $variants = Product::query()
            ->where('business_id', $business->id)
            ->whereIn('id', $valueByVariant->keys()->all())
            ->whereNotNull('parent_product_id')
            ->with('imageFile')
            ->orderBy('id')
            ->get();

        $parents = Product::query()
            ->where('business_id', $business->id)
            ->whereIn('id', $variants->pluck('parent_product_id')->unique()->values()->all())
            ->with('imageFile')
            ->orderBy('name')
            ->get();

        $variantsByParent = $variants->groupBy('parent_product_id');

        return $parents->map(function (Product $parent) use ($variantsByParent, $valueByVariant) {
            $rows = $variantsByParent->get($parent->id, collect());

            return [
                'id'            => (int) $parent->id,
                'name'          => $parent->name,
                'sku'           => $parent->sku,
                'is_active'     => (bool) $parent->is_active,
                'image_url'     => $parent->imageUrl(),
                'variant_count' => $rows->count(),
                'variants'      => $rows->map(fn (Product $v) => [
                    'id'             => (int) $v->id,
                    'variant_label'  => $v->variant_label,
                    'sku'            => $v->sku,
                    'unit_price'     => $v->unit_price !== null ? (float) $v->unit_price : null,
                    'stock_quantity' => round((float) $v->stock_quantity, 3),
                    'is_active'      => (bool) $v->is_active,
                    'value_id'       => $valueByVariant->get((int) $v->id),
                ])->values()->all(),
            ];
        })->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function format(ProductAttribute $attribute): array
    {
        $attribute->loadMissing('values');
        $counts = $this->variantCountsByValue($attribute->values->pluck('id')->map(fn ($id) => (int) $id)->all());

        return [
            'id'         => (int) $attribute->id,
            'name'       => $attribute->name,
            'code'       => $attribute->code,
            'sort_order' => (int) $attribute->sort_order,
            'in_use'     => $counts !== [],
            'values'     => $attribute->values->map(fn (ProductAttributeValue $v) => [
                'id'            => (int) $v->id,
                'name'          => $v->name,
                'code'          => $v->code,
                'sort_order'    => (int) $v->sort_order,
                'in_use'        => isset($counts[(int) $v->id]),
                'variant_count' => $counts[(int) $v->id] ?? 0,
            ])->values()->all(),
        ];
    }

    /**
     * Short upper-case code from a name: "Red" -> RED, "Blue" -> BLU,
     * "Extra Large" -> EL, "1 Gang" -> 1G, "M" -> M. A number is appended
     * when the code is already taken (BLU2).
     *
     * @param  list<string>  $taken
     */
    public function generateCode(string $name, array $taken = []): string
    {
        $ascii = strtoupper(Str::ascii($name) ?? '');
        $words = preg_split('/[^A-Z0-9]+/', $ascii, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $compact = implode('', $words);

        if ($compact === '') {
            $base = 'V';
        } elseif (strlen($compact) <= 3) {
            $base = $compact;
        } elseif (count($words) > 1) {
            $base = implode('', array_map(fn ($w) => ctype_digit($w) ? $w : $w[0], $words));
        } else {
            $base = substr($compact, 0, 3);
        }
        $base = substr($base, 0, self::MAX_CODE_LENGTH - 2);

        $takenUpper = array_map('strtoupper', $taken);
        $code = $base;
        for ($n = 2; in_array($code, $takenUpper, true) && $n < 1000; $n++) {
            $code = $base.$n;
        }

        return $code;
    }

    /**
     * @param  list<array{id?: ?int, name: string, code?: ?string}>  $rows
     */
    private function syncValues(Business $business, ProductAttribute $attribute, array $rows): void
    {
        $existing = ProductAttributeValue::query()
            ->where('product_attribute_id', $attribute->id)
            ->get()
            ->keyBy('id');
        $used = $this->usedValueIds($existing->keys()->map(fn ($id) => (int) $id)->all());

        // Validate names first (unique within the attribute, case-insensitive)
        $seenNames = [];
        foreach (array_values($rows) as $i => $row) {
            $name = $this->cleanName($row['name'] ?? '', "values.$i.name");
            $key = mb_strtolower($name);
            if (isset($seenNames[$key])) {
                throw ValidationException::withMessages([
                    "values.$i.name" => "The value \"$name\" is listed twice.",
                ]);
            }
            $seenNames[$key] = true;
        }

        $keepIds = [];
        foreach ($rows as $row) {
            if (! empty($row['id'])) {
                $keepIds[] = (int) $row['id'];
            }
        }

        // Values removed from the list - only allowed when no variant uses them
        foreach ($existing as $id => $value) {
            if (in_array((int) $id, $keepIds, true)) {
                continue;
            }
            if (isset($used[(int) $id])) {
                throw ValidationException::withMessages([
                    'values' => "\"{$value->name}\" is used by product variants and cannot be removed.",
                ]);
            }
            $value->delete();
            $existing->forget($id);
        }

        $codes = $existing->pluck('code')->map(fn ($c) => strtoupper((string) $c))->all();

        foreach (array_values($rows) as $i => $row) {
            $name = $this->cleanName($row['name'], "values.$i.name");
            $id = ! empty($row['id']) ? (int) $row['id'] : null;

            if ($id !== null) {
                $value = $existing->get($id);
                if ($value === null) {
                    throw ValidationException::withMessages([
                        "values.$i.id" => 'This value does not belong to the attribute.',
                    ]);
                }

                $wantedCode = filled($row['code'] ?? null) ? strtoupper(trim((string) $row['code'])) : $value->code;
                if ($wantedCode !== $value->code) {
                    if (isset($used[$id])) {
                        // Printed barcodes use this code - never change it once used
                        throw ValidationException::withMessages([
                            "values.$i.code" => "The code of \"{$value->name}\" is used in variant SKUs and cannot be changed.",
                        ]);
                    }
                    $others = array_values(array_diff($codes, [strtoupper((string) $value->code)]));
                    $wantedCode = $this->resolveCode($wantedCode, $name, $others, "values.$i.code");
                    $codes = array_values(array_diff($codes, [strtoupper((string) $value->code)]));
                    $codes[] = $wantedCode;
                }

                $value->fill(['name' => $name, 'code' => $wantedCode, 'sort_order' => $i])->save();
                continue;
            }

            $code = $this->resolveCode($row['code'] ?? null, $name, $codes, "values.$i.code");
            $codes[] = $code;

            ProductAttributeValue::query()->create([
                'business_id'          => $business->id,
                'product_attribute_id' => $attribute->id,
                'name'                 => $name,
                'code'                 => $code,
                'sort_order'           => $i,
            ]);
        }
    }

    /**
     * A typed code is checked (letters, numbers and "-" only, unique); an empty
     * code is generated from the name.
     *
     * @param  list<string>  $taken
     */
    private function resolveCode(?string $code, string $name, array $taken, string $field): string
    {
        $code = strtoupper(trim((string) $code));

        if ($code === '') {
            return $this->generateCode($name, $taken);
        }

        if (strlen($code) > self::MAX_CODE_LENGTH || ! preg_match('/^[A-Z0-9][A-Z0-9-]*$/', $code)) {
            throw ValidationException::withMessages([
                $field => 'Codes can use letters, numbers and "-" only (max '.self::MAX_CODE_LENGTH.' characters).',
            ]);
        }

        if (in_array($code, array_map('strtoupper', $taken), true)) {
            throw ValidationException::withMessages([
                $field => "The code \"$code\" is already used.",
            ]);
        }

        return $code;
    }

    private function cleanName(mixed $name, string $field): string
    {
        $name = trim(preg_replace('/\s+/', ' ', (string) $name) ?? '');
        if ($name === '') {
            throw ValidationException::withMessages([$field => 'A name is required.']);
        }
        if (mb_strlen($name) > 80) {
            throw ValidationException::withMessages([$field => 'The name may not be longer than 80 characters.']);
        }

        return $name;
    }

    private function assertAttributeNameFree(Business $business, string $name, ?int $exceptId): void
    {
        $exists = ProductAttribute::query()
            ->where('business_id', $business->id)
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'name' => "An attribute named \"$name\" already exists.",
            ]);
        }
    }
}
