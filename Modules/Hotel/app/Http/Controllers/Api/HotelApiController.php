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

    /** Any one of the permissions is enough; without a list it is hotel_rooms. */
    protected function business(Request $request, string ...$permissions): Business
    {
        $business = $this->businessOrAbort($request);
        $permissions = $permissions ?: ['hotel_rooms'];
        $member = $this->resolveMember($request, $business); // null: the owner
        $has = array_filter($permissions, fn (string $p) => $member === null || $member->hasPermission($p));
        $this->abortUnlessPerm($request, $business, reset($has) ?: $permissions[0]);

        return $business;
    }
}
