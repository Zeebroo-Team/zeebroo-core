<?php

namespace Modules\Developers\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebhookDelivery extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED  = 'failed';

    /** Deliveries older than this many days are removed every night. */
    public const KEEP_DAYS = 30;

    /** At most this many deliveries are kept per webhook. */
    public const KEEP_PER_WEBHOOK = 500;

    /** The reply is cut to this many bytes. */
    public const RESPONSE_LIMIT = 2048;

    protected $table = 'developer_webhook_deliveries';

    protected $fillable = [
        'webhook_id', 'business_id', 'delivery_uuid', 'event', 'status', 'is_test', 'redelivery_of',
        'http_status', 'attempts', 'duration_ms', 'payload', 'request_headers', 'response_body', 'error', 'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'payload'         => 'array',
            'request_headers' => 'array',
            'is_test'         => 'boolean',
            'http_status'     => 'integer',
            'attempts'        => 'integer',
            'duration_ms'     => 'integer',
            'delivered_at'    => 'datetime',
        ];
    }

    public function webhook(): BelongsTo
    {
        return $this->belongsTo(Webhook::class);
    }
}
