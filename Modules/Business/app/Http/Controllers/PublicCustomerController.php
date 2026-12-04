<?php

namespace Modules\Business\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\BusinessPageComplaint;
use Modules\Business\Models\BusinessPageComplaintMessage;
use Modules\Business\Models\BusinessPublicPage;
use Modules\Business\Services\BusinessPageCustomerService;
use Modules\Pos\Models\Customer;

/**
 * Customer accounts on the public business page (/{slug}/account/...): sign up,
 * sign in / out, profile, password and complaints. Every action returns to the
 * page with the account window open (#account) on the right tab.
 */
class PublicCustomerController extends Controller
{
    public function __construct(private readonly BusinessPageCustomerService $customers) {}

    /** The published page, 404 when it is not live or customer accounts are off. */
    private function page(string $slug): BusinessPublicPage
    {
        $page = BusinessPublicPage::where('slug', $slug)->where('is_published', true)->firstOrFail();
        abort_unless($page->customer_accounts, 404);

        return $page;
    }

    private function back(BusinessPublicPage $page, string $tab, ?string $ok = null, string $anchor = 'account'): RedirectResponse
    {
        $res = redirect()->to(route('business.public-page', ['slug' => $page->slug]) . '#' . $anchor)->with('acct_tab', $tab);

        return $ok ? $res->with('acct_ok', $ok) : $res;
    }

    /** Validation errors go back to the page (the browser keeps the #account window open). */
    private function failed(BusinessPublicPage $page, string $tab, array $errors, array $except = []): RedirectResponse
    {
        return $this->back($page, $tab)->withErrors($errors, 'acct')->withInput(request()->except(['password', 'password_confirmation', 'current_password', ...$except]));
    }

    private function check(Request $request, array $rules, array $messages = []): array
    {
        return Validator::make($request->all(), $rules, $messages + [
            'phone.regex'        => 'Enter a valid phone number.',
            'password.min'       => 'The password must be at least ' . BusinessPageCustomerService::PASSWORD_MIN . ' characters.',
            'password.confirmed' => 'The new passwords do not match.',
        ])->validate();
    }

    private function signedIn(Request $request, BusinessPublicPage $page): ?Customer
    {
        return $this->customers->current($request, $page);
    }

    private const PHONE = ['required', 'string', 'max:40', 'regex:/^\+?[\d\s()\-]{7,}$/'];

    public function register(Request $request, string $slug): RedirectResponse
    {
        $page = $this->page($slug);

        try {
            $data = $this->check($request, [
                'name'     => 'required|string|max:120',
                'phone'    => self::PHONE,
                'password' => 'required|string|min:' . BusinessPageCustomerService::PASSWORD_MIN . '|max:255',
            ]);
            $customer = $this->customers->register($page, $data['name'], $data['phone'], $data['password']);
        } catch (ValidationException $e) {
            return $this->failed($page, 'register', $e->errors());
        }

        $this->customers->signIn($request, $page, $customer);

        return $this->back($page, 'profile', 'Welcome, ' . $customer->name . '! Your account is ready.');
    }

    public function login(Request $request, string $slug): RedirectResponse
    {
        $page = $this->page($slug);

        try {
            $data = $this->check($request, [
                'phone'    => self::PHONE,
                'password' => 'required|string|max:255',
            ]);
        } catch (ValidationException $e) {
            return $this->failed($page, 'login', $e->errors());
        }

        $customer = $this->customers->attempt($page, $data['phone'], $data['password']);
        if (! $customer) {
            return $this->failed($page, 'login', ['phone' => ['The phone number or password is not correct.']]);
        }

        $this->customers->signIn($request, $page, $customer);

        return $this->back($page, 'profile', 'Welcome back, ' . $customer->name . '!');
    }

    public function logout(Request $request, string $slug): RedirectResponse
    {
        $page = $this->page($slug);
        $this->customers->signOut($request, $page);

        return redirect()->route('business.public-page', ['slug' => $page->slug]);
    }

