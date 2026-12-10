<?php

use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Models\Store;
use Modules\Ecommerce\Services\OrderService;

// Extra checkout fields: the store owner adds questions, the customer answers them at checkout.
function fieldsStore(array $fields): Store
{
    return new Store(['checkout_fields' => $fields]);
}

function answerErrors(Store $store, array $given): array
{
    try {
        app(OrderService::class)->checkoutAnswers($store, $given);
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

it('cleans the field list: known types, labels required, dropdowns need options', function () {
    $out = Store::normalizeCheckoutFields([
        ['label' => 'Gift message', 'type' => 'textarea'],
        ['label' => '', 'type' => 'text'],
        ['label' => 'Bad', 'type' => 'colour'],
        ['label' => 'Time slot', 'type' => 'select', 'options' => [' Morning ', 'Evening', 'Morning', '']],
        ['label' => 'Empty dropdown', 'type' => 'select', 'options' => []],
        ['label' => 'Gift wrap', 'type' => 'checkbox', 'placeholder' => 'ignored', 'required' => '1'],
    ]);

    expect(array_column($out, 'label'))->toBe(['Gift message', 'Time slot', 'Gift wrap'])
        ->and($out[0]['key'])->toBe('gift_message')
        ->and($out[1]['options'])->toBe(['Morning', 'Evening'])
        ->and($out[2]['required'])->toBeTrue()
        ->and($out[2]['placeholder'])->toBeNull();
});

it('keeps a field key after a rename and makes duplicate keys unique', function () {
    $out = Store::normalizeCheckoutFields([
        ['key' => 'nic', 'label' => 'NIC number (new label)', 'type' => 'text'],
        ['label' => 'Note', 'type' => 'text'],
        ['label' => 'Note', 'type' => 'text'],
    ]);

    expect(array_column($out, 'key'))->toBe(['nic', 'note', 'note_2']);
});

it('caps the number of fields', function () {
    $many = array_map(fn ($i) => ['label' => "Q{$i}", 'type' => 'text'], range(1, 15));

    expect(Store::normalizeCheckoutFields($many))->toHaveCount(Store::MAX_CHECKOUT_FIELDS);
});

it('returns answers with their labels and skips blank optional ones', function () {
    $store = fieldsStore([
        ['key' => 'nic', 'label' => 'NIC number', 'type' => 'text', 'required' => true],
        ['key' => 'gift', 'label' => 'Gift message', 'type' => 'textarea'],
        ['key' => 'wrap', 'label' => 'Gift wrap', 'type' => 'checkbox'],
        ['key' => 'slot', 'label' => 'Time slot', 'type' => 'select', 'options' => ['Morning', 'Evening']],
    ]);

    $out = app(OrderService::class)->checkoutAnswers($store, ['nic' => ' 991234567V ', 'gift' => '', 'slot' => 'Evening', 'hacker' => 'x']);

    expect($out)->toBe([
        ['key' => 'nic', 'label' => 'NIC number', 'value' => '991234567V'],
        ['key' => 'wrap', 'label' => 'Gift wrap', 'value' => 'No'],
        ['key' => 'slot', 'label' => 'Time slot', 'value' => 'Evening'],
    ]);
});

it('rejects missing, wrongly typed and unknown answers', function () {
    $store = fieldsStore([
        ['key' => 'nic', 'label' => 'NIC number', 'type' => 'text', 'required' => true],
        ['key' => 'qty', 'label' => 'Pieces', 'type' => 'number'],
        ['key' => 'day', 'label' => 'Delivery date', 'type' => 'date'],
        ['key' => 'slot', 'label' => 'Time slot', 'type' => 'select', 'options' => ['Morning'], 'required' => true],
        ['key' => 'terms', 'label' => 'I agree', 'type' => 'checkbox', 'required' => true],
    ]);

    $errors = answerErrors($store, ['qty' => 'ten', 'day' => '2026-02-30', 'slot' => 'Midnight']);

    expect(array_keys($errors))->toBe(['custom.nic', 'custom.qty', 'custom.day', 'custom.slot', 'custom.terms'])
        ->and(answerErrors($store, ['nic' => 'x', 'qty' => '3', 'day' => '2026-12-24', 'slot' => 'Morning', 'terms' => '1']))->toBe([]);
});

it('asks nothing extra when the store has no fields', function () {
    expect(app(OrderService::class)->checkoutAnswers(new Store(), ['anything' => 'x']))->toBe([]);
});
