<?php

namespace Modules\Product\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Pos\Models\CustomForm;
use Modules\Product\Models\Product;

/**
 * "Pay as Installment" products.
 *
 * products.installment_settings (JSON, null when not an installment product):
 *   down_payment_enabled: bool   paid first, at the sale (e.g. an AC shop takes some cash upfront)
 *   down_payment_type:    'percentage' | 'flat'   (percent of the price, or an amount)
 *   down_payment_value:   float
 *   interest_enabled: bool        interest is worked out on the price minus the down payment
 *   interest_type:    'percentage' | 'flat'
 *   interest_value:   float   (percent, or an amount)
 *   interest_basis:   'plan' (once for the whole plan, split over the installments)
 *                   | 'installment' (charged on every installment)
 *   frequency:        'daily' | 'weekly' | 'monthly' | 'yearly'
 *   plans:            [{installments: int}, ...]  e.g. 6 and 12 months, both sellable
 *   customer_details: details asked from the customer when the plan is sold
 *     enabled: bool
 *     source:  'form' (a Custom Form Manager form, pos_custom_forms.id in form_id)
 *            | 'fields' (fields set on this product only)
 *     form_id: int|null
 *     fields:  [{key, type, label, required, options: string[]}, ...]
 *
 * schedule() is the server copy of the desktop preview (electron_app
 * installments.js, buildSchedule) so a sale can rebuild the same table.
 */
class ProductInstallmentService
{
    public const FREQUENCIES = ['daily', 'weekly', 'monthly', 'yearly'];

    public const INTEREST_TYPES = ['percentage', 'flat'];

    public const INTEREST_BASES = ['plan', 'installment'];

    public const MAX_PLANS = 12;

    public const MAX_INSTALLMENTS = 600;

    public const DETAIL_SOURCES = ['form', 'fields'];

    /** Field types a product can ask for itself (same names as the Custom Form Manager). */
    public const DETAIL_FIELD_TYPES = ['text', 'textarea', 'select', 'radio', 'number', 'amount', 'date', 'yesno', 'phone', 'email', 'nic', 'file'];

    public const MAX_DETAIL_FIELDS = 30;

    /** @return array<string, string> */
    public function rules(): array
    {
        return [
            'is_installment'                             => 'boolean',
            'installment_settings'                       => 'nullable|array',
            'installment_settings.down_payment_enabled'  => 'nullable|boolean',
            'installment_settings.down_payment_type'     => 'nullable|string|in:' . implode(',', self::INTEREST_TYPES),
            'installment_settings.down_payment_value'    => 'nullable|numeric|min:0',
            'installment_settings.interest_enabled'      => 'nullable|boolean',
            'installment_settings.interest_type'         => 'nullable|string|in:' . implode(',', self::INTEREST_TYPES),
            'installment_settings.interest_value'        => 'nullable|numeric|min:0',
            'installment_settings.interest_basis'        => 'nullable|string|in:' . implode(',', self::INTEREST_BASES),
            'installment_settings.frequency'             => 'nullable|string|in:' . implode(',', self::FREQUENCIES),
            'installment_settings.plans'                 => 'nullable|array|max:' . self::MAX_PLANS,
            'installment_settings.plans.*.installments'  => 'required|integer|min:1|max:' . self::MAX_INSTALLMENTS,
            'installment_settings.customer_details'                    => 'nullable|array',
            'installment_settings.customer_details.enabled'            => 'nullable|boolean',
            'installment_settings.customer_details.source'             => 'nullable|string|in:' . implode(',', self::DETAIL_SOURCES),
            'installment_settings.customer_details.form_id'            => 'nullable|integer',
            'installment_settings.customer_details.fields'             => 'nullable|array|max:' . self::MAX_DETAIL_FIELDS,
            'installment_settings.customer_details.fields.*.type'      => 'required|string|in:' . implode(',', self::DETAIL_FIELD_TYPES),
            'installment_settings.customer_details.fields.*.label'     => 'nullable|string|max:120',
            'installment_settings.customer_details.fields.*.key'       => 'nullable|string|max:60',
            'installment_settings.customer_details.fields.*.required'  => 'nullable|boolean',
            'installment_settings.customer_details.fields.*.options'   => 'nullable|array|max:50',
            'installment_settings.customer_details.fields.*.options.*' => 'nullable|string|max:120',
        ];
    }

