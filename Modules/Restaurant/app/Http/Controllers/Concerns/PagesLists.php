<?php

namespace Modules\Restaurant\Http\Controllers\Concerns;

use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Lists shown a page at a time. Older apps send no per_page and keep the page size they always had. */
trait PagesLists
{
    /** Null: an older app. */
    protected function sentPageSize(Request $request): ?int
    {
        $size = $request->validate(['per_page' => ['nullable', 'integer', Rule::in([20, 50, 100])]])['per_page'] ?? null;

        return $size === null ? null : (int) $size;
    }

    /**
     * One page of a list. When the last page became empty, the app gets the page before it.
     *
     * @param  Closure(int, ?int): LengthAwarePaginator  $load  page size, and the page (null: the one in the request)
     */
    protected function pageOf(Request $request, int $default, Closure $load): LengthAwarePaginator
    {
        $size = $this->sentPageSize($request);
        $page = $load($size ?? $default, null);

        return $size && $page->isEmpty() && $page->currentPage() > 1 ? $load($size, $page->lastPage()) : $page;
    }

    /** @return array{current_page: int, last_page: int, total: int, per_page: int} */
    protected function pageMeta(LengthAwarePaginator $page): array
    {
        return [
            'current_page' => $page->currentPage(),
            'last_page'    => $page->lastPage(),
            'total'        => $page->total(),
            'per_page'     => $page->perPage(),
        ];
    }
}
