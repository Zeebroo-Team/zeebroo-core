<?php

namespace Modules\Business\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Pos\Models\Customer;

/** A complaint a signed-in customer sent from the public business page. */
class BusinessPageComplaint extends Model
{
    public const STATUS_NEW         = 'new';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_RESOLVED    = 'resolved';
    public const STATUS_CLOSED      = 'closed';

    /** Statuses in workflow order, with the label both the owner and the customer see. */
    public const STATUSES = [
        self::STATUS_NEW         => 'New',
        self::STATUS_IN_PROGRESS => 'In progress',
        self::STATUS_RESOLVED    => 'Resolved',
        self::STATUS_CLOSED      => 'Closed',
    ];

    /** Statuses that still need the owner's attention. */
    public const OPEN_STATUSES = [self::STATUS_NEW, self::STATUS_IN_PROGRESS];

    public const SUBJECT_MAX = 150;
    public const MESSAGE_MAX = 2000;
    public const REPLY_MAX   = 2000;

    protected $table = 'business_page_complaints';

    protected $fillable = [
        'business_id',
        'pos_customer_id',
        'customer_name',
        'customer_phone',
        'subject',
        'message',
        'status',
        'reply',
        'replied_at',
        'resolved_at',
        'last_message_at',
        'business_read_id',
        'customer_read_id',
    ];

    protected function casts(): array
    {
        return [
            'replied_at'       => 'datetime',
            'resolved_at'      => 'datetime',
            'last_message_at'  => 'datetime',
            'business_read_id' => 'integer',
            'customer_read_id' => 'integer',
        ];
    }

    /** Messages after the first one (the complaint's own `message`), oldest first. */
    public function messages(): HasMany
    {
        return $this->hasMany(BusinessPageComplaintMessage::class, 'complaint_id')->orderBy('id');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'pos_customer_id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }
}
