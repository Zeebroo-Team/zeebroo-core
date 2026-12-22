<?php

namespace Modules\Developers\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Business\Models\Business;
use Modules\Developers\Jobs\SendWebhookJob;
use Modules\Developers\Models\Webhook;
use Modules\Developers\Models\WebhookDelivery;
use Modules\Developers\Support\WebhookEvents;
use Modules\Developers\Support\WebhookEventSamples;
use Modules\Developers\Support\WebhookHeaders;
use Modules\Developers\Support\WebhookUrl;
use Modules\Pos\Services\PosNotificationService;

/**
 * Sends business events to the business's own webhook URLs and keeps a
 * delivery log (developer_webhook_deliveries) of every send.
 *
 * Request: POST, JSON body { id, event, created_at, business, data }.
 * Headers: X-Zeebroo-Event, X-Zeebroo-Delivery (new for every send, also
 * when sent again), X-Zeebroo-Timestamp and
 * X-Zeebroo-Signature: sha256=HMAC_SHA256("{timestamp}.{body}", secret).
 * The body id stays the same when a delivery is sent again.
 */
class WebhookDispatcher
{
    public const TIMEOUT_SECONDS = 10;

    /** Log and queue one delivery per active webhook that listens for the event. */
    public function dispatch(string $event, Business $business, array $payload): void
    {
        if (! WebhookEvents::isEnabledFor($event, $business)) {
            return;
        }

        $hooks = Webhook::query()
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->get()
            ->filter(fn (Webhook $w) => $w->listensTo($event));

        if ($hooks->isEmpty()) {
            return;
        }

        $envelope = $this->envelope($event, $business, $payload);

        foreach ($hooks as $hook) {
            $delivery = $this->newDelivery($hook, $envelope);
            SendWebhookJob::dispatch($delivery->id)->afterCommit();
        }
    }

    /** The JSON body sent for an event. */
    public function envelope(string $event, Business $business, array $payload): array
    {
        unset($payload['event']);

        return [
            'id'         => (string) Str::uuid(),
            'event'      => $event,
            'created_at' => now()->toIso8601String(),
            'business'   => ['id' => $business->id, 'name' => $business->name],
            'data'       => $payload,
        ];
    }

    /** A pending delivery log row for one webhook. */
    public function newDelivery(Webhook $hook, array $envelope, bool $isTest = false, ?int $redeliveryOf = null): WebhookDelivery
    {
        return WebhookDelivery::create([
            'webhook_id'    => $hook->id,
            'business_id'   => $hook->business_id,
            'delivery_uuid' => (string) Str::uuid(),
            'event'         => (string) ($envelope['event'] ?? ''),
            'status'        => WebhookDelivery::STATUS_PENDING,
            'is_test'       => $isTest,
            'redelivery_of' => $redeliveryOf,
            'attempts'      => 0,
            'payload'       => $envelope,
        ]);
    }

    /**
     * Make one attempt for a delivery and write the result to its row.
     * $final: no retry follows, so a failure is final.
     * $countFailure: a final failure counts against the webhook (not for tests
     * and sends started by hand).
     */
    public function attempt(Webhook $hook, WebhookDelivery $delivery, bool $final = true, bool $countFailure = true): array
    {
        $result = $this->send($hook, (array) $delivery->payload, $delivery->delivery_uuid);

        $delivery->forceFill([
            'attempts'        => (int) $delivery->attempts + 1,
            'status'          => $result['ok'] ? WebhookDelivery::STATUS_SUCCESS
                : ($final ? WebhookDelivery::STATUS_FAILED : WebhookDelivery::STATUS_PENDING),
            'http_status'     => $result['status'],
            'duration_ms'     => $result['duration_ms'],
            'request_headers' => $result['headers'],
            'response_body'   => $result['response_body'],
            'error'           => $result['error'],
            'delivered_at'    => now(),
        ])->save();

        if ($result['ok'] || ($final && $countFailure)) {
            $this->record($hook, $result['ok'], $result['error']);
        }

        return $result;
    }

