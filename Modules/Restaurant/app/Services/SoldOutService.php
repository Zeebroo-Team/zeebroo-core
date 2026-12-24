<?php

namespace Modules\Restaurant\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\Business\Models\Business;
use Modules\Restaurant\Models\MenuItem;

/** Dishes that ran out: they stay on the POS, marked, until they are back. */
class SoldOutService
{
    /** @return Collection<int, array{id: int, until: ?string}> what is sold out right now */
    public function current(Business $business): Collection
    {
        return MenuItem::where('business_id', $business->id)->soldOut()->orderBy('id')->get()
            ->map(fn (MenuItem $i) => ['id' => (int) $i->id, 'until' => $i->sold_out_until?->toIso8601String()]);
    }

    /** Every dish that can be sold, for the Sold out window. */
    public function dishes(Business $business): Collection
    {
        return MenuItem::where('business_id', $business->id)->where('is_available', true)
            ->with('category')->orderBy('name')->get()
            ->map(fn (MenuItem $i) => ['id' => (int) $i->id, 'name' => $i->name, 'category' => $i->category?->name]);
    }

    /** @param ?string $until when it comes back by itself; null = when someone puts it back */
    public function set(MenuItem $item, bool $soldOut, ?string $until = null): void
    {
        $item->update([
            'sold_out_at'    => $soldOut ? now() : null,
            // The till sends its own clock time with an offset: keep it on the server's clock
            'sold_out_until' => $soldOut && $until ? Carbon::parse($until)->setTimezone(config('app.timezone')) : null,
        ]);

        if ($soldOut) {
            \Modules\Developers\Support\BusinessEvent::fireFor('restaurant.item.sold_out', (int) $item->business_id, [
                'menu_item' => [
                    'id'    => $item->id,
                    'name'  => $item->name,
                    'until' => $item->sold_out_until?->toIso8601String(),
                ],
            ]);
        }
    }
}
