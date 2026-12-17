<?php

namespace Modules\Pos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Services\InvoiceService;

class PosInvoiceApiController extends Controller
{
    use ResolvesPosBusinessForApi;

    public function __construct(
        private readonly InvoiceService $invoices,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $business   = $this->businessOrAbort($request);
        $search     = trim((string) $request->query('q', ''));
        $status     = (string) $request->query('status', 'all');
        $customerId = $request->query('customer_id') ? (int) $request->query('customer_id') : null;
        $filters    = $request->validate([
            'date_from'      => ['nullable', 'date_format:Y-m-d'],
            'date_to'        => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'date_field'     => ['nullable', 'in:issue,due'],
            'payment_method' => ['nullable', 'in:'.implode(',', array_keys(Invoice::PAYMENT_METHODS))],
        ]);

        $list = $this->invoices->listForBusiness(
            $business,
            $search !== '' ? $search : null,
            $status !== 'all' ? $status : null,
            $customerId,
            $filters,
        );

        return response()->json([
            'data' => $list->map(fn ($i) => $this->formatListItem($i))->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'pos_checkout');
        $validated = $this->validateHeader($request, $business);

        try {
            $invoice = $this->invoices->create(
                $business,
                $validated,
                $request->input('items', []),
            );
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => $e->errors()], 422);
        }

        $invoice->load(['customer', 'items.product']);

