<?php

namespace Modules\Developers\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Developers\Models\WebhookDelivery;
use Modules\Developers\Services\WebhookDispatcher;

/**
 * Sends one logged delivery. Tries 3 times (now, after 30 s, after 5 min).
 * Only the final failure counts against the webhook.
 */
class SendWebhookJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(public readonly int $deliveryId) {}

    public function backoff(): array
    {
        return [30, 300];
    }

    public function handle(WebhookDispatcher $dispatcher): void
    {
        $delivery = WebhookDelivery::find($this->deliveryId);
        $hook = $delivery?->webhook;

        if ($delivery === null || $delivery->status !== WebhookDelivery::STATUS_PENDING) {
            return;
        }

        if ($hook === null || ! $hook->is_active) {
            $delivery->forceFill([
                'status' => WebhookDelivery::STATUS_FAILED,
                'error'  => 'Not sent: the webhook was paused or deleted.',
            ])->save();

            return;
        }

        // The sync queue cannot wait between tries, so there the first failure is final.
        $final = $this->attempts() >= $this->tries || $this->job === null || $this->job->getConnectionName() === 'sync';

        $result = $dispatcher->attempt($hook, $delivery, $final);

        if (! $result['ok'] && ! $final) {
            $this->release($this->backoff()[$this->attempts() - 1] ?? 300);
        }
    }
}
