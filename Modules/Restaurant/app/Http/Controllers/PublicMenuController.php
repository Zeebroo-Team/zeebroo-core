<?php

namespace Modules\Restaurant\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Modules\Restaurant\Models\MenuDesign;
use Modules\Restaurant\Services\MenuDesignService;

/** Public menu page, opened from the QR code: /menu/{slug}. No sign-in, view only. */
class PublicMenuController extends Controller
{
    public function __invoke(MenuDesignService $designs, string $slug): View
    {
        $row = MenuDesign::where('slug', $slug)->where('is_public', true)->with(['business', 'menu'])->firstOrFail();

        return view('restaurant::public-menu', $designs->publicData($row));
    }
}
