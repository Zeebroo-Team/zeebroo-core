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
     * Warn before a payment takes the account below zero. Call on a row already
     * selected with {@see lockForUpdate()}, before {@see applyBalanceDeduction()}.
     *
     * Balances are typed in by hand and many live shops do not keep them up to date,
     * so this never blocks for good, and only callers that ask for it are checked:
     * the desktop app sends `confirm_overdraft=1`, gets a 422 with an
     * `insufficient_balance` error, asks "Pay anyway?", and sends the payment again
     * with `allow_overdraft=1`. Older desktop builds, the web pages, scheduled jobs and
     * every other caller do not send the flag and work exactly as before.
     */
    public function assertCanDeduct(Account $lockedAccount, float $amount, string $field = 'deduct_account_id'): void
    {
        if ($this->hasBalanceFor($lockedAccount, $amount)) {
            return;
        }

        $request = request();
        if (! $request || ! $request->boolean('confirm_overdraft') || $request->boolean('allow_overdraft')) {
            return;
        }

        throw ValidationException::withMessages([
            'insufficient_balance' => __('Insufficient balance on :account (:have available; :need required).', [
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
