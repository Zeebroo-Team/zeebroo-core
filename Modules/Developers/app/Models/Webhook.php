<?php

namespace Modules\Developers\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Modules\Business\Models\Business;
use Modules\Developers\Support\WebhookEvents;

class Webhook extends Model
{
    protected $table = 'developer_webhooks';

    protected $fillable = [
        'business_id',
        'name',
        'url',
        'secret',
        'custom_headers',
        'events',
        'is_active',
        'failure_count',
        'last_error',
        'last_failed_at',
        'disabled_at',
        'last_triggered_at',
    ];

    /** Values are only ever shown masked (WebhookHeaders::hints). */
    protected $hidden = ['custom_headers'];

    protected function casts(): array
    {
        return [
            'events'            => 'array',
            'custom_headers'    => 'encrypted:array',
            'is_active'         => 'boolean',
            'failure_count'     => 'integer',
            'last_failed_at'    => 'datetime',
            'disabled_at'       => 'datetime',
            'last_triggered_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** Webhooks turn themselves off after this many failed deliveries in a row. */
    public const MAX_FAILURES = 10;

    /** From this many failures in a row the desktop shows a "Failing" warning. */
    public const WARN_FAILURES = 3;

    /** Reset when a send works again or the webhook is turned on by hand. */
    public const CLEAR_FAILURE = [
        'failure_count'  => 0,
        'last_error'     => null,
        'last_failed_at' => null,
        'disabled_at'    => null,
    ];

    /** Every known event key => label. The grouped catalog is in WebhookEvents. */
    public static function availableEvents(): array
    {
        return WebhookEvents::all();
    }

    /** True when this webhook listens for the event. */
    public function listensTo(string $event): bool
    {
        return in_array($event, (array) $this->events, true);
    }

    public static function generateSecret(): string
    {
        return Str::random(32);
    }
}
