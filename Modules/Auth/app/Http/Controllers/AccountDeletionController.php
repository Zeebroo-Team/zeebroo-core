<?php

namespace Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Auth\Services\AccountDeletionService;

/**
 * Public /account-deletion page - the "delete account" web link Google Play asks for.
 * Anyone can read it; signed-in users confirm by typing their email address.
 */
class AccountDeletionController extends Controller
{
    public function __construct(private readonly AccountDeletionService $deletion) {}

    public function show(Request $request): View
    {
        $user = $request->user();

        if (! $user) {
            // "Sign in to continue" comes back here after login.
            $request->session()->put('url.intended', route('account-deletion'));
        }

        return view('auth::account-deletion', [
            'user' => $user,
            'blockedReason' => $user ? $this->deletion->cannotRequestReason($user) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'confirm_email' => ['required', 'string'],
        ]);

        if (strcasecmp(trim($validated['confirm_email']), (string) $user->email) !== 0) {
            throw ValidationException::withMessages([
                'confirm_email' => __('That is not the email address of this account.'),
            ]);
        }

        if ($reason = $this->deletion->cannotRequestReason($user)) {
            return back()->withErrors(['confirm_email' => $reason]);
        }

        $this->deletion->request($user);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('account-deletion')->with('account_deleted', true);
    }
}
