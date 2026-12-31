<?php

namespace Modules\Pos\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Business\Models\Business;

class PosNotification extends Model
{
    public const TYPE_STOCK_OUT = 'stock_out';

    public const TYPE_STOCK_LOW = 'stock_low';

    public const TYPE_BILL_OVERDUE = 'bill_overdue';

    public const TYPE_LOAN_OVERDUE = 'loan_overdue';

    public const TYPE_RENTAL_OVERDUE = 'rental_overdue';

    public const TYPE_INVESTMENT_OVERDUE = 'investment_overdue';

    public const TYPE_PROPERTY_EXPIRED = 'property_expired';

    public const TYPE_PURCHASE_ORDER_OVERDUE = 'purchase_order_overdue';

    public const TYPE_CHEQUE_OVERDUE = 'cheque_overdue';

    public const TYPE_CREDIT_SALE_OVERDUE = 'credit_sale_overdue';

    public const TYPE_PURCHASE_ORDER_RECEIVED = 'purchase_order_received';

    public const TYPE_SALE_LARGE = 'sale_large';

    public const TYPE_AUTOMATION = 'automation';

    public const TYPE_PAYMENT_SUCCEEDED = 'payment_succeeded';

    public const TYPE_PAYMENT_FAILED = 'payment_failed';

    public const TYPE_SUBSCRIPTION_RENEWAL_UPCOMING = 'subscription_renewal_upcoming';

    public const TYPE_PROJECT_MEMBER_ADDED = 'project_member_added';

    public const TYPE_TASK_ASSIGNED = 'task_assigned';

    public const TYPE_INBOX_MESSAGE = 'inbox_message';

    public const TYPE_TASK_DELETE_REQUESTED = 'task_delete_requested';

    public const TYPE_TASK_DELETE_DECIDED = 'task_delete_decided';

    /** A customer sent a complaint, or wrote again in one, from the public business page. */
    public const TYPE_PAGE_COMPLAINT = 'page_complaint';

    /** A developer webhook turned itself off after too many failed sends in a row. */
    public const TYPE_WEBHOOK_DISABLED = 'webhook_disabled';

    /** The automatic loan deduction was skipped because the account did not have enough money. */
    public const TYPE_LOAN_DEDUCTION_SKIPPED = 'loan_deduction_skipped';

    /** Outsourced restaurant dishes (bought ready made): few left, last day soon, moved to Wastage. */
    public const TYPE_OUTSOURCE_LOW = 'outsource_low';

    public const TYPE_OUTSOURCE_EXPIRING = 'outsource_expiring';

    public const TYPE_OUTSOURCE_EXPIRED = 'outsource_expired';

    /** Restaurant ingredients: last day soon, moved to Wastage, expired but still in stock. */
    public const TYPE_INGREDIENT_EXPIRING = 'ingredient_expiring';

    public const TYPE_INGREDIENT_EXPIRED = 'ingredient_expired';

    public const TYPE_INGREDIENT_CHECK = 'ingredient_check';

    /** Hotel: see HotelNotificationService. */
    public const TYPE_HOTEL_BOOKING_NEW = 'hotel_booking_new';

    public const TYPE_HOTEL_ARRIVAL_LATE = 'hotel_arrival_late';

    public const TYPE_HOTEL_CHECKOUT_LATE = 'hotel_checkout_late';

    public const TYPE_HOTEL_TOUR_NEW = 'hotel_tour_new';

    public const TYPE_HOTEL_TOUR_SOON = 'hotel_tour_soon';

    public const TYPE_HOTEL_TOUR_NO_DRIVER = 'hotel_tour_no_driver';

    public const TYPE_HOTEL_TOUR_NOT_DONE = 'hotel_tour_not_done';

    protected $table = 'pos_notifications';

    protected $fillable = [
        'business_id',
        'branch_id',
        'user_id',
        'type',
        'title',
        'message',
        'reference_type',
        'reference_id',
        'payload',
        'action_url',
        'read_at',
        'dismissed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'read_at' => 'datetime',
            'dismissed_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }

    public function isDismissed(): bool
    {
        return $this->dismissed_at !== null;
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    public function scopeReadOnly(Builder $query): Builder
    {
        return $query->whereNotNull('read_at');
    }

    public function scopeNotDismissed(Builder $query): Builder
    {
        return $query->whereNull('dismissed_at');
    }

    /** Business-wide notifications plus the ones addressed to this user. */
    public function scopeVisibleTo(Builder $query, ?int $userId): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('user_id')
            ->when($userId, fn (Builder $q) => $q->orWhere('user_id', $userId)));
    }
}
