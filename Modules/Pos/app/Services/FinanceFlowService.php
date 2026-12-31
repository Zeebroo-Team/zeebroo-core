<?php

namespace Modules\Pos\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Account\Models\Bill;
use Modules\Account\Models\Loan;
use Modules\Account\Models\Rental;
use Modules\Account\Services\BillService;
use Modules\Account\Services\LoanOverviewTooltipService;
use Modules\Account\Services\LoanService;
use Modules\Account\Services\RentalService;
use Modules\Business\Models\Business;
use Modules\Hotel\Services\HotelTourMoneyService;
use Modules\Pos\Models\Sale;

/**
 * Finance → Financial Flow Chart (desktop). Every bill / loan / rental with its monthly
 * cost, next due date and overdue amount, plus this month's income and the asset
 * headline figures (from FinanceOverviewService) so the map shows the whole picture.
 */
class FinanceFlowService
{
    /** Quotation win rate looks back this many days so it is not empty early in the month. */
    private const WIN_RATE_DAYS = 90;

    /** Days ahead the Due Timeline shows. */
    private const TIMELINE_DAYS = 30;

    public function __construct(
        private readonly BillService $billService,
        private readonly RentalService $rentalService,
        private readonly LoanOverviewTooltipService $loanService,
        private readonly LoanService $loanOverdue,
        private readonly FinanceOverviewService $overview,
        private readonly HotelTourMoneyService $tourMoney,
    ) {}

    public function build(Business $business, bool $withSales): array
    {
        $today = Carbon::today();

        $bills   = $this->bills($business, $today);
        $loans   = $this->loans($business, $today);
        $rentals = $this->rentals($business, $today);

        $recurringBills = $bills->where('is_one_time', false);
        $oneTimeBills   = $bills->where('is_one_time', true);

        $billsMonthly   = (float) $recurringBills->sum('monthly');
        $loansMonthly   = (float) $loans->sum('monthly');
        $rentalsMonthly = (float) $rentals->sum('monthly');
        $totalMonthly   = $billsMonthly + $loansMonthly + $rentalsMonthly;

        $oneTimeUnpaid = (float) $oneTimeBills->where('paid', false)->sum('amount');

        $all          = $bills->concat($loans)->concat($rentals);
        $overdueCount = $all->where('overdue', true)->count();
        $overdueTotal = (float) $all->sum('overdue_amount');

        // Assets + POS month figures come from the Overview so both tabs agree
        $ov = $this->overview->build($business, $withSales);

        $income = $withSales ? $this->income($business, $ov['sales'] ?? null) : null;

        return [
            'business_name' => $business->name,
            'bills'   => $bills->values(),
            'loans'   => $loans->values(),
            'rentals' => $rentals->values(),
            'income'  => $income,
            'assets'  => [
                'properties'    => $ov['properties'],
                'investments'   => $ov['investments'],
                'modifications' => $ov['modifications'],
                'budgets'       => $ov['budgets'],
            ],
            'summary' => [
                'bills_count'         => $bills->count(),
                'bills_overdue'       => $bills->where('overdue', true)->count(),
                'recurring_count'     => $recurringBills->count(),
                'recurring_overdue'   => $recurringBills->where('overdue', true)->count(),
                'bills_monthly'       => round($billsMonthly, 2),
                'bills_monthly_fmt'   => $this->fmt($billsMonthly),
                'one_time_count'      => $oneTimeBills->count(),
                'one_time_overdue'    => $oneTimeBills->where('overdue', true)->count(),
                'one_time_unpaid'     => round($oneTimeUnpaid, 2),
                'one_time_unpaid_fmt' => $this->fmt($oneTimeUnpaid),
                'loans_count'         => $loans->count(),
                'loans_overdue'       => $loans->where('overdue', true)->count(),
                'loans_monthly'       => round($loansMonthly, 2),
                'loans_monthly_fmt'   => $this->fmt($loansMonthly),
                'rentals_count'       => $rentals->count(),
                'rentals_overdue'     => $rentals->where('overdue', true)->count(),
                'rentals_monthly'     => round($rentalsMonthly, 2),
                'rentals_monthly_fmt' => $this->fmt($rentalsMonthly),
                'total_monthly'       => round($totalMonthly, 2),
                'total_monthly_fmt'   => $this->fmt($totalMonthly),
                'overdue_count'       => $overdueCount,
                'overdue_total'       => round($overdueTotal, 2),
                'overdue_total_fmt'   => $this->fmt($overdueTotal),
                'total_items'         => $all->count(),
                'income_month'        => $income['month_total'] ?? null,
                'income_month_fmt'    => $income['month_total_fmt'] ?? null,
                // Income so far this month minus the monthly cost estimate
                'left_over'           => $income !== null ? round($income['month_total'] - $totalMonthly, 2) : null,
                'left_over_fmt'       => $income !== null ? $this->fmt($income['month_total'] - $totalMonthly) : null,
            ],
        ];
    }

