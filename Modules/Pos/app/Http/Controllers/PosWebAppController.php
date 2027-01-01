<?php

namespace Modules\Pos\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Business\Models\Business;
use Modules\Pos\Services\PosWebAppHandoffService;
use Modules\Pos\Services\PosWebAppService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * GET /pos-app/{path?} — the desktop POS app, running in a web browser.
 */
class PosWebAppController extends Controller
{
    public function __construct(
        private PosWebAppService $webApp,
        private PosWebAppHandoffService $handoff,
    ) {}

    /**
     * GET /pos-app/launch — open the POS web app already signed in as the
     * current web-session user, on the business selected in the web navbar.
     */
    public function launch(Request $request): RedirectResponse
    {
        $user = $request->user();
        $business = Business::currentForNavbar($user);

        // No business yet (e.g. a bookmark right after sign-up): the POS app has
        // nothing to open, so send them to the dashboard's onboarding wizard.
        if (! $business instanceof Business) {
            return redirect()->route('dashboard');
        }

        $code =$this->handoff->issue($user, $business?->id, $request->session()->getId());

        return redirect()->to(url('/pos-app').'?handoff='.$code);
    }

    public function show(Request $request, ?string $path = null): Response|BinaryFileResponse
    {
        $file = $this->webApp->resolve($path);
        abort_if($file === null, 404);

        if ($file['html']) {
            $shim = public_path('pos-web/browser-shim.js');
            $shimUrl = asset('pos-web/browser-shim.js').'?v='.(is_file($shim) ? filemtime($shim) : '0');

            return $this->compressed($request, response(
                $this->webApp->renderHtml($file['path'], url('/pos-app'), $shimUrl, url('/api/v1/pos'), route('logout'), csrf_token(), route('login')),
                200,
                ['Content-Type' => $file['mime'], 'Cache-Control' => 'no-cache, must-revalidate'],
            ));
        }

        // The page asks for its scripts and styles as file.js?v=<file time> (see
        // PosWebAppService::versionAssets). That address changes with the file, so
        // the browser may use its copy without asking - a refresh then sends almost
        // no requests. Only for the current version: an older page asking for an old
        // one must not store today's file under it. private: these responses carry cookies.
        if ($request->query('v') === (string) filemtime($file['path'])) {
            return response()->file($file['path'], [
                'Content-Type' => $file['mime'],
                'Cache-Control' => 'max-age=31536000, immutable',
            ])->setPrivate(); // file() makes it public
        }

        // no-cache = the browser keeps its copy but checks with us on every load,
        // so a changed CSS/JS file shows up straight away; an unchanged one is a
        // cheap 304. (A max-age here served stale app.js/ribbon.css after edits.)
        $response = response()->file($file['path'], [
            'Content-Type' => $file['mime'],
            'Cache-Control' => 'no-cache, must-revalidate',
        ]);
        $response->setAutoEtag();
        $response->isNotModified($request);

        return $response;
    }

    /** Gzip the page (1.9 MB becomes about 0.3 MB) when the browser accepts it. */
    private function compressed(Request $request, Response $response): Response
    {
        $response->setVary('Accept-Encoding');

        if (! function_exists('gzencode')
            || filter_var(ini_get('zlib.output_compression'), FILTER_VALIDATE_BOOLEAN)
            || (int) ini_get('zlib.output_compression') > 0
            || ! in_array('gzip', $request->getEncodings(), true)) {
            return $response;
        }

        $gzip = gzencode((string) $response->getContent(), 6);
        if ($gzip !== false) {
            $response->setContent($gzip);
            $response->headers->set('Content-Encoding', 'gzip');
        }

        return $response;
    }
}
