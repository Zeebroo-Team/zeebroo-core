<?php

namespace Modules\Hotel\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;

/** Shared by the hotel endpoints: the business of the request, with the staff permission checked. */
abstract class HotelApiController extends Controller
{
    use ResolvesPosBusinessForApi;

    /** Rows per page the app can ask for (electron_app/renderer/js/hotel-pager.js). */
    protected const PAGE_SIZES = [20, 50, 100];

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

    /** The hotel's own date, sent by the app: the server runs on UTC, so the two can be a day apart. */
    protected function today(Request $request): string
    {
        $server = CarbonImmutable::today();
        $sent = (string) $request->input('today');

        return in_array($sent, [$server->subDay()->format('Y-m-d'), $server->addDay()->format('Y-m-d')], true) ? $sent : $server->format('Y-m-d');
    }

    /** Null: an older app, which does not know about pages. */
    protected function perPage(Request $request): ?int
    {
        $size = $request->validate(['per_page' => ['nullable', 'integer', Rule::in(self::PAGE_SIZES)]])['per_page'] ?? null;

        return $size === null ? null : (int) $size;
    }

    /** One page of a list. When the last page became empty, the app gets the page before it. */
    protected function pageOf(Builder|Relation $query, Request $request): LengthAwarePaginator
    {
        $size = $this->perPage($request);
        $page = $query->paginate($size ?? 50);

        return $size && $page->isEmpty() && $page->currentPage() > 1 ? $query->paginate($size, ['*'], 'page', $page->lastPage()) : $page;
    }

    /** @return array{total: int, current_page: int, last_page: int, per_page: int} */
    protected function pageMeta(LengthAwarePaginator $page): array
    {
        return ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage()];
    }

    /** The name to write down for who did it. */
    protected function by(Request $request): ?string
    {
        $name = $request->user()?->name;

        return $name ? mb_substr($name, 0, 120) : null;
    }

    /** Who takes the money. A till cashier has no user of their own, so it is the owner. */
    protected function user(Request $request, Business $business): User
    {
        $user = $request->user();

        return $user instanceof User ? $user : User::findOrFail($business->user_id);
    }
}
