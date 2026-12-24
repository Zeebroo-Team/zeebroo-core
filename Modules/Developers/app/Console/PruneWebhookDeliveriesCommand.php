<?php

namespace Modules\Developers\Console;

use Illuminate\Console\Command;
use Modules\Developers\Models\WebhookDelivery;

/** Keeps the webhook delivery log small: 30 days, and at most 500 rows per webhook. */
class PruneWebhookDeliveriesCommand extends Command
{
    protected $signature = 'developers:prune-webhook-deliveries';

    protected $description = 'Remove old webhook delivery log rows';

    public function handle(): int
    {
        $old = WebhookDelivery::where('created_at', '<', now()->subDays(WebhookDelivery::KEEP_DAYS))->delete();

        $extra = 0;
        $busy = WebhookDelivery::query()
            ->selectRaw('webhook_id, COUNT(*) as n')
            ->groupBy('webhook_id')
            ->havingRaw('COUNT(*) > ?', [WebhookDelivery::KEEP_PER_WEBHOOK])
            ->pluck('webhook_id');

        foreach ($busy as $webhookId) {
            $cutoff = WebhookDelivery::where('webhook_id', $webhookId)
                ->orderByDesc('id')
                ->skip(WebhookDelivery::KEEP_PER_WEBHOOK - 1)
                ->value('id');
            if ($cutoff) {
                $extra += WebhookDelivery::where('webhook_id', $webhookId)->where('id', '<', $cutoff)->delete();
            }
        }

        $this->info("Removed {$old} old and {$extra} extra webhook deliveries.");

        return self::SUCCESS;
    }
}
