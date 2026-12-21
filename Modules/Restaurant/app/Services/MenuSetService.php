<?php

namespace Modules\Restaurant\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Restaurant\Models\Menu;
use Modules\Restaurant\Models\MenuItem;

/** Menus such as Breakfast, Lunch or Delivery: the dishes on each, when it runs and its prices. */
class MenuSetService
{
    /** In list order: when two running menus share a dish, the first one sets its price. */
    public function forBusiness(Business $business): Collection
    {
        return Menu::where('business_id', $business->id)
            ->with('items')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /** @param array $data validated, with items: [{id, price}] in menu order */
    public function create(Business $business, array $data): Menu
    {
        return DB::transaction(function () use ($business, $data) {
            $menu = Menu::create([
                'business_id' => $business->id,
                'sort_order'  => (int) Menu::where('business_id', $business->id)->max('sort_order') + 1,
            ] + $this->attributes($data));
            $this->syncItems($menu, $data['items']);

            return $menu;
        });
    }

    public function update(Menu $menu, array $data): void
    {
        DB::transaction(function () use ($menu, $data) {
            $menu->update($this->attributes($data));
            $this->syncItems($menu, $data['items']);
            // The tills reload when updated_at moves; a change to the dishes alone doesn't move it.
            $menu->touch();
        });
    }

    public function setActive(Menu $menu, bool $active): void
    {
        $menu->update(['is_active' => $active]);
    }

    /** The copy starts switched off, so it never runs next to the original by accident. */
    public function duplicate(Menu $menu): Menu
    {
        return DB::transaction(function () use ($menu) {
            $copy = $menu->replicate();
            $copy->name       = mb_substr($menu->name, 0, 250) . ' copy';
            $copy->is_active  = false;
            $copy->sort_order = (int) Menu::where('business_id', $menu->business_id)->max('sort_order') + 1;
            $copy->save();

            $sync = [];
            foreach ($menu->items as $item) {
                $sync[$item->id] = ['price' => $item->pivot->price, 'sort_order' => $item->pivot->sort_order];
            }
            $copy->items()->sync($sync);

            return $copy;
        });
    }

    public function delete(Menu $menu): void
    {
        $menu->delete();
    }

    /** @param list<int> $ids */
    public function reorder(Business $business, array $ids): void
    {
        DB::transaction(function () use ($business, $ids) {
            foreach (array_values($ids) as $i => $id) {
                Menu::where('business_id', $business->id)->whereKey($id)->update(['sort_order' => $i + 1]);
            }
        });
    }

    /**
     * What a dish costs on a menu, before options.
     *
     * The hours and the on/off switch are not checked: staff may pick a menu by
     * hand, and an order taken offline can arrive after the menu has ended.
     */
    public function priceFor(int $businessId, int $menuId, int $menuItemId, string $orderType, string $itemName): float
    {
        $menu = Menu::where('business_id', $businessId)->find($menuId);
        $item = $menu?->items()->where('restaurant_menu_items.id', $menuItemId)->first();

        if (! $item) {
            throw ValidationException::withMessages([
                'items' => "{$itemName} is no longer on this menu. Press Refresh, then add it again.",
            ]);
        }
        if (! in_array($orderType, $menu->order_types ?? [], true)) {
            throw ValidationException::withMessages([
                'items' => "The {$menu->name} menu is not used for this type of order. Remove {$itemName} and add it again.",
            ]);
        }

        return (float) ($item->pivot->price ?? $item->price);
    }

    private function attributes(array $data): array
    {
        $days = array_values(array_unique(array_map('intval', $data['days'] ?? [])));
        sort($days);

        return [
            'name'        => trim($data['name']),
            'description' => $data['description'] ?? null,
            'is_active'   => (bool) ($data['is_active'] ?? true),
            'days'        => $days === [] || count($days) === 7 ? null : $days,
            'start_time'  => $data['start_time'] ?? null,
            'end_time'    => $data['end_time'] ?? null,
            'order_types' => array_values(array_intersect(Menu::ORDER_TYPES, $data['order_types'])),
        ];
    }

    /** @param list<array{id: int, price?: float|null}> $items */
    private function syncItems(Menu $menu, array $items): void
    {
        $sync = [];
        foreach (array_values($items) as $i => $row) {
            $sync[(int) $row['id']] = [
                'price'      => isset($row['price']) ? round((float) $row['price'], 2) : null,
                'sort_order' => $i,
            ];
        }

        $known = MenuItem::where('business_id', $menu->business_id)->whereIn('id', array_keys($sync))->count();
        if ($known !== count($sync)) {
            throw ValidationException::withMessages([
                'items' => 'Some items were deleted from Menu Items. Close this window and open the menu again.',
            ]);
        }

        $menu->items()->sync($sync);
    }
}
