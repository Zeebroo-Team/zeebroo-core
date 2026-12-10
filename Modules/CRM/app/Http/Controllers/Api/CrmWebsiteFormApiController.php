<?php

namespace Modules\CRM\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\CRM\Models\LeadForm;
use Modules\CRM\Services\CrmExternalApiService;
use Modules\CRM\Services\LeadFormService;

/**
 * A business's own website posting its own HTML form into a published CRM form. No API key:
 * the form token is already public (it is in the /f/{token} link) and the form must be
 * published. Accepts JSON (fetch from the page) or a plain form post, which is sent back to
 * the page given in "_redirect" (same site as the page that posted it only).
 */
class CrmWebsiteFormApiController extends Controller
{
    /** Hidden "leave empty" fields; a bot that fills one gets the thank-you but no lead. */
    private const HONEYPOTS = ['_hp', '_gotcha', 'website_url'];

    public function __construct(
        private readonly LeadFormService $forms,
        private readonly CrmExternalApiService $api,
    ) {}

    /** The form's fields and the key to send for each. */
    public function show(string $token): JsonResponse
    {
        $form = $this->publishedOr404($token);

        return response()->json(['success' => true, 'data' => $this->api->presentForm($form) + [
            'submit_button_text' => $form->submit_button_text,
        ]]);
    }

    public function submit(Request $request, string $token): JsonResponse|RedirectResponse
    {
        $form     = $this->publishedOr404($token);
        $redirect = $this->safeRedirect($request);

        foreach (self::HONEYPOTS as $trap) {
            if (filled($request->input($trap))) {
                return $this->done($form, $redirect);
            }
        }

        try {
            $this->api->submitForm($form, $request->except(array_merge(self::HONEYPOTS, ['_redirect'])), 'website');
        } catch (ValidationException $e) {
            if ($redirect !== null) {
                return redirect()->away($this->withQuery($redirect, ['error' => collect($e->errors())->flatten()->first()]));
            }

            return response()->json([
                'success' => false,
                'message' => 'Please check the form and try again.',
                'errors'  => $e->errors(),
            ], 422);
        }

        return $this->done($form, $redirect);
    }

    private function done(LeadForm $form, ?string $redirect): JsonResponse|RedirectResponse
    {
        if ($redirect !== null) {
            return redirect()->away($this->withQuery($redirect, ['submitted' => 1]));
        }

        return response()->json([
            'success' => true,
            'message' => $form->success_message ?: 'Thanks! We will be in touch soon.',
        ], 201);
    }

    private function publishedOr404(string $token): LeadForm
    {
        $form = $this->forms->findPublishedByToken($token);
        if (! $form instanceof LeadForm) {
            abort(response()->json(['success' => false, 'message' => 'This form does not exist or is not published.', 'code' => 'form_not_found'], 404));
        }

        return $form;
    }

    /**
     * "_redirect" is followed only when it is on the same site as the page that posted the form
     * (Origin / Referer), so the endpoint cannot be used to bounce people to another site.
     */
    private function safeRedirect(Request $request): ?string
    {
        $target = (string) $request->input('_redirect', '');
        if ($target === '' || ! filter_var($target, FILTER_VALIDATE_URL) || ! in_array(parse_url($target, PHP_URL_SCHEME), ['http', 'https'], true)) {
            return null;
        }

        $from = $request->headers->get('Origin') ?: $request->headers->get('Referer');
        $fromHost = $from ? parse_url($from, PHP_URL_HOST) : null;

        return $fromHost !== null && strcasecmp($fromHost, (string) parse_url($target, PHP_URL_HOST)) === 0 ? $target : null;
    }

    private function withQuery(string $url, array $params): string
    {
        [$base, $fragment] = array_pad(explode('#', $url, 2), 2, null);

        return $base . (str_contains($base, '?') ? '&' : '?') . http_build_query($params) . ($fragment !== null ? '#' . $fragment : '');
    }
}