    private function bills(Business $business, Carbon $today): Collection
    {
        $bills = Bill::where('business_id', $business->id)
            ->with(['ledgerTransactions'])
            ->orderBy('name')
            ->get();

        return $bills->map(function (Bill $b) use ($today) {
            $oneTime = $b->isOneTime();
            $monthly = $oneTime ? 0.0 : $this->monthlyEquiv((float) $b->recurring_cost, (string) ($b->recurring_type ?? ''), [
                'day' => Bill::RECURRING_PER_DAY, 'month' => Bill::RECURRING_PER_MONTH, 'year' => Bill::RECURRING_PER_YEAR,
            ]);

            $rows = $this->billService->billBillingScheduleWithPaymentStatus($b, $today, $this->timelineEnd($today));
            // Bills can be part-paid: only what is still owed counts
            $due = $this->dueInfo($rows, $today, fn (array $r) => (float) ($r['outstanding_raw'] ?? $r['amount']));

            return [
                'kind'           => 'bill',
                'id'             => $b->id,
                'name'           => $b->name,
                'category_label' => $b->categoryDisplayLabel(),
                'is_one_time'    => $oneTime,
                'varies'         => (bool) $b->amount_varies_by_usage,
                'amount'         => round((float) $b->recurring_cost, 2),
                'amount_fmt'     => $b->amount_varies_by_usage ? 'Varies' : $this->fmt((float) $b->recurring_cost),
                'cadence'        => $oneTime ? 'One-time' : (Bill::recurringTypes()[$b->recurring_type] ?? $b->recurring_type),
                'monthly'        => round($monthly, 2),
                'overdue'        => $this->billService->billHasOverduePayments($b, $today),
                'paid'           => $oneTime && $rows->isNotEmpty() && $rows->every(fn ($r) => $r['paid']),
                'property_id'    => $b->property_id,
            ] + $due;
        })->values();
    }

    private function loans(Business $business, Carbon $today): Collection
    {
        $loans = Loan::where('business_id', $business->id)
            ->with(['ledgerTransactions', 'externalInstallmentMarks'])
            ->latest()
            ->get();

        return $loans->map(function (Loan $l) use ($today) {
            $summary = $this->loanService->summarizeLoan($l);
            $monthly = (float) ($summary['approx_monthly'] ?? 0);
            $rows    = $l->first_installment_due_date
                ? $this->loanService->installmentScheduleWithPaymentStatus($l, $today)
                : collect();

            $remaining = $rows->where('paid', false)->count();

            return [
                'kind'        => 'loan',
                'id'          => $l->id,
                'name'        => $l->name ?: ($l->lender_name ?? 'Loan'),
                'monthly'     => round($monthly, 2),
                'monthly_fmt' => $summary['approx_monthly_formatted'],
                'cadence'     => $summary['cadence_label'],
                // Same rule as the bell's loan-overdue alert
                'overdue'     => $this->loanOverdue->loanHasOverduePayments($l, $today),
                'installments_left' => $remaining,
                'installments_all'  => $rows->count(),
            ] + $this->dueInfo($rows, $today, fn (array $r) => (float) $r['amount']);
        })->values();
    }

    private function rentals(Business $business, Carbon $today): Collection
    {
        $rentals = Rental::where('business_id', $business->id)
            ->with(['ledgerTransactions', 'externalBillingMarks'])
            ->latest()
            ->get();

        $types = Rental::recurringTypes();

        return $rentals->map(function (Rental $r) use ($today, $types) {
            $monthly = $this->monthlyEquiv((float) $r->recurring_cost, (string) $r->recurring_type, [
                'day' => Rental::RECURRING_PER_DAY, 'month' => Rental::RECURRING_PER_MONTH, 'year' => Rental::RECURRING_PER_YEAR,
            ]);
            $rows = $this->rentalService->rentalBillingScheduleWithPaymentStatus($r, $today, $this->timelineEnd($today));

            return [
                'kind'     => 'rental',
                'id'       => $r->id,
                'name'     => $r->property_type,
                'cost_fmt' => $this->fmt((float) $r->recurring_cost),
                'cadence'  => $types[$r->recurring_type] ?? $r->recurring_type,
                'monthly'  => round($monthly, 2),
                'overdue'  => $this->rentalService->rentalHasOverduePayments($r, $today),
            ] + $this->dueInfo($rows, $today, fn (array $row) => (float) $row['amount']);
        })->values();
    }

