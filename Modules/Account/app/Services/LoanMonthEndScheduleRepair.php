<?php

namespace Modules\Account\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Account\Models\Loan;

/**
 * One-off repair for loans first due on the 29th, 30th or 31st (and yearly loans first
 * due on 29 Feb). Their schedule used to step one month at a time with overflow
 * (31 Jan, 3 Mar, 3 Apr...). It is now counted from the first due date and clamped to
 * the month end (31 Jan, 28 Feb, 31 Mar...), see LoanOverviewTooltipService::loanDueDate().
 *
 * Payments and "already paid" marks saved on an old date move to the new date of the
 * same instalment, so a paid instalment stays paid. Rows on any other date are left alone.
 * Run by migration 2026_12_24_120000; reverse() undoes it.
 */
class LoanMonthEndScheduleRepair
{
    /** More instalments than any loan has: 100 years of monthly payments. */
    private const MAX_PERIODS = 1200;

    /** @return array{loans:int, payments_moved:int, marks_moved:int} */
    public function run(): array
    {
        return $this->apply(false);
    }

    /** @return array{loans:int, payments_moved:int, marks_moved:int} */
    public function reverse(): array
    {
        return $this->apply(true);
    }

    /** @return array{loans:int, payments_moved:int, marks_moved:int} */
    private function apply(bool $undo): array
    {
        $out = ['loans' => 0, 'payments_moved' => 0, 'marks_moved' => 0];
        if (! Schema::hasTable('loans')) {
            return $out;
        }

        $hasLedger = Schema::hasTable('ledger_transactions');
        $hasMarks  = Schema::hasTable('loan_external_installment_marks');

        $loans = DB::table('loans')
            ->whereNotNull('first_installment_due_date')
            ->get(['id', 'first_installment_due_date', 'recurring_type']);

        foreach ($loans as $loan) {
            $map = $this->dateMap(Carbon::parse($loan->first_installment_due_date), (string) $loan->recurring_type);
            if ($map === []) {
                continue;
            }
            if ($undo) {
                $map = array_flip($map);
            }

            $touched = false;
            foreach ($map as $from => $to) {
                if ($hasLedger) {
                    $n = DB::table('ledger_transactions')
                        ->where('transactionable_type', Loan::class)
                        ->where('transactionable_id', $loan->id)
                        ->whereDate('occurrence_date', $from)
                        ->update(['occurrence_date' => $to]);
                    $out['payments_moved'] += $n;
                    $touched = $touched || $n > 0;
                }
                if ($hasMarks) {
                    // A mark already on the target date wins; drop the duplicate (unique loan_id + due_date)
                    $clash = DB::table('loan_external_installment_marks')
                        ->where('loan_id', $loan->id)->whereDate('due_date', $to)->exists();
                    $q = DB::table('loan_external_installment_marks')
                        ->where('loan_id', $loan->id)->whereDate('due_date', $from);
                    $n = $clash ? 0 : $q->update(['due_date' => $to]);
                    if ($clash) {
                        $q->delete();
                    }
                    $out['marks_moved'] += $n;
                    $touched = $touched || $n > 0;
                }
            }
            if ($touched) {
                $out['loans']++;
            }
        }

        return $out;
    }

    /**
     * Old date => new date for each instalment whose date changes. Empty for loans whose
     * dates never overflowed (first due on the 1st to 28th, or daily loans).
     *
     * @return array<string, string>
     */
    private function dateMap(Carbon $first, string $recur): array
    {
        $first = $first->copy()->startOfDay();
        $yearly = $recur === Loan::RECURRING_PER_YEAR;
        if ($recur === Loan::RECURRING_PER_DAY
            || ($yearly && ! ($first->month === 2 && $first->day === 29))
            || (! $yearly && $first->day < 29)) {
            return [];
        }

        $map = [];
        $old = $first->copy();
        for ($i = 0; $i < self::MAX_PERIODS; $i++) {
            $new = LoanOverviewTooltipService::loanDueDate($first, $i, $recur);
            if ($old->toDateString() !== $new->toDateString()) {
                $map[$old->toDateString()] = $new->toDateString();
            }
            // The old stepping, kept here only to find where payments were saved
            $yearly ? $old->addYear() : $old->addMonth();
        }

        return $map;
    }
}
