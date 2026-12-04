<?php

namespace Modules\Business\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Modules\Business\Models\BusinessPublicPage;
use Modules\Business\Services\BusinessPublicPageService;

/** Public, unauthenticated business profile page: /{slug}. */
class PublicPageController extends Controller
{
    public function __construct(private readonly BusinessPublicPageService $pages) {}

    public function show(Request $request, string $slug): View
    {
        $page = BusinessPublicPage::where('slug', $slug)->where('is_published', true)->with('business')->firstOrFail();

        // Rough visit counter: one count per browser session.
        $key = 'bpp_viewed_' . $page->id;
        if (! $request->session()->has($key)) {
            $request->session()->put($key, true);
            $page->increment('view_count');
        }

        return view('business::public-page', $this->pages->publicData($page) + ['isPreview' => false]);
    }

    /** Signed preview from the desktop editor - works while the page is still unpublished. */
    public function preview(string $slug): View
    {
        $page = BusinessPublicPage::where('slug', $slug)->with('business')->firstOrFail();

        return view('business::public-page', $this->pages->publicData($page) + ['isPreview' => true]);
    }
}