    /**
     * Overdue amount (unpaid dates before today, or today for bills / rentals - the
     * schedule's own past_due_unpaid flag) and the next unpaid date from today on.
     */
    private function dueInfo(Collection $rows, Carbon $today, callable $owed): array
    {
        $pastDue = $rows->filter(fn (array $r) => $r['past_due_unpaid']);
        $next    = $rows->first(fn (array $r) => ! $r['paid'] && ! $r['past_due_unpaid'] && $r['due']->gte($today));

        $overdueAmount = (float) $pastDue->sum(fn (array $r) => $owed($r));

        // Unpaid dates in the Due Timeline window (today is already in $pastDue for bills / rentals)
        $until    = $this->timelineEnd($today);
        $upcoming = $rows
            ->filter(fn (array $r) => ! $r['paid'] && ! $r['past_due_unpaid'] && $r['due']->gte($today) && $r['due']->lte($until))
            ->map(fn (array $r) => ['date' => $r['due']->toDateString(), 'amount' => round($owed($r), 2)])
            ->values();

        return [
            'overdue_amount'     => round($overdueAmount, 2),
            'overdue_amount_fmt' => $this->fmt($overdueAmount),
            'overdue_periods'    => $pastDue->count(),
            'overdue_since'      => $pastDue->isNotEmpty() ? $pastDue->first()['due']->toDateString() : null,
            'upcoming'           => $upcoming,
            'next_due'           => $next ? $next['due']->toDateString() : null,
            'next_due_days'      => $next ? (int) $today->diffInDays($next['due']->copy()->startOfDay()) : null,
            'next_due_amount_fmt'=> $next ? $this->fmt($owed($next)) : null,
        ];
    }

    /** Last day of the Due Timeline. Schedules run at least this far, past their usual 120-date cap. */
    private function timelineEnd(Carbon $today): Carbon
    {
        return $today->copy()->addDays(self::TIMELINE_DAYS);
    }

    /** This month's income by source, plus money still to collect. */
    private function income(Business $business, ?array $sales): array
    {
        $from = Carbon::now()->startOfMonth()->toDateString();
        $to   = Carbon::now()->toDateString();

        $posTotal = (float) ($sales['total'] ?? 0);

        $invPaid = 0.0; $invPaidCount = 0; $invOpen = 0.0; $invOpenCount = 0; $invOverdueCount = 0;
        if (Schema::hasTable('invoices')) {
            $paid = DB::table('invoices')->where('business_id', $business->id)->where('status', 'paid')
                ->whereBetween('issue_date', [$from, $to])
                ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(total), 0) as total')->first();
            $invPaid      = (float) $paid->total;
            $invPaidCount = (int) $paid->cnt;

            // Still to collect: every sent / overdue invoice, whatever its date
            $open = DB::table('invoices')->where('business_id', $business->id)->whereIn('status', ['sent', 'overdue'])
                ->selectRaw("COUNT(*) as cnt, COALESCE(SUM(total), 0) as total, SUM(CASE WHEN status = 'overdue' THEN 1 ELSE 0 END) as late")
                ->first();
            $invOpen         = (float) $open->total;
            $invOpenCount    = (int) $open->cnt;
            $invOverdueCount = (int) $open->late;
        }

        $quoOpen = 0.0; $quoOpenCount = 0; $winRate = null;
        if (Schema::hasTable('quotations')) {
            $open = DB::table('quotations')->where('business_id', $business->id)->whereIn('status', ['draft', 'sent'])
                ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(total), 0) as total')->first();
            $quoOpen      = (float) $open->total;
            $quoOpenCount = (int) $open->cnt;

