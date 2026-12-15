<?php

namespace Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Modules\Auth\Services\UserManagementService;

/**
 * The signed-in admin's own name, sign-in email and password.
 */
class AdminProfileController extends Controller
{
    public function __construct(private readonly UserManagementService $users) {}

    public function show(Request $request): View
    {
        return view('auth::admin.profile', ['user' => $request->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $emailChanged = strcasecmp(trim((string) $request->input('email')), (string) $user->email) !== 0;
        $passwordChanging = filled($request->input('password'));

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'confirmed', Password::min(8)],
            // Changing the sign-in email or password needs the current password.
            'current_password' => [Rule::requiredIf($emailChanged || $passwordChanging), 'nullable', 'current_password'],
        ], [
            'current_password.required' => __('Enter your current password to change your email or password.'),
            'current_password.current_password' => __('Your current password is not correct.'),
        ]);

        $this->users->updateAccount($user, $data);

        if ($passwordChanging) {
            // New session id after a credential change; this browser stays signed in.
            $request->session()->regenerate();
        }

        return redirect()->route('admin.profile')->with('status', $passwordChanging
            ? __('Profile and password updated.')
            : __('Profile updated.'));
    }
}
