<?php

namespace Modules\Business\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One message in a complaint conversation, from the customer or the business. */
class BusinessPageComplaintMessage extends Model
{
    public const FROM_CUSTOMER = 'customer';
    public const FROM_BUSINESS = 'business';

    public const BODY_MAX = 2000;

    protected $table = 'business_page_complaint_messages';

    protected $fillable = ['complaint_id', 'sender', 'user_id', 'body'];

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(BusinessPageComplaint::class, 'complaint_id');
    }

    public function fromCustomer(): bool
    {
        return $this->sender === self::FROM_CUSTOMER;
    }
}
