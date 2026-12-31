<?php

namespace Modules\Pos\Services;

use Modules\Business\Models\Business;
use Modules\Pos\Models\PosCashOpening;
use Modules\Pos\Models\PosCashWithdrawal;
use Modules\Pos\Models\Sale;

class PosCashDrawerService
{
    public function todayStatus(Business $business, ?string $date = null): array
    {
        $date = $date ?: now()->toDateString();

        $opening = PosCashOpening::where('business_id', $business->id)
            ->whereDate('register_date', $date)
            ->first();

        // A repair job's advance was counted in the drawer the day it was taken,
        // so its hand-over sale only adds the balance paid that day.
        $cashSales = (float) Sale::where('business_id', $business->id)
            ->where('payment_method', Sale::PAYMENT_CASH)
            ->where('status', Sale::STATUS_COMPLETED)
            ->whereDate('sold_at', $date)
            ->sum(\Illuminate\Support\Facades\DB::raw('total - job_advance_amount'));

        // Cash advances taken for repair jobs, less any advance handed back in cash.
        $jobCash   = app(\Modules\Service\Services\JobOrderService::class)->cashForDate($business, $date);
        // The same for hotel guests: payments count on their own day, the check-out sale adds nothing
        $hotelCash = \Modules\Hotel\Services\HotelPaymentService::cashForDate($business, $date);
        $cashSales = round($cashSales + $jobCash + $hotelCash, 2);

        $withdrawals = PosCashWithdrawal::where('business_id', $business->id)
            ->whereDate('register_date', $date)
            ->orderBy('created_at')
            ->get();

        $totalWithdrawals = (float) $withdrawals->sum('amount');
        $openingFloat     = $opening ? (float) $opening->opening_float : null;

        $balance = $openingFloat !== null
            ? round($openingFloat + $cashSales - $totalWithdrawals, 2)
            : null;

        return [
            'date'              => $date,
            'is_opened'         => $opening !== null,
            'opening_float'     => $openingFloat,
            'cash_sales'        => round($cashSales, 2),
            'job_cash'          => $jobCash,
            'hotel_cash'        => $hotelCash,
            // USD and EUR notes from hotel guests: not in cash_sales or balance, counted on their own
            'foreign_cash'      => \Modules\Hotel\Services\HotelPaymentService::foreignCashForDate($business, $date),
            // Own cash given as change for those notes: taken off cash_sales already
            'foreign_change'    => \Modules\Hotel\Services\HotelPaymentService::changeForDate($business, $date),
            // Already inside cash_sales; null when there is nothing to show on its own line
            'tour_cash'         => app(\Modules\Hotel\Services\HotelTourMoneyService::class)->cash($business, $date),
            'total_withdrawals' => round($totalWithdrawals, 2),
            'balance'           => $balance,
            'withdrawals'       => $withdrawals->map(fn ($w) => [
                'id'     => $w->id,
                'amount' => (float) $w->amount,
                'note'   => $w->note,
                'time'   => $w->created_at->toIso8601String(),
            ])->values()->all(),
        ];
    }

    // $date: the register day (Y-m-d) — today unless replayed from the desktop's offline queue.
    public function setOpening(Business $business, float $amount, ?int $userId = null, ?string $date = null): PosCashOpening
    {
        $date = $date ?: now()->toDateString();
        $existing = PosCashOpening::where('business_id', $business->id)
            ->whereDate('register_date', $date)
            ->first();

        if ($existing) {
            $existing->update(['opening_float' => max(0, $amount), 'user_id' => $userId]);
            return $existing->fresh();
        }

        return PosCashOpening::create([
            'business_id'   => $business->id,
            'register_date' => $date,
            'opening_float' => max(0, $amount),
            'user_id'       => $userId,
        ]);
    }

    public function addWithdrawal(Business $business, float $amount, ?string $note, ?int $userId = null, ?string $date = null): PosCashWithdrawal
    {
        $withdrawal = PosCashWithdrawal::create([
            'business_id'   => $business->id,
            'register_date' => $date ?: now()->toDateString(),
            'amount'        => max(0, $amount),
            'note'          => $note ? trim(substr($note, 0, 255)) : null,
            'user_id'       => $userId,
        ]);

        try {
            app(\Modules\AutomationEditor\Services\AutomationRunnerService::class)->dispatch('eod.withdraw', $business, [
                'event'      => 'eod.withdraw',
                'withdrawal' => [
                    'id'     => $withdrawal->id,
                    'amount' => (float) $withdrawal->amount,
                    'note'   => $withdrawal->note,
                    'date'   => $withdrawal->register_date,
                    'time'   => $withdrawal->created_at?->toIso8601String(),
                ],
            ]);
        } catch (\Throwable) {}

        return $withdrawal;
    }
}
