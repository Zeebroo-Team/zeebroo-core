<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Pos\Models\CustomForm;
use Modules\Product\Services\ProductInstallmentService;

function installmentFill(array $input): array
{
    return app(ProductInstallmentService::class)->fromRequest(Request::create('/', 'POST', $input));
}

test('requests without is_installment leave the product alone', function () {
    expect(installmentFill(['name' => 'Phone']))->toBe([]);
});

test('turning installment off clears the settings', function () {
    expect(installmentFill(['is_installment' => false, 'installment_settings' => ['plans' => [['installments' => 6]]]]))
        ->toBe(['is_installment' => false, 'installment_settings' => null]);
});

test('settings are normalized: plans sorted and deduped, interest kept', function () {
    $fill = installmentFill([
        'is_installment'       => true,
        'installment_settings' => [
            'interest_enabled' => true,
            'interest_type'    => 'percentage',
            'interest_value'   => '12',
            'interest_basis'   => 'plan',
            'frequency'        => 'monthly',
            'plans'            => [['installments' => 12], ['installments' => 6], ['installments' => 12]],
        ],
    ]);

    expect($fill['is_installment'])->toBeTrue()
        ->and($fill['installment_settings'])->toBe([
            'down_payment_enabled' => false,
            'down_payment_type'    => 'percentage',
            'down_payment_value'   => 0.0,
            'interest_enabled' => true,
            'interest_type'    => 'percentage',
            'interest_value'   => 12.0,
            'interest_basis'   => 'plan',
            'frequency'        => 'monthly',
            'plans'            => [['installments' => 6], ['installments' => 12]],
            'customer_details' => ['enabled' => false, 'source' => 'form', 'form_id' => null, 'fields' => []],
        ]);
});

test('customer details as own fields keep keys and dropdown choices', function () {
    $fill = installmentFill([
        'is_installment'       => true,
        'installment_settings' => [
            'plans'            => [['installments' => 6]],
            'customer_details' => [
                'enabled' => true,
                'source'  => 'fields',
                'fields'  => [
                    ['type' => 'text', 'label' => 'Full name', 'required' => true],
                    ['type' => 'text', 'label' => 'Full name'],
                    ['type' => 'select', 'label' => 'Income', 'options' => ['Below 50k', ' ', 'Above 50k']],
                    ['type' => 'file', 'label' => 'NIC copy', 'key' => 'nic_copy'],
                    ['type' => 'text', 'label' => '  '],
                ],
            ],
        ],
    ]);

    $d = $fill['installment_settings']['customer_details'];
    expect($d['enabled'])->toBeTrue()
        ->and($d['source'])->toBe('fields')
        ->and(array_column($d['fields'], 'key'))->toBe(['full_name', 'full_name_2', 'income', 'nic_copy'])
        ->and($d['fields'][0]['required'])->toBeTrue()
        ->and($d['fields'][2]['options'])->toBe(['Below 50k', 'Above 50k']);
});

test('customer details need a form, or at least one field, and dropdowns need choices', function (array $details) {
    installmentFill(['is_installment' => true, 'installment_settings' => ['plans' => [['installments' => 6]], 'customer_details' => $details]]);
})->with([
    'no form'        => [['enabled' => true, 'source' => 'form']],
    'no fields'      => [['enabled' => true, 'source' => 'fields', 'fields' => []]],
    'empty dropdown' => [['enabled' => true, 'source' => 'fields', 'fields' => [['type' => 'select', 'label' => 'Income', 'options' => []]]]],
])->throws(ValidationException::class);

test('interest off stores a zero interest value', function () {
    $fill = installmentFill([
        'is_installment'       => true,
        'installment_settings' => ['interest_enabled' => false, 'interest_value' => 50, 'plans' => [['installments' => 3]]],
    ]);

    expect($fill['installment_settings']['interest_enabled'])->toBeFalse()
        ->and($fill['installment_settings']['interest_value'])->toBe(0.0)
        ->and($fill['installment_settings']['frequency'])->toBe('monthly');
});

test('at least one plan is required', function () {
    installmentFill(['is_installment' => true, 'installment_settings' => ['plans' => []]]);
})->throws(ValidationException::class);

test('interest on needs a value above zero', function () {
    installmentFill(['is_installment' => true, 'installment_settings' => ['interest_enabled' => true, 'interest_value' => 0, 'plans' => [['installments' => 6]]]]);
})->throws(ValidationException::class);

test('percentage interest cannot pass 100', function () {
    installmentFill(['is_installment' => true, 'installment_settings' => ['interest_enabled' => true, 'interest_value' => 150, 'plans' => [['installments' => 6]]]]);
})->throws(ValidationException::class);

