<?php

namespace Modules\Ecommerce\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Models\Store;
use Modules\Ecommerce\Services\OrderService;
use Modules\Ecommerce\Services\PaymentGatewayService;
use Modules\Ecommerce\Services\StorefrontService;

/** Public, unauthenticated storefront: /shop/{slug}. */
class StorefrontController extends Controller
{
    public function __construct(
        private readonly OrderService          $orders,
        private readonly PaymentGatewayService $gateways,
        private readonly StorefrontService     $storefront,
    ) {}

    public function show(string $slug): View
    {
        $store = Store::where('slug', $slug)->with('business')->firstOrFail();

        return view('ecommerce::storefront', $this->storefront->pageData($store));
    }

    /**
     * Order tracking for customers: order number + the phone number used at checkout.
     * Returns status and contents only (never the private order link).
     */
    public function track(Request $request, string $slug): JsonResponse
    {
        $store     = Store::where('slug', $slug)->where('is_published', true)->firstOrFail();
        $validated = $request->validate([
            'order_no' => 'required|string|max:40',
            'phone'    => 'required|string|max:40',
        ]);

        $order  = Order::where('business_id', $store->business_id)
            ->where('order_no', trim($validated['order_no']))
            ->with('items')
            ->first();
        $digits = fn ($v) => substr(preg_replace('/\D+/', '', (string) $v), -9);
        $given  = $digits($validated['phone']);

        if (! $order || strlen($given) < 7 || $digits($order->customer_phone) !== $given) {
            return response()->json(['message' => 'We could not find an order with that number and phone. Please check both and try again.'], 404);
        }

        return response()->json(['data' => [
            'order_no'       => $order->order_no,
            'status'         => $order->status,
            'payment_status' => $order->payment_status,
            'payment_method' => $this->storefront->methodLabel($order->payment_method),
            'tracking_no'    => $order->tracking_no,
            'placed_at'      => $order->placed_at?->toIso8601String(),
            'total'          => (float) $order->total,
            'items'          => $order->items->map(fn ($i) => ['name' => $i->name, 'quantity' => (float) $i->quantity, 'line_total' => (float) $i->line_total])->values(),
        ]]);
    }

    public function checkout(Request $request, string $slug): JsonResponse
    {
        $store = Store::where('slug', $slug)->where('is_published', true)->with('business')->firstOrFail();

        $validated = $request->validate([
            'name'                 => 'required|string|max:150',
            'email'                => 'nullable|email|max:150',
            'phone'                => 'required|string|max:40',
            'address'              => 'required|string|max:500',
            'city'                 => 'nullable|string|max:120',
            'notes'                => 'nullable|string|max:1000',
            'payment_method'       => 'required|string|in:' . implode(',', Order::PAYMENT_METHODS),
            'items'                => 'required|array|min:1|max:100',
            'items.*.listing_id'   => 'required|integer',
            'items.*.quantity'     => 'required|numeric|min:1|max:999',
        ]);

        // Order + gateway session are created together: if the gateway call fails the order is rolled back.
        [$order, $payment] = DB::transaction(function () use ($store, $validated) {
            $order   = $this->orders->place($store, $validated, $validated['items'], $validated['payment_method']);
            $payment = in_array($order->payment_method, Order::ONLINE_METHODS, true)
                ? $this->gateways->start($store, $order)
                : null;

            return [$order, $payment];
        });

        return response()->json(['data' => [
            'order_no'       => $order->order_no,
            'total'          => (float) $order->total,
            'payment_method' => $order->payment_method,
            'order_url'      => route('ecommerce.storefront.order', ['slug' => $store->slug, 'token' => $order->access_token]),
            'payment'        => $payment,
        ]], 201);
    }

    /** Confirmation page — also the return URL for Stripe & PayHere. */
    public function order(Request $request, string $slug, string $token): View
    {
        $store = Store::where('slug', $slug)->with('business')->firstOrFail();
        $order = Order::where('business_id', $store->business_id)->where('access_token', $token)->with('items')->firstOrFail();

        if ($order->payment_method === 'stripe' && $request->filled('session_id')) {
            $this->gateways->confirmStripe($store, $order, (string) $request->query('session_id'));
            $order->refresh();
        }

        return view('ecommerce::order', [
            'store'     => $store,
            'template'  => $store->templateKey(),
            'layout'    => $store->resolvedLayout(),
            'order'     => $order,
            'cancelled' => $request->boolean('cancelled'),
            'methodLabel' => $this->storefront->methodLabel($order->payment_method),
        ]);
    }

    public function payhereNotify(Request $request, string $slug): Response
    {
        $store = Store::where('slug', $slug)->with('business')->firstOrFail();
        $ok    = $this->gateways->handlePayhereNotify($store, $request->all());

        return response($ok ? 'OK' : 'INVALID', $ok ? 200 : 400);
    }
}
