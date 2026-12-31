<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The stays of one month that a travel agent or company pays. */
class HotelInvoice extends Model
{
    protected $table = 'hotel_invoices';

    protected $fillable = ['business_id', 'company_id', 'number', 'month', 'issued_on', 'due_on', 'total', 'user_name', 'sent_at', 'sent_to', 'cancelled_at', 'cancel_reason'];

    protected $casts = [
        'number'       => 'integer',
        'issued_on'    => 'date:Y-m-d',
        'due_on'       => 'date:Y-m-d',
        'total'        => 'decimal:2',
        'sent_at'      => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(HotelCompany::class, 'company_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(HotelInvoiceLine::class, 'invoice_id');
    }

    public function reference(): string
    {
        return sprintf('INV-%04d', $this->number);
    }

    /** Still to pay. Also right when the company paid a stay in Customers. Load lines.booking.sale first. */
    public function left(): float
    {
        return $this->cancelled_at ? 0.0 : round((float) $this->lines->sum(fn (HotelInvoiceLine $l) => $l->booking?->sale?->creditDue() ?? 0), 2);
    }

    /** unpaid | part | paid | overdue | cancelled */
    public function status(string $today): string
    {
        $left = $this->left();

        return match (true) {
            $this->cancelled_at !== null                => 'cancelled',
            $left <= 0                                  => 'paid',
            $this->due_on->format('Y-m-d') < $today     => 'overdue',
            $left < (float) $this->total                => 'part',
            default                                     => 'unpaid',
        };
    }
}