    /**
     * POST the envelope now. Returns ok, status, error, duration_ms,
     * response_body and the headers that were sent.
     */
    public function send(Webhook $hook, array $envelope, ?string $deliveryUuid = null): array
    {
        $out = ['ok' => false, 'status' => null, 'error' => null, 'duration_ms' => null, 'response_body' => null, 'headers' => null];

        // Checked again at send time: DNS can change after the webhook was saved.
        if (($problem = WebhookUrl::problem((string) $hook->url)) !== null) {
            return ['error' => $problem] + $out;
        }

        $body      = $this->encode($envelope);
        $timestamp = (string) time();
        $custom    = WebhookHeaders::toSend($hook->custom_headers);
        $ours      = [
            'Content-Type'        => 'application/json',
            'User-Agent'          => 'Zeebroo-Webhooks/1.0',
            'X-Zeebroo-Event'     => (string) ($envelope['event'] ?? ''),
            'X-Zeebroo-Delivery'  => $deliveryUuid ?? (string) ($envelope['id'] ?? ''),
            'X-Zeebroo-Timestamp' => $timestamp,
            'X-Zeebroo-Signature' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, (string) $hook->secret),
        ];
        // Custom headers first, ours last so they always win. The log keeps custom values masked.
        $headers = array_merge($this->withoutNames($custom, array_keys($ours)), $ours);
        $out['headers'] = array_merge($this->withoutNames(WebhookHeaders::toLog($hook->custom_headers), array_keys($ours)), $ours);

