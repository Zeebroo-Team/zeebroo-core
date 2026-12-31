<?php

namespace Modules\Restaurant\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Modules\Business\Models\Business;

/** A named set of dishes, such as Breakfast or Delivery, with its own hours, order types and prices. */
class Menu extends Model
{
    public const ORDER_TYPES = ['dine_in', 'takeaway', 'delivery', 'room_service'];

    protected $table = 'restaurant_menus';

    protected $fillable = [
        'business_id',
        'name',
        'description',
        'is_active',
        'days',
        'start_time',
        'end_time',
        'order_types',
        'sort_order',
    ];

    protected $casts = [
        'is_active'   => 'boolean',
        'days'        => 'array',
        'order_types' => 'array',
        'sort_order'  => 'integer',
    ];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** Dishes in the menu's own order; pivot price null = the dish's normal price. */
    public function items(): BelongsToMany
    {
        return $this->belongsToMany(MenuItem::class, 'restaurant_menu_entries', 'menu_id', 'menu_item_id')
            ->withPivot(['price', 'sort_order'])
            ->orderBy('restaurant_menu_entries.sort_order');
    }
}
