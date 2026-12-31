<?php

namespace Modules\Hotel\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelCompany;
use Modules\Hotel\Models\HotelInvoice;
use Modules\Hotel\Models\HotelInvoiceLine;
use Modules\Mail\Mail\ComposedMail;
use Modules\Mail\Services\BusinessMailerService;
use Modules\Pos\Models\CreditPayment;
use Modules\Pos\Models\Sale;
use Modules\Pos\Services\CustomerCreditService;

/**
 * Monthly invoices for travel agents and companies. The money they owe is the credit of the
 * check-out sales, so an invoice only lists those stays and never counts as income itself.
 */
class HotelInvoiceService
{
    public const TABS = ['all', 'open', 'overdue', 'paid', 'cancelled'];

    public function __construct(
        private readonly CustomerCreditService $credit,
        private readonly HotelBillPdfService $pdf,
        private readonly BusinessMailerService $mailer,
        private readonly HotelSettingsService $settings,
    ) {}

    /** For an older app, which does not know about pages: everything not paid yet, and the other invoices of the last two years. */
    public function list(Business $business, string $today): array
    {
        return $this->rows(HotelInvoice::with(['company', 'lines.booking.sale'])->where('business_id', $business->id)
            ->where(fn (Builder $q) => $q->whereDate('issued_on', '>=', CarbonImmutable::parse($today)->subYears(2)->format('Y-m-d'))->orWhere($this->owes(...)))
            ->orderByDesc('number')->get(), $today);
    }

    /**
     * The invoices of one tab, the newest first, with the number on each tab and what is left to pay on the open one.
     *
     * @return array{query: Builder, counts: array<string, int>, left: float}
     */
    public function search(Business $business, string $tab, string $q, string $today): array
    {
        $ids = $q === '' ? null : $this->matching($business, $q);
        $base = fn (): Builder => HotelInvoice::with(['company', 'lines.booking.sale'])->where('business_id', $business->id)->when($ids !== null, fn (Builder $w) => $w->whereIn('id', $ids));
        // Paid or not comes from the sales of the stays, not from the invoice
        $open = $base()->where($this->owes(...))->get()->filter(fn (HotelInvoice $i) => $i->left() > 0);
        $overdue = $open->filter(fn (HotelInvoice $i) => $i->status($today) === 'overdue');
        $tabs = [
            'all'       => fn (Builder $w) => $w,
            'open'      => fn (Builder $w) => $w->whereIn('id', $open->modelKeys()),
            'overdue'   => fn (Builder $w) => $w->whereIn('id', $overdue->modelKeys()),
            'paid'      => fn (Builder $w) => $w->whereNull('cancelled_at')->whereNotIn('id', $open->modelKeys()),
            'cancelled' => fn (Builder $w) => $w->whereNotNull('cancelled_at'),
        ];
        $owing = match ($tab) { 'all', 'open' => $open, 'overdue' => $overdue, default => $open->take(0) };

        return [
            'query'  => $tabs[$tab]($base())->orderByDesc('number'),
            'counts' => array_map(fn (\Closure $only) => $only($base())->count(), $tabs),
            'left'   => round((float) $owing->sum(fn (HotelInvoice $i) => $i->left()), 2),
        ];
    }

    /** @param iterable<HotelInvoice> $invoices @return list<array<string, mixed>> */
    public function rows(iterable $invoices, string $today): array
    {
        return collect($invoices)->map(fn (HotelInvoice $i) => $this->row($i, $today))->values()->all();
    }

    private function owes(Builder $q): void
    {
        $q->whereNull('cancelled_at')->whereHas('lines.booking.sale', fn (Builder $s) => $s
            ->where('payment_method', Sale::PAYMENT_CREDIT)->whereColumn('amount_paid', '<', 'total'));
    }

    /** By company, invoice number (INV-0012) or month (December 2026), as they are on the screen. @return list<int> */
    private function matching(Business $business, string $q): array
    {
        $names = HotelCompany::where('business_id', $business->id)->pluck('name', 'id');

        return HotelInvoice::where('business_id', $business->id)->get(['id', 'company_id', 'number', 'month'])
            ->filter(fn (HotelInvoice $i) => mb_stripos(($names[$i->company_id] ?? '').' '.$i->reference().' '.$this->monthName($i->month), $q) !== false)->modelKeys();
    }

    /**
     * Stays that a company has to pay and that are on no invoice yet, per company and month of departure.
     *
     * @return list<array{company_id: int, company: string, month: string, total: float, stays: list<array<string, mixed>>}>
     */
    public function ready(Business $business): array
    {
        return $this->waiting($business->id)
            ->groupBy(fn (HotelBooking $b) => $b->company_id.' '.$this->monthOf($b))
            ->map(fn (Collection $group) => [
                'company_id' => (int) $group->first()->company_id,
                'company'    => $group->first()->company->name,
                'month'      => $this->monthOf($group->first()),
                'total'      => round((float) $group->sum(fn (HotelBooking $b) => $b->companyPart()), 2),
                'stays'      => $group->sortBy('number')->map(fn (HotelBooking $b) => $this->stay($b, $b->companyPart()))->values()->all(),
            ])->sortBy([['month', 'desc'], ['company', 'asc']])->values()->all();
    }

