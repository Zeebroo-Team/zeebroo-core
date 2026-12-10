<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Services\OrderService;

// Order history shown in the desktop order window: placed + every status / payment / tracking change.
beforeEach(function () {
    Schema::create('ecom_orders', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('order_no');
        $t->string('customer_name')->nullable();
        $t->string('status')->default('pending');
        $t->string('payment_method')->default('cod');
        $t->string('payment_status')->default('unpaid');
        $t->string('tracking_no')->nullable();
        $t->text('internal_note')->nullable();
        $t->decimal('total', 12, 2)->default(0);
        $t->timestamp('paid_at')->nullable();
        $t->timestamp('placed_at')->nullable();
        $t->timestamps();
    });
    Schema::create('ecom_order_items', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('order_id');
        $t->string('name');
    });
    Schema::create('ecom_order_events', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('order_id');
        $t->string('type', 20);
        $t->string('from_value', 120)->nullable();
        $t->string('to_value', 120)->nullable();
        $t->unsignedBigInteger('user_id')->nullable();
        $t->string('by_name', 150)->nullable();
        $t->timestamp('created_at')->nullable();
    });
});

function historyOrder(array $attrs = []): Order
{
    return Order::create($attrs + ['business_id' => 1, 'order_no' => 'WEB-000001', 'customer_name' => 'Nimal', 'placed_at' => now()]);
}

it('logs placing the order and each tracked change', function () {
    $order = historyOrder();
    $svc   = app(OrderService::class);

    $order = $svc->update($order, ['status' => 'shipped', 'payment_status' => 'paid', 'tracking_no' => 'TRK9', 'internal_note' => 'fragile']);

    $events = collect($svc->format($order, true)['events']);
    expect($events->pluck('type')->all())->toBe(['placed', 'status', 'payment', 'tracking'])
        ->and($events[0]['by'])->toBe('Nimal')
        ->and($events[1])->toMatchArray(['from' => 'pending', 'to' => 'shipped'])
        ->and($events[2])->toMatchArray(['from' => 'unpaid', 'to' => 'paid'])
        ->and($order->paid_at)->not->toBeNull();
});

it('does not log a save that changes nothing tracked', function () {
    $order = historyOrder();
    app(OrderService::class)->update($order, ['status' => 'pending', 'internal_note' => 'call first']);

    expect($order->events()->count())->toBe(1);
});

it('keeps paid_at on refund and clears it when set back to unpaid', function () {
    $svc   = app(OrderService::class);
    $order = $svc->update(historyOrder(), ['payment_status' => 'paid']);
    $order = $svc->update($order, ['payment_status' => 'refunded']);
    expect($order->paid_at)->not->toBeNull();

    $order = $svc->update($order, ['payment_status' => 'unpaid']);
    expect($order->paid_at)->toBeNull();
});

it('rebuilds placed and paid entries for orders from before the history table', function () {
    $order = historyOrder(['payment_status' => 'paid', 'paid_at' => now()->addMinute()]);
    $order->events()->delete();

    $events = app(OrderService::class)->timeline($order->fresh('events'));
    expect(array_column($events, 'type'))->toBe(['placed', 'payment']);
});
