<?php

namespace Modules\Hotel\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelTourCompany;
use Modules\Hotel\Models\HotelTourPayment;

/**
 * Tour company money for the screens outside the hotel: Expenses, Finance and the cash drawer.
 * Everything is null while the Hotel feature is off, or when the business has no tour company.
 */
class HotelTourMoneyService
{
    public function __construct(private readonly HotelTourCompanyService $companies) {}

    /**
     * For Home > Expenses.
     *
     * @return array{paid_month: float, to_pay: float, companies: list<array<string, mixed>>, payments: list<array<string, mixed>>}|null
     */
    public function expenses(Business $business, int $limit): ?array
    {
        if (! $this->shown($business)) {
            return null;
        }
        $month = $this->payments($business, true)->whereBetween('paid_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->selectRaw('company_id, SUM(amount) as total')->groupBy('company_id')->pluck('total', 'company_id');
        $balances = $this->companies->balances($business);
        $names = HotelTourCompany::where('business_id', $business->id)->orderBy('name')->pluck('name', 'id');

        $companies = $names->map(fn (string $name, int $id) => [
            'id' => $id, 'name' => $name, 'paid_month' => round((float) ($month[$id] ?? 0), 2),
            // A company that owes the hotel does not lower what the others must get
            'to_pay' => max(0.0, $balances[$id]['balance'] ?? 0.0),
        ])->filter(fn (array $c) => $c['paid_month'] > 0 || $c['to_pay'] > 0)->values();

        return [
            'paid_month' => round((float) $companies->sum('paid_month'), 2),
            'to_pay'     => round((float) $companies->sum('to_pay'), 2),
            'companies'  => $companies->all(),
            'payments'   => $this->payments($business, true)->orderByDesc('paid_at')->orderByDesc('id')->limit($limit)->get()
                ->map(fn (HotelTourPayment $p) => [
                    'id' => 'tour-'.$p->id, 'amount' => (float) $p->amount, 'date' => $p->paid_at->toDateString(),
                    'title' => $names[$p->company_id] ?? 'Service provider', 'method' => HotelBooking::PAY_METHODS[$p->method] ?? $p->method,
                ])->all(),
        ];
    }

    /**
     * Commission the companies paid to the hotel. The commission of a tour on the room bill is not
     * here: it is already inside the check-out sale.
     *
     * @return array{total: float, count: int}|null
     */
    public function commission(Business $business, Carbon $from, Carbon $to): ?array
    {
        if (! $this->shown($business)) {
            return null;
        }
        $row = $this->payments($business, false)->whereBetween('paid_at', [$from, $to])
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(-amount), 0) as total')->toBase()->first();

        return ['total' => round((float) $row->total, 2), 'count' => (int) $row->cnt];
    }

    /** @return array{paid: float, received: float}|null cash only, for the drawer of one day */
    public function cash(Business $business, string $date): ?array
    {
        if (! $this->shown($business)) {
            return null;
        }
        $sum = fn (bool $paid) => round(abs((float) $this->payments($business, $paid)->where('method', 'cash')->whereDate('paid_at', $date)->sum('amount')), 2);

        return ['paid' => $sum(true), 'received' => $sum(false)];
    }

    private function shown(Business $business): bool
    {
        return Schema::hasTable('hotel_tour_payments')
            && HotelTourCompany::where('business_id', $business->id)->exists()
            && $business->hasFeature('hotel_management');
    }

    private function payments(Business $business, bool $paid): Builder
    {
        return HotelTourPayment::query()->where('business_id', $business->id)->where('amount', $paid ? '>' : '<', 0);
    }
}