    /** @param float $seen the total on the user's screen */
    public function make(Business $business, int $companyId, string $month, float $seen, string $today, ?string $by): HotelInvoice
    {
        return DB::transaction(function () use ($business, $companyId, $month, $seen, $today, $by): HotelInvoice {
            Business::whereKey($business->id)->lockForUpdate()->first();
            $company = HotelCompany::where('business_id', $business->id)->findOrFail($companyId);
            $stays = $this->waiting($business->id, $companyId)->filter(fn (HotelBooking $b) => $this->monthOf($b) === $month);
            $total = round((float) $stays->sum(fn (HotelBooking $b) => $b->companyPart()), 2);
            if ($stays->isEmpty() || abs($total - $seen) >= 0.01) {
                $this->fail('total', $stays->isEmpty() ? 'These stays are on an invoice already.' : 'The stays of this month were changed meanwhile. Check the new total and try again.');
            }

            $due = CarbonImmutable::parse($today)->addDays($company->pay_days)->format('Y-m-d');
            $invoice = HotelInvoice::create([
                'business_id' => $business->id,
                'company_id'  => $company->id,
                'number'      => (int) HotelInvoice::where('business_id', $business->id)->max('number') + 1,
                'month'       => $month,
                'issued_on'   => $today,
                'due_on'      => $due,
                'total'       => $total,
                'user_name'   => $by,
            ]);
            $invoice->lines()->createMany($stays->sortBy('number')->map(fn (HotelBooking $b) => ['booking_id' => $b->id, 'amount' => $b->companyPart()])->all());
            Sale::whereIn('id', $stays->pluck('pos_sale_id'))->update(['credit_due_date' => $due]); // Customers shows the same date

            return $invoice;
        });
    }

    /** @param float $seen what was left to pay on the user's screen, so one payment sent twice is taken once */
    public function pay(Business $business, int $id, float $amount, string $method, float $seen, User $user): HotelInvoice
    {
        return $this->locked($business, $id, function (HotelInvoice $invoice) use ($business, $amount, $method, $seen, $user): void {
            $left = $invoice->left();
            if (abs($left - $seen) >= 0.01) {
                $this->fail('left', 'Another payment was saved for this invoice meanwhile. Check what is left to pay.');
            }
            if ($amount > $left) {
                $this->fail('amount', 'The payment cannot be more than what is left to pay.');
            }
            $customer = $invoice->company->customer ?? $this->fail('amount', 'This company was deleted from Customers, so its payment cannot be saved.');
            $this->credit->receivePayment($business, $customer, $user, $amount, $method, null, $this->saleIds($invoice));
        });
    }

    /** The stays can be put on a new invoice. */
    public function cancel(Business $business, int $id, string $reason): HotelInvoice
    {
        return $this->locked($business, $id, function (HotelInvoice $invoice) use ($reason): void {
            if (CreditPayment::whereIn('pos_sale_id', $this->saleIds($invoice))->exists()) {
                $this->fail('reason', 'The company has paid part of this invoice, so it cannot be cancelled.');
            }
            $invoice->update(['cancelled_at' => now(), 'cancel_reason' => $reason]);
        });
    }

    public function email(Business $business, HotelInvoice $invoice, string $to, string $subject, string $text, string $today): void
    {
        if ($invoice->cancelled_at) {
            $this->fail('to', 'This invoice is cancelled.');
        }
        $file = ['name' => 'Invoice '.$invoice->reference().'.pdf', 'mime' => 'application/pdf', 'data' => $this->pdf->invoice($business, $this->details($business, $invoice, $today))];
        $result = $this->mailer->send($business, new ComposedMail($subject, nl2br(e($text)), files: [$file]), $to);
        if (! $result['success']) {
            $this->fail('to', $result['error'] ?: 'The email could not be sent.');
        }
        $invoice->update(['sent_at' => now(), 'sent_to' => $to]);
        if (blank($invoice->company->email)) {
            $invoice->company->update(['email' => $to]);
        }
    }

    // ── What the app shows ──────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function row(HotelInvoice $i, string $today): array
    {
        $left = $i->left();

        return [
            'id'         => (int) $i->id,
            'reference'  => $i->reference(),
            'company_id' => (int) $i->company_id,
            'company'    => $i->company->name,
            'month'      => $i->month,
            'stays'      => $i->lines->count(),
            'issued_on'  => $i->issued_on->format('Y-m-d'),
            'due_on'     => $i->due_on->format('Y-m-d'),
            'total'      => (float) $i->total,
            'paid'       => $i->cancelled_at ? 0.0 : round((float) $i->total - $left, 2),
            'left'       => $left,
            'status'     => $i->status($today),
        ];
    }