            $decided = DB::table('quotations')->where('business_id', $business->id)
                ->whereIn('status', ['accepted', 'rejected', 'expired'])
                ->where('quote_date', '>=', Carbon::today()->subDays(self::WIN_RATE_DAYS)->toDateString())
                ->selectRaw("COUNT(*) as cnt, SUM(CASE WHEN status = 'accepted' THEN 1 ELSE 0 END) as won")->first();
            $winRate = (int) $decided->cnt > 0 ? round((int) $decided->won / (int) $decided->cnt * 100, 1) : null;
        }

        $credit = 0.0; $creditCount = 0;
        if (Schema::hasTable('pos_sales')) {
            $row = DB::table('pos_sales')->where('business_id', $business->id)
                ->where('status', Sale::STATUS_COMPLETED)
                ->where('payment_method', Sale::PAYMENT_CREDIT)
                // Same rule as Customers. Not is_settled: unpaid credit sales have it too
                ->whereRaw('total - COALESCE(amount_paid, 0) > 0.005')
                ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(total - COALESCE(amount_paid, 0)), 0) as owed')
                ->first();
            $credit      = (float) $row->owed;
            $creditCount = (int) $row->cnt;
        }

        // Commission paid by tour companies; null while the Hotel feature is off
        $tourMonth = $this->tourMoney->commission($business, Carbon::now()->startOfMonth(), Carbon::now()->endOfDay());

        $monthTotal = $posTotal + $invPaid + ($tourMonth['total'] ?? 0);

        // Year so far: completed POS sales + paid invoices + tour commission since 1 January
        $yearFrom = Carbon::now()->startOfYear();
        $tourYear = $this->tourMoney->commission($business, $yearFrom->copy(), Carbon::now()->endOfDay());
        $yearPos  = ['cnt' => 0, 'total' => 0.0];
        if (Schema::hasTable('pos_sales')) {
            $row = DB::table('pos_sales')->where('business_id', $business->id)
                ->where('status', Sale::STATUS_COMPLETED)
                ->whereBetween('sold_at', [$yearFrom, Carbon::now()->endOfDay()])
                ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(total), 0) as total')->first();
            $yearPos = ['cnt' => (int) $row->cnt, 'total' => (float) $row->total];
        }
        $yearInv = 0.0;
        if (Schema::hasTable('invoices')) {
            $yearInv = (float) DB::table('invoices')->where('business_id', $business->id)->where('status', 'paid')
                ->whereBetween('issue_date', [$yearFrom->toDateString(), $to])->sum('total');
        }
        $yearTotal = $yearPos['total'] + $yearInv + ($tourYear['total'] ?? 0);

        return [
            'month_total'     => round($monthTotal, 2),
            'month_total_fmt' => $this->fmt($monthTotal),
            'pos' => [
                'total'      => round($posTotal, 2),
                'total_fmt'  => $this->fmt($posTotal),
                'count'      => (int) ($sales['count'] ?? 0),
                'change_pct' => $sales['change_pct'] ?? null,
                'today_fmt'  => $sales['today_total_fmt'] ?? $this->fmt(0),
            ],
            'invoices' => [
                'paid'          => round($invPaid, 2),
                'paid_fmt'      => $this->fmt($invPaid),
                'paid_count'    => $invPaidCount,
                'open'          => round($invOpen, 2),
                'open_fmt'      => $this->fmt($invOpen),
                'open_count'    => $invOpenCount,
                'overdue_count' => $invOverdueCount,
            ],
            'tours' => $tourMonth,
            'quotations' => [
                'open_fmt'      => $this->fmt($quoOpen),
                'open_count'    => $quoOpenCount,
                'win_rate'      => $winRate,
                'win_rate_days' => self::WIN_RATE_DAYS,
            ],
            'credits' => [
                'owed'     => round($credit, 2),
                'owed_fmt' => $this->fmt($credit),
                'count'    => $creditCount,
            ],
            'year' => [
                'pos_total'     => round($yearPos['total'], 2),
                'pos_count'     => $yearPos['cnt'],
                'invoices_paid' => round($yearInv, 2),
                'tours'         => $tourYear,
                'total'         => round($yearTotal, 2),
                'total_fmt'     => $this->fmt($yearTotal),
                // Months so far, the current one counted in full (same rule as the month view)
                'months'        => (int) Carbon::now()->month,
            ],
            'to_collect'     => round($invOpen + $credit, 2),
            'to_collect_fmt' => $this->fmt($invOpen + $credit),
        ];
    }

    /** @param array{day: string, month: string, year: string} $types */
    private function monthlyEquiv(float $cost, string $type, array $types): float
    {
        return match ($type) {
            $types['day']  => $cost * 30.0,
            $types['year'] => $cost / 12.0,
            default        => $cost,
        };
    }

    private function fmt(float $value): string
    {
        return number_format($value, 2, '.', ',');
    }
}
