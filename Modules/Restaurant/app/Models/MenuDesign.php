<?php

namespace Modules\Restaurant\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Business\Models\Business;

/** Look and web address of one public menu page. No menu = the main link, which shows the menus running now. */
class MenuDesign extends Model
{
    protected $table = 'restaurant_menu_designs';

    protected $fillable = ['business_id', 'menu_id', 'slug', 'is_public', 'design', 'timezone'];

    protected $casts = [
        'is_public' => 'boolean',
        'design'    => 'array',
    ];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }
}
