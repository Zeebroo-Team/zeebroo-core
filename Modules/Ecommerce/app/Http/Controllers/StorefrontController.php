<?php

namespace Modules\Ecommerce\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Models\Store;
use Modules\Ecommerce\Services\ContactMessageService;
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

    /**
     * Contact form on the Contact us page. Answers are checked against the store's own form
     * fields and saved for the desktop Messages inbox. "website" is a hidden trap field that
     * people never fill in: when it has a value the message is quietly dropped.
     */
    public function contact(Request $request, string $slug, ContactMessageService $messages): JsonResponse
    {
        $store     = Store::where('slug', $slug)->where('is_published', true)->firstOrFail();
        $validated = $request->validate([
            'fields'  => 'required|array|max:' . Store::MAX_CONTACT_FIELDS,
            'branch'  => 'nullable|string|max:120',
            'website' => 'nullable|string|max:255',
        ]);
        $success = $store->resolvedContactPage()['success'];

        if (! empty($validated['website'])) {
            return response()->json(['data' => ['message' => $success]]);
        }

        $messages->submit($store, $validated['fields'], $validated['branch'] ?? null, $request->ip());

        return response()->json(['data' => ['message' => $success]], 201);
    }

    public function checkout(Request $request, string $slug): JsonResponse
    {
        $store = Store::where('slug', $slug)->where('is_published', true)->with('business')->firstOrFail();

        $validated = $request->validate([
            'name'                 => 'required|string|max:150',
            'email'                => 'nullable|email|max:150',
            'phone'                => 'required|string|max:40',
            'address'              => 'required|string|max:500',
            'city'                 => 'required|string|max:120',
            'notes'                => 'nullable|string|max:1000',
            'custom'               => 'nullable|array|max:50', // answers to the store's extra fields, checked in OrderService
            'payment_method'       => 'required|string|in:' . implode(',', Order::paymentMethods()),
            'items'                => 'required|array|min:1|max:100',
            'items.*.listing_id'   => 'required|integer',
            'items.*.variant_id'   => 'nullable|integer', // the chosen option of a product with variants
            'items.*.quantity'     => 'required|numeric|min:1|max:999',
        ], [
            'city.required'        => 'Enter your town so we can work out the delivery charge.',
        ]);

        // Order + gateway session are created together: if the gateway call fails the order is rolled back.
        [$order, $payment] = DB::transaction(function () use ($store, $validated) {
            $order   = $this->orders->place($store, $validated, $validated['items'], $validated['payment_method']);
            $payment = $order->isOnlinePayment()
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

    /** Confirmation page - also the return URL for every redirect gateway. */
    public function order(Request $request, string $slug, string $token): View
    {
        $store = Store::where('slug', $slug)->with('business')->firstOrFail();
        $order = Order::where('business_id', $store->business_id)->where('access_token', $token)->with('items')->firstOrFail();

        if ($order->isOnlinePayment() && ! $request->boolean('cancelled')) {
            $this->gateways->confirmReturn($store, $order, $request->query());
            $order->refresh();
        }

        return view('ecommerce::order', $this->storefront->orderPageData($store, $order, $request->boolean('cancelled')));
    }

    /** Opens a bank's Mastercard Gateway hosted payment page for an MPGS order. */
    public function pay(string $slug, string $token): View|RedirectResponse
    {
        $store = Store::where('slug', $slug)->with('business')->firstOrFail();
        $order = Order::where('business_id', $store->business_id)->where('access_token', $token)->firstOrFail();
        $back  = route('ecommerce.storefront.order', ['slug' => $store->slug, 'token' => $order->access_token]);
        $page  = $this->gateways->mpgsPage($store, $order);

        if (! $page) {
            return redirect($back);
        }

        return view('ecommerce::pay', $page + ['store' => $store, 'order' => $order, 'cancelUrl' => $back . '?cancelled=1']);
    }

    /** Cybersource receipt (customer's browser) and back-office post. Both are HMAC-signed. */
    public function cybersourceReturn(Request $request, string $slug, string $gateway): Response|RedirectResponse
    {
        $store = Store::where('slug', $slug)->with('business')->firstOrFail();
        $order = $this->gateways->handleCybersource($store, $gateway, $request->all());

        if (! $order) {
            return response('INVALID', 400);
        }

        $paid = $order->refresh()->payment_status === 'paid';

        return redirect(route('ecommerce.storefront.order', ['slug' => $store->slug, 'token' => $order->access_token]) . ($paid ? '' : '?cancelled=1'));
    }

    /** OnePay server callback (configured in the OnePay portal). Verified through OnePay's status API. */
    public function onepayNotify(Request $request, string $slug): Response
    {
        $store = Store::where('slug', $slug)->with('business')->firstOrFail();
        $ok    = $this->gateways->handleOnePayNotify($store, $request->all());

        return response($ok ? 'OK' : 'UNKNOWN', $ok ? 200 : 404);
    }

    /** WEBXPAY return (the customer's browser POSTs here; RSA-signed). Sends them on to their order page. */
    public function webxpayReturn(Request $request, string $slug): Response|RedirectResponse
    {
        $store = Store::where('slug', $slug)->with('business')->firstOrFail();
        $order = $this->gateways->handleWebxpayReturn($store, $request->all());

        if (! $order) {
            return response('We could not verify this payment response. Please contact the store.', 400);
        }

        $paid = $order->refresh()->payment_status === 'paid';

        return redirect(route('ecommerce.storefront.order', ['slug' => $store->slug, 'token' => $order->access_token]) . ($paid ? '' : '?cancelled=1'));
    }

    /** DirectPay _responseUrl (server to server, JSON or form; RSA-signed by DirectPay). */
    public function directpayNotify(Request $request, string $slug): Response
    {
        $store = Store::where('slug', $slug)->with('business')->firstOrFail();
        $ok    = $this->gateways->handleDirectPayNotify($store, $request->all());

        return response($ok ? 'OK' : 'INVALID', $ok ? 200 : 400);
    }

    /** Genie Business webhook (sent with each transaction). Confirmed by fetching the transaction from Genie. */
    public function genieNotify(Request $request, string $slug): Response
    {
        $store = Store::where('slug', $slug)->with('business')->firstOrFail();
        $ok    = $this->gateways->handleGenieNotify($store, $request->all());

        return response($ok ? 'OK' : 'UNKNOWN', $ok ? 200 : 404);
    }

    /** Payments.lk webhook (set in the Payments.lk dashboard). Confirmed with GET /v1/checkouts/{id}. */
    public function paymentsLkNotify(Request $request, string $slug): Response
    {
        $store = Store::where('slug', $slug)->with('business')->firstOrFail();
        $this->gateways->handlePaymentsLkNotify($store, $request->all());

        // Always 200 so unrelated events (test.ping, refunds, other stores' ids) are not retried.
        return response('OK', 200);
    }

    public function payhereNotify(Request $request, string $slug): Response
    {
        $store = Store::where('slug', $slug)->with('business')->firstOrFail();
        $ok    = $this->gateways->handlePayhereNotify($store, $request->all());

        return response($ok ? 'OK' : 'INVALID', $ok ? 200 : 400);
    }
}
