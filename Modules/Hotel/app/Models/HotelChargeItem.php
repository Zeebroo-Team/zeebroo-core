<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;

/** Something a guest can ask for, such as laundry, a towel or an iron. */
class HotelChargeItem extends Model
{
    /** Paid goes on the bill, free does not, and lend must come back. The price of lend is what a lost one costs (0: not set). */
    public const KINDS = ['paid', 'free', 'lend'];

    public const STOCK_MAX = 99999;

    protected $table = 'hotel_charge_items';

    protected $fillable = ['business_id', 'name', 'price', 'kind', 'track_stock', 'stock', 'low_stock', 'cost'];

    protected $casts = ['price' => 'decimal:2', 'track_stock' => 'boolean', 'stock' => 'integer', 'low_stock' => 'integer', 'cost' => 'decimal:2'];

    /** What is in the hotel now. Null: the stock of this item is not tracked. */
    public function inStock(): ?int
    {
        return $this->track_stock ? (int) $this->stock : null;
    }

    /** @return array{track_stock: bool, stock: ?int, low_stock: ?int, is_low: bool, with_guests: int} */
    public function stockInfo(int $withGuests): array
    {
        return [
            'track_stock' => (bool) $this->track_stock,
            'stock'       => $this->inStock(),
            'low_stock'   => $this->low_stock,
            'is_low'      => $this->track_stock && $this->stock <= (int) $this->low_stock,
            'with_guests' => $withGuests,
        ];
    }
}
