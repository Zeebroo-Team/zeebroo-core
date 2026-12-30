<?php

namespace Modules\Hotel\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Business\Models\Business;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;

/** Shared by the hotel endpoints: the business of the request, with the staff permission checked. */
abstract class HotelApiController extends Controller
{
    use ResolvesPosBusinessForApi;

    protected function business(Request $request, string $permission = 'hotel_rooms'): Business
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, $permission);

        return $business;
    }
}
