<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelInvoice;
use Modules\Hotel\Services\HotelInvoiceService;

/** Monthly invoices of travel agents and companies, and their payments. */
class InvoiceApiController extends HotelApiController
{
    private const PERMISSION = 'hotel_companies';

    public function __construct(private readonly HotelInvoiceService $invoices) {}

    public function index(Request $request): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);
        $today = $this->today($request);
        $ready = $this->invoices->ready($business);
        if (! $this->perPage($request)) {
            return response()->json(['data' => ['invoices' => $this->invoices->list($business, $today), 'ready' => $ready]]);
        }
        $data = $request->validate([
            'tab' => ['nullable', Rule::in(HotelInvoiceService::TABS)],
            'q'   => ['nullable', 'string', 'max:120'],
        ]);
        ['query' => $query, 'counts' => $counts, 'left' => $left] = $this->invoices->search($business, $data['tab'] ?? 'all', $data['q'] ?? '', $today);
        $page = $this->pageOf($query, $request);

        return response()->json(['data' => [
            'invoices' => $this->invoices->rows($page->getCollection(), $today),
            'ready'    => $ready,
            'meta'     => $this->pageMeta($page) + ['counts' => $counts, 'left' => $left],
        ]]);
    }

    public function show(Request $request, int $invoice): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);

        return $this->answer($request, $business, $this->find($business, $invoice));
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'month'      => ['required', 'date_format:Y-m'],
            'total'      => ['required', 'numeric'], // what the user saw
        ]);
        $invoice = $this->invoices->make($business, (int) $data['company_id'], $data['month'], (float) $data['total'], $this->today($request), $this->by($request));

        return $this->answer($request, $business, $invoice, 201);
    }

    public function pay(Request $request, int $invoice): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01'],
            'method' => ['required', Rule::in(array_keys(HotelBooking::PAY_METHODS))],
            'left'   => ['required', 'numeric'], // what the user saw
        ], [], ['method' => 'payment method']);
        $this->invoices->pay($business, $invoice, (float) $data['amount'], $data['method'], (float) $data['left'], $this->user($request, $business));

        return $this->answer($request, $business, $this->find($business, $invoice));
    }

    public function email(Request $request, int $invoice): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);
        $data = $request->validate([
            'to'      => ['required', 'email', 'max:150'],
            'subject' => ['required', 'string', 'max:200'],
            'text'    => ['required', 'string', 'max:5000'],
        ], [], ['to' => 'email address', 'text' => 'message']);
        $model = $this->find($business, $invoice);
        $this->invoices->email($business, $model, $data['to'], $data['subject'], $data['text'], $this->today($request));

        return $this->answer($request, $business, $model);
    }

    public function cancel(Request $request, int $invoice): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:200']])['reason'];
        $this->invoices->cancel($business, $invoice, $reason);

        return $this->answer($request, $business, $this->find($business, $invoice));
    }

    private function find(Business $business, int $id): HotelInvoice
    {
        return HotelInvoice::where('business_id', $business->id)->findOrFail($id);
    }

    private function answer(Request $request, Business $business, HotelInvoice $invoice, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->invoices->details($business, $invoice, $this->today($request))], $status);
    }
}