    public function profile(Request $request, string $slug): RedirectResponse
    {
        $page = $this->page($slug);
        if (! $customer = $this->signedIn($request, $page)) {
            return $this->back($page, 'login');
        }

        try {
            $data = $this->check($request, [
                'name'  => 'required|string|max:120',
                'phone' => self::PHONE,
            ]);
            $this->customers->updateProfile($page, $customer, $data['name'], $data['phone']);
        } catch (ValidationException $e) {
            return $this->failed($page, 'profile', $e->errors());
        }

        return $this->back($page, 'profile', 'Your details are saved.');
    }

    public function password(Request $request, string $slug): RedirectResponse
    {
        $page = $this->page($slug);
        if (! $customer = $this->signedIn($request, $page)) {
            return $this->back($page, 'login');
        }

        try {
            $data = $this->check($request, [
                'current_password' => 'required|string|max:255',
                'password'         => 'required|string|min:' . BusinessPageCustomerService::PASSWORD_MIN . '|max:255|confirmed',
            ], ['password.required' => 'Enter a new password.']);
            $this->customers->changePassword($customer, $data['current_password'], $data['password']);
        } catch (ValidationException $e) {
            return $this->failed($page, 'password', $e->errors());
        }

        return $this->back($page, 'password', 'Your password is changed.');
    }

    public function complaint(Request $request, string $slug): RedirectResponse
    {
        $page = $this->page($slug);
        if (! $customer = $this->signedIn($request, $page)) {
            return $this->back($page, 'login');
        }

        try {
            $data = $this->check($request, [
                'subject' => 'required|string|max:' . BusinessPageComplaint::SUBJECT_MAX,
                'message' => 'required|string|max:' . BusinessPageComplaint::MESSAGE_MAX,
            ], [
                'subject.required' => 'Add a short subject.',
                'message.required' => 'Tell us what went wrong.',
            ]);
        } catch (ValidationException $e) {
            return $this->failed($page, 'complaints', $e->errors());
        }

        $this->customers->submitComplaint($page, $customer, $data['subject'], $data['message']);

        return $this->back($page, 'complaints', 'Thank you. We got your complaint and will look into it.');
    }

    /** The conversation of one of the customer's complaints, as JSON (the chat polls this for new messages). */
    public function messages(Request $request, string $slug, int $complaint): JsonResponse
    {
        $page = $this->page($slug);
        abort_unless($customer = $this->signedIn($request, $page), 401);

        $row      = $this->customers->customerComplaint($customer, $complaint);
        $messages = $this->customers->thread($row, max(0, (int) $request->query('after', 0)));
        $this->customers->markRead($row, BusinessPageComplaintMessage::FROM_CUSTOMER);

        return response()->json(['data' => $messages, 'status' => $row->status, 'status_label' => $row->statusLabel()]);
    }

    /** The customer writes in the conversation. JSON for the chat; a plain form post comes back to the page. */
    public function sendMessage(Request $request, string $slug, int $complaint): JsonResponse|RedirectResponse
    {
        $page = $this->page($slug);
        if (! $customer = $this->signedIn($request, $page)) {
            return $request->expectsJson() ? response()->json(['message' => 'Please sign in again.'], 401) : $this->back($page, 'login');
        }
        $row = $this->customers->customerComplaint($customer, $complaint);

        $v = Validator::make($request->all(), ['body' => 'required|string|max:' . BusinessPageComplaintMessage::BODY_MAX], ['body.required' => 'Write a message first.']);
        if ($v->fails()) {
            return $request->expectsJson() ? response()->json(['message' => $v->errors()->first('body'), 'errors' => $v->errors()], 422) : $this->failed($page, 'complaints', $v->errors()->toArray());
        }

        $message = $this->customers->addMessage($row, BusinessPageComplaintMessage::FROM_CUSTOMER, $v->validated()['body']);

        return $request->expectsJson()
            ? response()->json(['data' => $this->customers->fmtMessage($message), 'status' => $row->status, 'status_label' => $row->statusLabel()], 201)
            : $this->back($page, 'complaints');
    }
}