test('schedule splits price and plan interest, last row takes the rounding', function () {
    $s = app(ProductInstallmentService::class)->schedule(10000, [
        'interest_enabled' => true, 'interest_type' => 'percentage', 'interest_value' => 10,
        'interest_basis' => 'plan', 'frequency' => 'monthly',
    ], 6);

    expect($s['total_interest'])->toBe(1000.0)
        ->and($s['total_payable'])->toBe(11000.0)
        ->and($s['rows'])->toHaveCount(6)
        ->and($s['rows'][0])->toBe(['no' => 1, 'principal' => 1666.66, 'interest' => 166.66, 'amount' => 1833.32, 'balance' => 9166.68])
        ->and($s['rows'][5]['principal'])->toBe(1666.7)
        ->and($s['rows'][5]['interest'])->toBe(166.7)
        ->and($s['rows'][5]['balance'])->toBe(0.0)
        ->and(round(array_sum(array_column($s['rows'], 'amount')), 2))->toBe(11000.0);
});

test('flat interest on every installment is multiplied by the count', function () {
    $s = app(ProductInstallmentService::class)->schedule(1200, [
        'interest_enabled' => true, 'interest_type' => 'flat', 'interest_value' => 50,
        'interest_basis' => 'installment',
    ], 12);

    expect($s['total_interest'])->toBe(600.0)
        ->and($s['per_installment'])->toBe(150.0)
        ->and($s['total_payable'])->toBe(1800.0);
});

test('down payment is paid first and interest is on the rest', function () {
    $s = app(ProductInstallmentService::class)->schedule(100000, [
        'down_payment_enabled' => true, 'down_payment_type' => 'flat', 'down_payment_value' => 20000,
        'interest_enabled' => true, 'interest_type' => 'percentage', 'interest_value' => 10, 'interest_basis' => 'plan',
    ], 4);

    expect($s['down_payment'])->toBe(20000.0)
        ->and($s['financed'])->toBe(80000.0)
        ->and($s['total_interest'])->toBe(8000.0)
        ->and($s['total_payable'])->toBe(108000.0)
        ->and($s['per_installment'])->toBe(22000.0)
        ->and($s['rows'][0]['balance'])->toBe(66000.0)
        ->and($s['rows'][3]['balance'])->toBe(0.0);
});

test('percentage down payment is a share of the price', function () {
    $s = app(ProductInstallmentService::class)->schedule(50000, [
        'down_payment_enabled' => true, 'down_payment_type' => 'percentage', 'down_payment_value' => 25,
    ], 5);

    expect($s['down_payment'])->toBe(12500.0)
        ->and(array_column($s['rows'], 'amount'))->toBe([7500.0, 7500.0, 7500.0, 7500.0, 7500.0]);
});

test('down payment on needs a value, and a flat one must be below the price', function (array $input) {
    installmentFill($input);
})->with([
    'no value'      => [['is_installment' => true, 'installment_settings' => ['down_payment_enabled' => true, 'plans' => [['installments' => 6]]]]],
    '100 percent'   => [['is_installment' => true, 'installment_settings' => ['down_payment_enabled' => true, 'down_payment_value' => 100, 'plans' => [['installments' => 6]]]]],
    'above price'   => [['is_installment' => true, 'unit_price' => 1000, 'installment_settings' => ['down_payment_enabled' => true, 'down_payment_type' => 'flat', 'down_payment_value' => 1000, 'plans' => [['installments' => 6]]]]],
])->throws(ValidationException::class);

test('customer details can use a saved form of the same business only', function () {
    foreach ([
        'database/migrations/0001_01_01_000000_create_users_table.php',
        'Modules/Business/database/migrations/2026_04_30_103500_create_businesses_table.php',
        'Modules/Pos/database/migrations/2026_12_08_120000_create_pos_custom_forms_table.php',
    ] as $file) {
        (require base_path($file))->up();
    }
    $business = function () {
        $userId = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'o'.uniqid().'@example.test', 'password' => 'x']);

        return DB::table('businesses')->insertGetId(['user_id' => $userId, 'name' => 'Shop', 'category' => 'retail']);
    };
    $mine = $business();
    $other = $business();
    $formId = CustomForm::create(['business_id' => $mine, 'name' => 'Installment application', 'purpose' => 'installment', 'sections' => []])->id;

    $service = app(ProductInstallmentService::class);
    $details = ['enabled' => true, 'source' => 'form', 'form_id' => $formId, 'fields' => [['type' => 'text', 'label' => 'Ignored']]];

    expect($service->normalizeDetails($details, $mine))
        ->toBe(['enabled' => true, 'source' => 'form', 'form_id' => $formId, 'fields' => []]);
    expect(fn () => $service->normalizeDetails($details, $other))->toThrow(ValidationException::class);
});

test('no interest when it is turned off', function () {
    $s = app(ProductInstallmentService::class)->schedule(900, ['interest_enabled' => false, 'interest_value' => 10], 3);

    expect($s['total_interest'])->toBe(0.0)
        ->and(array_column($s['rows'], 'amount'))->toBe([300.0, 300.0, 300.0]);
});
