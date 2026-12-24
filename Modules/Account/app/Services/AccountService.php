<?php

namespace Modules\Account\Services;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\Account\Models\Account;
use Modules\Account\Models\Bank;

class AccountService
{
    public function create(User $user, array $data): Account
    {
        $data['user_id'] = $user->id;
        $bank = Bank::find($data['bank_id']);
        $data['bank_name'] = $bank?->name;

        return Account::create($data);
    }

    public function update(Account $account, array $data): Account
    {
        $bank = Bank::find($data['bank_id']);
        $data['bank_name'] = $bank?->name;
        $account->update($data);

        return $account->refresh();
    }

    /** True when the locked account holds at least $amount. */
    public function hasBalanceFor(Account $lockedAccount, float $amount): bool
    {
        return round((float) (string) $lockedAccount->current_balance, 2) + 0.005 >= round($amount, 2);
    }

    /**
     * Refuse a payment that would take the account below zero. Call on a row already
     * selected with {@see lockForUpdate()}, before {@see applyBalanceDeduction()}.
     * Same wording as the payroll check, so every screen reads alike.
     */
    public function assertCanDeduct(Account $lockedAccount, float $amount, string $field = 'deduct_account_id'): void
    {
        if ($this->hasBalanceFor($lockedAccount, $amount)) {
            return;
        }

        throw ValidationException::withMessages([
            $field => __('Insufficient balance on :account (:have available; :need required).', [
                'account' => $lockedAccount->account_name ?: __('this account'),
                'have'    => number_format((float) $lockedAccount->current_balance, 2),
                'need'    => number_format($amount, 2),
            ]),
        ]);
    }

    /**
     * Decrement balance on an {@see Account} row that has already been selected with {@see lockForUpdate()} within the caller's transaction.
     */
    public function applyBalanceDeduction(Account $lockedAccount, float $amount): void
    {
        if ($amount <= 0.0) {
            return;
        }

        $new = round(((float) (string) $lockedAccount->current_balance) - $amount, 2);
        $lockedAccount->update(['current_balance' => $new]);
    }

    /**
     * Increment balance on an {@see Account} row that has already been selected with {@see lockForUpdate()} within the caller's transaction.
     */
    public function applyBalanceAddition(Account $lockedAccount, float $amount): void
    {
        if ($amount <= 0.0) {
            return;
        }

        $new = round(((float) (string) $lockedAccount->current_balance) + $amount, 2);
        $lockedAccount->update(['current_balance' => $new]);
    }
}