        return response()->json([
            'message' => 'Invoice ' . $invoice->invoice_number . ' created.',
            'data'    => $this->formatDetail($invoice),
        ], 201);
    }

    public function show(Request $request, Invoice $invoice): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        abort_unless((int) $invoice->business_id === (int) $business->id, 404);

        $invoice->load(['customer', 'items.product']);

        return response()->json(['data' => $this->formatDetail($invoice)]);
    }

    public function update(Request $request, Invoice $invoice): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        abort_unless((int) $invoice->business_id === (int) $business->id, 404);
        $this->abortUnlessPerm($request, $business, 'pos_checkout');

        $validated = $this->validateHeader($request, $business, $invoice);

        try {
            $invoice = $this->invoices->update($invoice, $validated, $request->input('items', []));
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => $e->errors()], 422);
        }

        $invoice->load(['customer', 'items.product']);

        return response()->json([
            'message' => 'Invoice updated.',
            'data'    => $this->formatDetail($invoice),
        ]);
    }

    public function enableShare(Request $request, Invoice $invoice): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        abort_unless((int) $invoice->business_id === (int) $business->id, 404);

        $invoice = $this->invoices->enableShare($invoice);

        return response()->json([
            'share_token' => $invoice->share_token,
            'share_url'   => url('/invoice/share/' . $invoice->share_token),
        ]);
    }

    public function markSent(Request $request, Invoice $invoice): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        abort_unless((int) $invoice->business_id === (int) $business->id, 404);

        $this->invoices->markSent($invoice);

        return response()->json(['message' => 'Marked as sent.', 'status' => $invoice->fresh()->status]);
    }

    public function markPaid(Request $request, Invoice $invoice): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        abort_unless((int) $invoice->business_id === (int) $business->id, 404);

        try {
            $this->invoices->markPaid($invoice);
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Marked as paid.', 'status' => $invoice->fresh()->status]);
    }

    public function markOverdue(Request $request, Invoice $invoice): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        abort_unless((int) $invoice->business_id === (int) $business->id, 404);

        $this->invoices->markOverdue($invoice);

        return response()->json(['message' => 'Marked as overdue.', 'status' => $invoice->fresh()->status]);
    }

    public function cancel(Request $request, Invoice $invoice): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        abort_unless((int) $invoice->business_id === (int) $business->id, 404);

        $this->invoices->cancel($invoice);

        return response()->json(['message' => 'Invoice cancelled.', 'status' => $invoice->fresh()->status]);
    }

    public function destroy(Request $request, Invoice $invoice): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        abort_unless((int) $invoice->business_id === (int) $business->id, 404);
        $this->abortUnlessPerm($request, $business, 'pos_checkout');

        try {
            $this->invoices->delete($invoice);
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Invoice deleted.']);
    }

    // ── Formatters ────────────────────────────────────────────────────────────

    private function formatListItem(Invoice $i): array
    {
        return [
            'id'                   => (int) $i->id,
            'invoice_number'       => $i->invoice_number,
            'status'               => $i->status,
            'status_label'         => $i->statusLabel(),
            'status_color'         => $i->statusColor(),
            'customer_name'        => $i->customer?->name,
            'reference'            => $i->reference,
            'issue_date'           => $i->issue_date?->toDateString(),
            'due_date'             => $i->due_date?->toDateString(),
            'is_overdue'           => $i->isPaymentDue(),
            'total'                => round((float) $i->total, 2),
            'payment_method'       => $i->payment_method,
            'payment_method_label' => $i->paymentMethodLabel(),
            'proposal_count'       => (int) ($i->proposal_count ?? 0),
        ];
    }

    private function formatDetail(Invoice $i): array
    {
        return [
            ...$this->formatListItem($i),
            'subtotal'        => round((float) $i->subtotal, 2),
            'discount_amount' => round((float) $i->discount_amount, 2),
            'tax_amount'      => round((float) $i->tax_amount, 2),
            'notes'           => $i->notes,
            'payment_method'  => $i->payment_method,
            'customer_id'     => $i->customer_id,
            'is_editable'     => $i->isEditable(),
            'share_token'     => $i->share_token,
            'share_url'       => $i->share_token ? url('/invoice/share/' . $i->share_token) : null,
            'items'           => $i->items->map(fn ($item) => [
                'id'             => (int) $item->id,
                'product_id'     => $item->product_id,
                'item_type'      => $item->product_id ? 'product' : ($item->service_item_id ? 'service' : 'custom'),
                // Sent back unchanged when the invoice is edited, so a service line keeps its link
                'service_item_id'=> $item->service_item_id ? (int) $item->service_item_id : null,
                'is_subscription'=> (bool) $item->product?->is_subscription,
                'description'    => $item->description,
                'serial_number'  => $item->serial_number,
                'track_serial'   => (bool) $item->product?->track_serial,
                'quantity'       => round((float) $item->quantity, 3),
                'unit_price'     => round((float) $item->unit_price, 2),
                'discount_type'  => $item->discount_type ?? 'pct',
                'discount_value' => round((float) ($item->discount_value ?? 0), 2),
                'tax_pct'        => round((float) ($item->tax_pct ?? 0), 2),
                'tax_type'       => $item->tax_type ?? 'pct',
                'line_total'     => round((float) $item->line_total, 2),
                // Warranty + rental details, so a reprint shows the same lines as the first print
                'warranty_type'       => $item->warranty_type,
                'warranty_date'       => $item->warranty_date?->toDateString(),
                'warranty_expires_at' => $item->warranty_date?->toDateString(),
                'warranty_days'       => ($item->warranty_date && $i->issue_date)
                    ? max(0, (int) $i->issue_date->copy()->startOfDay()->diffInDays($item->warranty_date->copy()->startOfDay(), false))
                    : null,
                'rental_daily_rate'          => $item->rental_daily_rate !== null ? round((float) $item->rental_daily_rate, 2) : null,
                'rental_return_date'         => $item->rental_return_date?->toDateString(),
                'rental_late_fee_multiplier' => $item->rental_late_fee_multiplier !== null ? round((float) $item->rental_late_fee_multiplier, 2) : null,
            ])->values()->all(),
        ];
    }

    private function validateHeader(Request $request, \Modules\Business\Models\Business $business, ?Invoice $invoice = null): array
    {
        return $request->validate([
            'invoice_number'          => [
                'nullable', 'string', 'max:40',
                Rule::unique('invoices', 'invoice_number')
                    ->where(fn ($q) => $q->where('business_id', $business->id))
                    ->ignore($invoice?->id),
            ],
            'customer_id'           => ['nullable', 'integer', Rule::exists('pos_customers', 'id')->where(fn ($q) => $q->where('business_id', $business->id))],
            'reference'               => ['nullable', 'string', 'max:120'],
            'issue_date'              => ['required', 'date'],
            'due_date'                => ['nullable', 'date'],
            'notes'                   => ['nullable', 'string', 'max:5000'],
            'payment_method'          => ['nullable', 'string', Rule::in(array_keys(Invoice::PAYMENT_METHODS))],
            'discount_amount'         => ['nullable', 'numeric', 'min:0'],
            'tax_amount'              => ['nullable', 'numeric', 'min:0'],
            'items'                   => ['required', 'array', 'min:1'],
            'items.*.item_type'       => ['nullable', 'string', 'in:product,service,custom'],
            'items.*.product_id'      => ['nullable', 'integer'],
            'items.*.service_item_id' => ['nullable', 'integer'],
            'items.*.description'     => ['nullable', 'string', 'max:255'],
            'items.*.serial_number'   => ['nullable', 'string', 'max:120'],
            'items.*.quantity'        => ['required', 'numeric', 'min:0.001'],
            'items.*.unit_price'      => ['required', 'numeric', 'min:0'],
            'items.*.discount_type'   => ['nullable', 'string', 'in:pct,flat'],
            'items.*.discount_value'  => ['nullable', 'numeric', 'min:0'],
            'items.*.tax_pct'         => ['nullable', 'numeric', 'min:0'],
            'items.*.tax_type'        => ['nullable', 'string', 'in:pct,flat,percentage'],
            'items.*.warranty_type'   => ['nullable', 'string', 'in:lifetime,date'],
            'items.*.warranty_date'   => ['nullable', 'date_format:Y-m-d'],
            'items.*.rental_daily_rate'          => ['nullable', 'numeric', 'min:0'],
            'items.*.rental_return_date'         => ['nullable', 'date_format:Y-m-d'],
            'items.*.rental_late_fee_multiplier' => ['nullable', 'numeric', 'min:0'],
        ]);
    }
}
