<?php

namespace Modules\Account\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Modules\Account\Models\Loan;
use Modules\Business\Models\Business;

class LoanService
{
    public function listForBusiness(?Business $business): Collection
    {
        if (! $business) {
            return new Collection([]);
        }

        return Loan::with([
            'bank',
            'deductAccount.bank',
            'deductAccount.bankType',
            'ledgerTransactions.deductAccount.bank',
            'ledgerTransactions.deductAccount.bankType',
        ])
            ->where('business_id', $business->id)
            ->latest()
            ->get();
    }

    public function create(User $user, Business $business, array $data): Loan
    {
        $data['user_id'] = $user->id;
        $data['business_id'] = $business->id;

        $loan = Loan::create($data);

        try {
            app(\Modules\AutomationEditor\Services\AutomationRunnerService::class)->dispatch('loan.created', $business, [
                'event' => 'loan.created',
                'loan'  => [
                    'id'               => $loan->id,
                    'name'             => $loan->name,
                    'borrowed_amount'  => (float) $loan->borrowed_amount,
                    'interest_rate'    => (float) $loan->interest_rate,
                    'recurring_type'   => $loan->recurring_type,
                    'created_at'       => $loan->created_at?->toIso8601String(),
                ],
            ]);
        } catch (\Throwable) {}

        return $loan;
    }

    /** Load loan with relations only if owned by user (scoped to businesses they belong to). */
    public function loanForUser(User $user, Loan $loan): ?Loan
    {
        $businessIds = $user->businesses()->pluck('id')->all();
        if ($loan->user_id !== $user->id || ! in_array($loan->business_id, $businessIds, true)) {
            return null;
        }

        return Loan::query()
            ->whereKey($loan->getKey())
            ->with([
                'bank',
                'deductAccount.bank',
                'deductAccount.bankType',
                'ledgerTransactions.deductAccount.bank',
                'ledgerTransactions.deductAccount.bankType',
            ])
            ->first();
    }

    public function deleteForUser(User $user, Loan $loan): bool
    {
        $businessIds = $user->businesses()->pluck('id')->all();
        if ($loan->user_id !== $user->id || ! in_array($loan->business_id, $businessIds, true)) {
            return false;
        }

        $loan->delete();

        return true;
    }

    /**
     * True when an instalment due before $asOf (today by default) has no payment and
     * no "already paid" mark. Reads the same schedule as the loan detail screen and
     * the nightly deduction ({@see LoanOverviewTooltipService}), so every screen agrees:
     * an instalment due today is outstanding, not overdue, until the day has passed.
     */
    public function loanHasOverduePayments(Loan $loan, ?Carbon $asOf = null): bool
    {
        if (! $loan->first_installment_due_date instanceof Carbon) {
            return false;
        }

        return app(LoanOverviewTooltipService::class)
            ->installmentScheduleWithPaymentStatus($loan, $asOf)
            ->contains(fn (array $row) => $row['past_due_unpaid']);
    }

    /** @return array<int, bool> */
    public function loanOverdueMapForBusiness(Business $business): array
    {
        $map = [];
        $loans = Loan::query()
            ->where('business_id', $business->id)
            ->with(['ledgerTransactions', 'externalInstallmentMarks'])
            ->get();

        foreach ($loans as $loan) {
            $map[(int) $loan->id] = $this->loanHasOverduePayments($loan);
        }

        return $map;
    }

    public function businessHasOverdueLoanPayments(Business $business): bool
    {
        return in_array(true, $this->loanOverdueMapForBusiness($business), true);
    }
}
