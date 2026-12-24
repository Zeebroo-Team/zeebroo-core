<?php

namespace Modules\Developers\Support;

use Modules\AutomationEditor\Services\AutomationRunnerService;
use Modules\Business\Models\Business;

/**
 * Fire a business event: runs matching automations and queues webhooks.
 * Never throws, so a broken integration can never break a sale or a save.
 */
class BusinessEvent
{
    public static function fire(string $event, ?Business $business, array $payload): void
    {
        if ($business === null) {
            return;
        }

        try {
            app(AutomationRunnerService::class)->dispatch($event, $business, ['event' => $event] + $payload);
        } catch (\Throwable) {
            // Integrations must never break the action that fired them.
        }
    }

    /** Business by id, for services that only hold a business_id. */
    public static function fireFor(string $event, ?int $businessId, array $payload): void
    {
        if (! $businessId) {
            return;
        }

        try {
            $business = Business::find($businessId);
        } catch (\Throwable) {
            // The lookup itself must not break the action either.
            return;
        }

        self::fire($event, $business, $payload);
    }
}