    /**
     * Validated, normalized installment columns from the request. Returns
     * nothing when the request does not touch them, so older clients that
     * never send is_installment leave the product alone. Turning it off
     * clears the settings.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function fromRequest(Request $request, ?int $businessId = null): array
    {
        if (! $request->has('is_installment')) {
            return [];
        }

        $request->validate($this->rules());

        if (! $request->boolean('is_installment')) {
            return ['is_installment' => false, 'installment_settings' => null];
        }

        $settings = $this->normalize((array) $request->input('installment_settings', []), $businessId);

        // A flat down payment must leave something to pay in installments.
        if ($settings['down_payment_enabled'] && $settings['down_payment_type'] === 'flat'
            && $request->filled('unit_price') && $settings['down_payment_value'] >= (float) $request->input('unit_price')) {
            throw ValidationException::withMessages([
                'installment_settings.down_payment_value' => ['The down payment must be less than the selling price.'],
            ]);
        }

        return [
            'is_installment'       => true,
            'installment_settings' => $settings,
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function normalize(array $raw, ?int $businessId = null): array
    {
        $counts = collect((array) ($raw['plans'] ?? []))
            ->map(fn ($p) => (int) (is_array($p) ? ($p['installments'] ?? 0) : $p))
            ->filter(fn ($n) => $n >= 1 && $n <= self::MAX_INSTALLMENTS)
            ->unique()->sort()->values();

        if ($counts->isEmpty()) {
            throw ValidationException::withMessages([
                'installment_settings.plans' => ['Add at least one installment plan, for example 6 or 12.'],
            ]);
        }

        $interestOn = filter_var($raw['interest_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $type = in_array($raw['interest_type'] ?? null, self::INTEREST_TYPES, true) ? $raw['interest_type'] : 'percentage';
        $basis = in_array($raw['interest_basis'] ?? null, self::INTEREST_BASES, true) ? $raw['interest_basis'] : 'plan';
        $value = round((float) ($raw['interest_value'] ?? 0), 4);

        if ($interestOn) {
            if ($value <= 0) {
                throw ValidationException::withMessages([
                    'installment_settings.interest_value' => [$type === 'flat'
                        ? 'Enter the interest amount, or turn interest off.'
                        : 'Enter the interest percentage, or turn interest off.'],
                ]);
            }
            if ($type === 'percentage' && $value > 100) {
                throw ValidationException::withMessages([
                    'installment_settings.interest_value' => ['The interest percentage cannot be more than 100.'],
                ]);
            }
        }

        $frequency = in_array($raw['frequency'] ?? null, self::FREQUENCIES, true) ? $raw['frequency'] : 'monthly';

        $downOn = filter_var($raw['down_payment_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $downType = in_array($raw['down_payment_type'] ?? null, self::INTEREST_TYPES, true) ? $raw['down_payment_type'] : 'percentage';
        $downValue = round((float) ($raw['down_payment_value'] ?? 0), 4);

        if ($downOn) {
            if ($downValue <= 0) {
                throw ValidationException::withMessages([
                    'installment_settings.down_payment_value' => [$downType === 'flat'
                        ? 'Enter the down payment amount, or turn the down payment off.'
                        : 'Enter the down payment percentage, or turn the down payment off.'],
                ]);
            }
            if ($downType === 'percentage' && $downValue >= 100) {
                throw ValidationException::withMessages([
                    'installment_settings.down_payment_value' => ['The down payment percentage must be less than 100.'],
                ]);
            }
        }

        return [
            'down_payment_enabled' => $downOn,
            'down_payment_type'    => $downType,
            'down_payment_value'   => $downOn ? $downValue : 0.0,
            'interest_enabled' => $interestOn,
            'interest_type'    => $type,
            'interest_value'   => $interestOn ? $value : 0.0,
            'interest_basis'   => $basis,
            'frequency'        => $frequency,
            'plans'            => $counts->map(fn ($n) => ['installments' => $n])->all(),
            'customer_details' => $this->normalizeDetails((array) ($raw['customer_details'] ?? []), $businessId),
        ];
    }

    /**
     * Customer details asked at the sale: a saved Custom Form Manager form, or
     * fields set on the product. Off keeps nothing, so a later switch back on starts clean.
     *
     * @param  array<string, mixed>  $raw
     * @return array{enabled: bool, source: string, form_id: int|null, fields: list<array<string, mixed>>}
     *
     * @throws ValidationException
     */
    public function normalizeDetails(array $raw, ?int $businessId = null): array
    {
        $off = ['enabled' => false, 'source' => 'form', 'form_id' => null, 'fields' => []];
        if (! filter_var($raw['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return $off;
        }

        $source = in_array($raw['source'] ?? null, self::DETAIL_SOURCES, true) ? $raw['source'] : 'form';

        if ($source === 'form') {
            $formId = (int) ($raw['form_id'] ?? 0);
            $exists = $formId > 0 && CustomForm::query()
                ->whereKey($formId)
                ->when($businessId !== null, fn ($q) => $q->where('business_id', $businessId))
                ->exists();
            if (! $exists) {
                throw ValidationException::withMessages([
                    'installment_settings.customer_details.form_id' => ['Pick a saved form for the customer details, or turn customer details off.'],
                ]);
            }

            return ['enabled' => true, 'source' => 'form', 'form_id' => $formId, 'fields' => []];
        }

        $fields = [];
        $keys = [];
        foreach ((array) ($raw['fields'] ?? []) as $f) {
            if (! is_array($f)) {
                continue;
            }
            $label = trim((string) ($f['label'] ?? ''));
            $type = in_array($f['type'] ?? null, self::DETAIL_FIELD_TYPES, true) ? $f['type'] : 'text';
            if ($label === '') {
                continue;
            }

            // The key stays the same when the label is renamed, so answers stay linked.
            $key = Str::slug((string) ($f['key'] ?? ''), '_') ?: Str::slug($label, '_') ?: 'field';
            $base = $key;
            for ($i = 2; in_array($key, $keys, true); $i++) {
                $key = $base . '_' . $i;
            }
            $keys[] = $key;

            $options = [];
            if (in_array($type, ['select', 'radio'], true)) {
                $options = collect((array) ($f['options'] ?? []))
                    ->map(fn ($o) => trim((string) $o))->filter()->unique()->values()->all();
                if (! $options) {
                    throw ValidationException::withMessages([
                        'installment_settings.customer_details.fields' => ["Add the choices for \"{$label}\"."],
                    ]);
                }
            }

            $fields[] = [
                'key'      => $key,
                'type'     => $type,
                'label'    => $label,
                'required' => filter_var($f['required'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'options'  => $options,
            ];
        }

        if (! $fields) {
            throw ValidationException::withMessages([
                'installment_settings.customer_details.fields' => ['Add at least one customer detail, or turn customer details off.'],
            ]);
        }

        return ['enabled' => true, 'source' => 'fields', 'form_id' => null, 'fields' => $fields];
    }

    /**
     * Installment fields in the shape the desktop client reads.
     *
     * @return array<string, mixed>
     */
    public function toArray(Product $product): array
    {
        return [
            'is_installment'       => (bool) $product->is_installment,
            'installment_settings' => $product->is_installment ? $product->installment_settings : null,
        ];
    }

    /**
     * Amount paid upfront at the sale, never more than the price.
     *
     * @param  array<string, mixed>  $settings
     */
    public function downPayment(float $price, array $settings): float
    {
        if (empty($settings['down_payment_enabled'])) {
            return 0.0;
        }

        $value = (float) ($settings['down_payment_value'] ?? 0);
        $amount = ($settings['down_payment_type'] ?? 'percentage') === 'flat' ? $value : $price * $value / 100;

        return round(min(max(0.0, $amount), $price), 2);
    }

    /**
     * Total interest a plan adds on top of the price.
     *
     * @param  float  $financed  The part paid in installments (price minus down payment).
     * @param  array<string, mixed>  $settings
     */
    public function totalInterest(float $financed, array $settings, int $installments): float
    {
        if (empty($settings['interest_enabled']) || $installments < 1) {
            return 0.0;
        }

        $value = (float) ($settings['interest_value'] ?? 0);
        $once = ($settings['interest_type'] ?? 'percentage') === 'flat' ? $value : $financed * $value / 100;

        return round(($settings['interest_basis'] ?? 'plan') === 'installment' ? $once * $installments : $once, 2);
    }

    /**
     * Payment table for one plan. The down payment is paid first, the rest
     * of the price (plus interest) is split into the installments. Amounts
     * are rounded to cents and the last row takes the rounding difference,
     * so the rows add up exactly.
     *
     * @param  array<string, mixed>  $settings
     * @return array{installments: int, frequency: string, price: float, down_payment: float, financed: float, total_interest: float, total_payable: float, per_installment: float, rows: list<array{no: int, principal: float, interest: float, amount: float, balance: float}>}
     */
    public function schedule(float $price, array $settings, int $installments): array
    {
        $installments = max(1, $installments);
        $price = round(max(0.0, $price), 2);
        $down = $this->downPayment($price, $settings);
        $financed = round($price - $down, 2);
        $interest = $this->totalInterest($financed, $settings, $installments);
        $total = round($price + $interest, 2);

        // The epsilon keeps float noise (0.29 * 100 = 28.999...) from losing a cent.
        $basePrincipal = floor($financed / $installments * 100 + 1e-6) / 100;
        $baseInterest = floor($interest / $installments * 100 + 1e-6) / 100;

        $rows = [];
        $paid = $down;
        for ($i = 1; $i <= $installments; $i++) {
            $last = $i === $installments;
            $principal = $last ? round($financed - $basePrincipal * ($installments - 1), 2) : $basePrincipal;
            $int = $last ? round($interest - $baseInterest * ($installments - 1), 2) : $baseInterest;
            $amount = round($principal + $int, 2);
            $paid = round($paid + $amount, 2);
            $rows[] = [
                'no'        => $i,
                'principal' => $principal,
                'interest'  => $int,
                'amount'    => $amount,
                'balance'   => round(max(0.0, $total - $paid), 2),
            ];
        }

        return [
            'installments'    => $installments,
            'frequency'       => (string) ($settings['frequency'] ?? 'monthly'),
            'price'           => $price,
            'down_payment'    => $down,
            'financed'        => $financed,
            'total_interest'  => $interest,
            'total_payable'   => $total,
            'per_installment' => $rows[0]['amount'],
            'rows'            => $rows,
        ];
    }
}
