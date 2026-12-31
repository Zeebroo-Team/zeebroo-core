<?php

namespace Modules\Hotel\Services;

use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelTour;
use Modules\Hotel\Models\HotelTourCompany;
use Modules\Hotel\Models\HotelTourPayment;
use Modules\Hotel\Models\HotelTourService;

/** The services on the list, their companies, and what the hotel and each company owe each other. */
class HotelTourCompanyService
{
    public function __construct(private readonly HotelPaymentService $payments) {}

    /** The company is typed by name; a new name makes a new company. */
    public function saveService(Business $business, array $data, ?HotelTourService $service = null): HotelTourService
    {
        return DB::transaction(function () use ($business, $data, $service): HotelTourService {
            Business::whereKey($business->id)->lockForUpdate()->first(); // the same new company typed on two PCs
            $company = HotelTourCompany::firstOrCreate(['business_id' => $business->id, 'name' => trim($data['company'])]);
            $service ??= new HotelTourService(['business_id' => $business->id]);
            $service->fill(Arr::except($data, ['company']) + ['company_id' => $company->id])->save();

            return $service->setRelation('company', $company);
        });
    }

    public function deleteCompany(HotelTourCompany $company): void
    {
        DB::transaction(function () use ($company): void {
            Business::whereKey($company->business_id)->lockForUpdate()->first();
            if ($company->services()->exists()) {
                $this->fail('company', 'This provider has services on the list. Delete them or move them to another provider first.');
            }
            if ($company->tours()->exists() || $company->payments()->exists()) {
                $this->fail('company', 'This provider has bookings or payments, so it stays for your records.');
            }
            $company->delete();
        });
    }

    /**
     * Only what is done counts. On the room bill the hotel took the whole price and owes the company
     * the rest; paid to the company, the company owes the commission.
     *
     * @return array<int, array{to_pay: float, to_get: float, paid: float, received: float, balance: float}>
     *         by company id; balance above zero: the hotel owes the company, below zero: the company owes the hotel
     */
    public function balances(Business $business, ?int $companyId = null): array
    {
        $only = fn ($q) => $q->where('business_id', $business->id)->when($companyId, fn ($w) => $w->where('company_id', $companyId))->groupBy('company_id');
        $tours = $only(HotelTour::query()->where('status', 'done'))
            ->selectRaw("company_id, SUM(CASE WHEN pay_by = 'room' THEN price - commission ELSE 0 END) as to_pay, SUM(CASE WHEN pay_by = 'direct' THEN commission ELSE 0 END) as to_get")
            ->toBase()->get()->keyBy('company_id');
        $payments = $only(HotelTourPayment::query())
            ->selectRaw('company_id, SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END) as paid, SUM(CASE WHEN amount < 0 THEN -amount ELSE 0 END) as received')
            ->toBase()->get()->keyBy('company_id');

        $balances = [];
        foreach ($tours->keys()->merge($payments->keys())->unique() as $id) {
            $b = [
                'to_pay'   => round((float) ($tours[$id]->to_pay ?? 0), 2),
                'to_get'   => round((float) ($tours[$id]->to_get ?? 0), 2),
                'paid'     => round((float) ($payments[$id]->paid ?? 0), 2),
                'received' => round((float) ($payments[$id]->received ?? 0), 2),
            ];
            $balances[(int) $id] = $b + ['balance' => round($b['to_pay'] - $b['to_get'] - $b['paid'] + $b['received'], 2)];
        }

        return $balances;
    }

    /** @param array{direction: string, amount: float|string, method: string, note?: ?string, balance: float|string} $data balance: what the user saw */
    public function pay(Business $business, int $companyId, array $data, User $user, ?string $by): void
    {
        DB::transaction(function () use ($business, $companyId, $data, $user, $by): void {
            Business::whereKey($business->id)->lockForUpdate()->first();
            $company = HotelTourCompany::where('business_id', $business->id)->findOrFail($companyId);
            $balance = $this->balances($business, $companyId)[$companyId]['balance'] ?? 0.0;
            if (abs($balance - (float) $data['balance']) >= 0.01) {
                $this->fail('balance', 'The balance changed while this window was open, maybe because this payment was saved already. Check it first.');
            }
            $amount = round((float) $data['amount'], 2);
            $payment = HotelTourPayment::create([
                'business_id' => $business->id, 'company_id' => $companyId, 'amount' => $data['direction'] === 'paid' ? $amount : -$amount,
                'method' => $data['method'], 'note' => $data['note'] ?? null, 'user_name' => $by, 'paid_at' => now(),
            ]);
            $this->payments->moveAccount($business, $user, $payment, -(float) $payment->amount, ['tour_company' => $company->name], 'hotel_tour_company', 'hotel_tour_company');
        });
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