        $started = microtime(true);
        try {
            $response = Http::timeout(self::TIMEOUT_SECONDS)
                ->withOptions(['allow_redirects' => false])
                ->withHeaders(array_diff_key($headers, ['Content-Type' => 1]))
                ->withBody($body, 'application/json')
                ->post($hook->url);

            $out['duration_ms']   = (int) round((microtime(true) - $started) * 1000);
            $out['status']        = $response->status();
            $out['response_body'] = $this->cut((string) $response->body());

            if ($response->successful()) {
                return ['ok' => true] + $out;
            }

            if ($response->redirect()) {
                return ['error' => 'Your server sent a redirect (HTTP '.$response->status().'). Redirects are not followed - use the final URL.'] + $out;
            }

            return ['error' => 'Your server answered with HTTP '.$response->status().'.'] + $out;
        } catch (\Throwable $e) {
            Log::info('Webhook delivery failed', ['webhook_id' => $hook->id, 'error' => $e->getMessage()]);
            $out['duration_ms'] = (int) round((microtime(true) - $started) * 1000);

            return ['error' => $this->reasonFor($e->getMessage())] + $out;
        }
    }

    /** Plain words for a connection error (cURL messages). */
    public function reasonFor(string $message): string
    {
        $m = strtolower($message);

        return match (true) {
            str_contains($m, 'timed out') || str_contains($m, 'curl error 28')
                => 'Your server did not answer within '.self::TIMEOUT_SECONDS.' seconds.',
            str_contains($m, 'could not resolve') || str_contains($m, 'curl error 6:')
                => 'Could not find this address. Check the URL.',
            str_contains($m, 'connection refused') || str_contains($m, 'curl error 7:')
                => 'Your server refused the connection. Is it running?',
            str_contains($m, 'ssl') || str_contains($m, 'certificate') || str_contains($m, 'curl error 60')
                => 'Your server\'s SSL certificate is not valid.',
            default => 'Could not reach your server.',
        };
    }

    /**
     * Record a final delivery result on the webhook. A good send clears the
     * failure fields. A failure keeps its reason; the failure that reaches
     * MAX_FAILURES turns the webhook off and tells the owner once.
     */
    public function record(Webhook $hook, bool $ok, ?string $error = null): void
    {
        if ($ok) {
            $hook->forceFill(Webhook::CLEAR_FAILURE + ['last_triggered_at' => now()])->save();

            return;
        }

        $failures = (int) $hook->failure_count + 1;
        $turnsOff = $hook->is_active && $failures >= Webhook::MAX_FAILURES;

        $hook->forceFill([
            'failure_count'  => $failures,
            'last_error'     => $error !== null ? mb_substr($error, 0, 500) : $hook->last_error,
            'last_failed_at' => now(),
            'is_active'      => $turnsOff ? false : $hook->is_active,
            'disabled_at'    => $turnsOff ? now() : $hook->disabled_at,
        ])->save();

        if ($turnsOff) {
            $this->notifyTurnedOff($hook);
        }
    }

    /** In-app notification for the owner. Never lets a notification problem break sending. */
    private function notifyTurnedOff(Webhook $hook): void
    {
        try {
            $business = $hook->business;
            if ($business !== null) {
                app(PosNotificationService::class)->notifyWebhookDisabled($business, $hook);
            }
        } catch (\Throwable $e) {
            Log::warning('Webhook turned off, but the notification failed', ['webhook_id' => $hook->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * An example body of one event: the latest real one this business sent
     * (source "delivery"), else a written sample ("sample"), else the outer
     * body with empty data ("empty"). Null for an unknown event.
     */
    public function sampleFor(Business $business, string $event): ?array
    {
        $label = WebhookEvents::all()[$event] ?? null;
        if ($label === null) {
            return null;
        }

        $last = WebhookDelivery::where('business_id', $business->id)
            ->where('event', $event)
            ->where('is_test', false)
            ->orderByDesc('id')
            ->first();

        if ($last !== null) {
            return [
                'event'   => $event,
                'label'   => $label,
                'source'  => 'delivery',
                'sent_at' => $last->created_at?->toIso8601String(),
                'body'    => $last->payload,
            ];
        }

        $data = WebhookEventSamples::dataFor($event);

        return [
            'event'   => $event,
            'label'   => $label,
            'source'  => $data !== null ? 'sample' : 'empty',
            'sent_at' => null,
            'body'    => $this->envelope($event, $business, $data ?? []),
        ];
    }

    /** $headers without the given names, compared case-insensitively. */
    private function withoutNames(array $headers, array $names): array
    {
        $drop = array_map('strtolower', $names);

        return array_filter($headers, fn ($k) => ! in_array(strtolower((string) $k), $drop, true), ARRAY_FILTER_USE_KEY);
    }

    /** The exact body bytes that are signed and sent. */
    public function encode(array $envelope): string
    {
        return (string) json_encode($envelope, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * A shell command that sends a logged delivery again with the same body
     * and headers (signature included, never the secret). POSIX quoting:
     * Terminal, Git Bash, WSL - not Windows cmd.
     */
    public function curlFor(Webhook $hook, WebhookDelivery $delivery): string
    {
        $q = fn (string $s) => "'".str_replace("'", "'\\''", $s)."'";

        // The log keeps custom header values masked: put the webhook's current
        // real values back, and drop masked headers it no longer has.
        $real = [];
        foreach (WebhookHeaders::toSend($hook->custom_headers) as $name => $value) {
            $real[strtolower($name)] = [$name, $value];
        }
        $headers = [];
        foreach ((array) ($delivery->request_headers ?? ['Content-Type' => 'application/json']) as $name => $value) {
            $value = is_array($value) ? implode(', ', $value) : (string) $value;
            $key = strtolower((string) $name);
            if (isset($real[$key])) {
                [$name, $value] = $real[$key];
                unset($real[$key]);
            } elseif (str_starts_with($value, WebhookHeaders::MASK)) {
                continue;
            }
            $headers[$name] = $value;
        }
        foreach ($real as [$name, $value]) { // added after this delivery was sent
            $headers = [$name => $value] + $headers;
        }

        $lines = ['curl -X POST '.$q((string) $hook->url)];
        foreach ($headers as $name => $value) {
            $lines[] = '  -H '.$q($name.': '.$value);
        }
        $lines[] = '  --data-raw '.$q($this->encode((array) $delivery->payload));

        return implode(" \\\n", $lines);
    }

    /** Sample event for the Send test button. */
    public function testEnvelope(Business $business): array
    {
        return $this->envelope('webhook.test', $business, [
            'message' => 'This is a test event from Zeebroo. Your webhook is set up.',
        ]);
    }

    /** Cut a reply to the log limit without breaking a UTF-8 character. */
    private function cut(string $text): string
    {
        if (strlen($text) <= WebhookDelivery::RESPONSE_LIMIT) {
            return $text;
        }

        return mb_strcut($text, 0, WebhookDelivery::RESPONSE_LIMIT, 'UTF-8').'…';
    }
}
