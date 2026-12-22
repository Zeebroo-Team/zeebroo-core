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
        'events',
        'is_active',
        'failure_count',
        'last_triggered_at',
    ];

    protected function casts(): array
    {
        return [
            'events'            => 'array',
            'is_active'         => 'boolean',
            'failure_count'     => 'integer',
            'last_triggered_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** Webhooks turn themselves off after this many failed deliveries in a row. */
    public const MAX_FAILURES = 10;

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