    /** One invoice with its stays and payments, for the window, the printed page and the PDF. @return array<string, mixed> */
    public function details(Business $business, HotelInvoice $invoice, string $today): array
    {
        $invoice->load(['company', 'lines.booking.sale', 'lines.booking.lines', 'lines.booking.stays', 'lines.booking.customer']);
        $row = $this->row($invoice, $today);
        $money = fn (float $v) => $this->pdf->money($business, $v);
        $month = $this->monthName($invoice->month);
        $c = $invoice->company;

        return $row + [
            'contact'       => $c->only(['name', 'contact_person', 'phone', 'email', 'address', 'tax_number']),
            'month_name'    => $month,
            'by'            => $invoice->user_name,
            'sent_at'       => $invoice->sent_at?->toIso8601String(),
            'sent_to'       => $invoice->sent_to,
            'cancel_reason' => $invoice->cancel_reason,
            'lines'         => $invoice->lines->map(fn (HotelInvoiceLine $l) => $this->stay($l->booking, (float) $l->amount))->all(),
            'payments'      => $invoice->cancelled_at ? [] : CreditPayment::with('user:id,name')->whereIn('pos_sale_id', $this->saleIds($invoice))->orderBy('id')->get()
                ->groupBy('reference')->map(fn (Collection $rows) => [ // one payment is one row per stay
                    'amount' => round((float) $rows->sum('amount'), 2),
                    'method' => $rows->first()->payment_method,
                    'at'     => $rows->first()->paid_at?->toIso8601String(),
                    'by'     => $rows->first()->user?->name,
                ])->values()->all(),
            'printed'       => $this->settings->printed($business),
            'email'         => [
                'to'      => $invoice->sent_to ?? $c->email,
                'subject' => "Invoice {$invoice->reference()} from {$business->name}",
                'text'    => 'Dear '.($c->contact_person ?: $c->name).",\n\nPlease find our invoice for $month attached.\n\nInvoice: {$invoice->reference()}\nTotal: {$money($row['total'])}\n"
                    .($row['paid'] > 0 ? "Paid: {$money($row['paid'])}\nLeft to pay: {$money($row['left'])}\n" : '')
                    ."Pay before: {$invoice->due_on->format('j F Y')}\n\nThank you,\n{$business->name}",
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function stay(HotelBooking $b, float $amount): array
    {
        return [
            'booking'   => HotelBooking::reference($b->number),
            'guest'     => $b->customer?->name ?? $b->guest_name,
            'check_in'  => $b->check_in->format('Y-m-d'),
            'check_out' => $b->check_out->format('Y-m-d'),
            'rooms'     => $b->stays->pluck('room_name')->unique()->sort(SORT_NATURAL)->join(', '),
            'covers'    => $b->bill_to, // stay | all
            'amount'    => $amount,
        ];
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    /** @return Collection<int, HotelBooking> */
    private function waiting(int $businessId, ?int $companyId = null): Collection
    {
        return HotelBooking::with(HotelBooking::PARTS)->where('business_id', $businessId)
            ->when($companyId, fn (Builder $q) => $q->where('company_id', $companyId))
            ->whereNotNull('company_id')->where('bill_to', '!=', 'guest')->where('status', 'checked_out')->where('bill_reopened', false)
            ->whereHas('sale', fn (Builder $s) => $s->where('payment_method', Sale::PAYMENT_CREDIT)->where('status', Sale::STATUS_COMPLETED))
            ->whereNotIn('id', HotelInvoiceLine::whereHas('invoice', fn (Builder $i) => $i->where('business_id', $businessId)->whereNull('cancelled_at'))->select('booking_id'))
            ->get();
    }

    /** The guest left in this month. */
    private function monthOf(HotelBooking $b): string
    {
        return ($b->stays->max('left_on') ?? $b->check_out)->format('Y-m');
    }

    private function monthName(string $month): string
    {
        return CarbonImmutable::parse("$month-01")->format('F Y');
    }

    /** @return list<int> */
    private function saleIds(HotelInvoice $invoice): array
    {
        return $invoice->lines->map(fn (HotelInvoiceLine $l) => $l->booking?->pos_sale_id)->filter()->values()->all();
    }

    private function locked(Business $business, int $id, \Closure $change): HotelInvoice
    {
        return DB::transaction(function () use ($business, $id, $change): HotelInvoice {
            Business::whereKey($business->id)->lockForUpdate()->first();
            $invoice = HotelInvoice::with(['company.customer', 'lines.booking.sale'])->where('business_id', $business->id)->findOrFail($id);
            if ($invoice->cancelled_at) {
                $this->fail('status', 'This invoice is cancelled.');
            }
            $change($invoice);

            return $invoice;
        });
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
