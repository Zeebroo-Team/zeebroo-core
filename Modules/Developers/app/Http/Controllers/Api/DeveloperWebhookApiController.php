<?php

namespace Modules\Developers\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Developers\Models\Webhook;
use Modules\Developers\Models\WebhookDelivery;
use Modules\Developers\Services\WebhookDispatcher;
use Modules\Developers\Support\WebhookEvents;
use Modules\Developers\Support\WebhookHeaders;
use Modules\Developers\Support\WebhookUrl;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;

class DeveloperWebhookApiController extends Controller
{
    use ResolvesPosBusinessForApi;

    public function __construct(private readonly WebhookDispatcher $dispatcher) {}

    public function index(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $hooks = Webhook::where('business_id', $business->id)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($w) => $this->formatHook($w, $business));

        return response()->json([
            'data'             => $hooks,
            // Only events of features this business has turned on.
            'event_groups'     => WebhookEvents::groupsFor($business),
            'available_events' => WebhookEvents::enabledFor($business),
            // Every label, so events of a turned-off feature still show a name.
            'all_events'       => WebhookEvents::all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $validated = $request->validate([
            'name'     => 'required|string|max:100',
            'url'      => ['required', 'string', 'max:500', WebhookUrl::rule()],
            'events'   => 'required|array|min:1',
            'events.*' => ['string', Rule::in(array_keys(WebhookEvents::enabledFor($business)))],
        ], $this->messages());

        $hook = Webhook::create([
            'business_id'   => $business->id,
            'name'          => $validated['name'],
            'url'           => $validated['url'],
            'events'        => array_values(array_unique($validated['events'])),
            'custom_headers'=> WebhookHeaders::resolve($request->input('headers')) ?: null,
            'secret'        => Webhook::generateSecret(),
            'is_active'     => true,
            'failure_count' => 0,
        ]);

        return response()->json(['data' => $this->formatHook($hook, $business)], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $hook = Webhook::where('business_id', $business->id)->where('id', $id)->firstOrFail();

        $validated = $request->validate([
            'name'      => 'sometimes|string|max:100',
            // Only a changed URL is checked again, so renaming never fails on a DNS hiccup
            'url'       => array_merge(['sometimes', 'string', 'max:500'], $request->input('url') === $hook->url ? [] : [WebhookUrl::rule()]),
            'events'    => 'sometimes|array|min:1',
            'events.*'  => ['string', Rule::in(array_keys(WebhookEvents::enabledFor($business)))],
            'is_active' => 'sometimes|boolean',
        ], $this->messages());

        if (array_key_exists('events', $validated)) {
            // Keep events of turned-off features: they are not shown in the
            // picker, so leaving them out of the request must not drop them.
            $validated['events'] = array_values(array_unique(array_merge(
                $validated['events'],
                $this->pausedEvents($hook, $business),
            )));
        }

        if (($validated['is_active'] ?? false) === true) {
            $validated = Webhook::CLEAR_FAILURE + $validated;
        }

        // Rows without a value keep their saved value, so the secret need not be typed again
        if ($request->has('headers')) {
            $validated['custom_headers'] = WebhookHeaders::resolve($request->input('headers'), (array) $hook->custom_headers) ?: null;
        }

        $hook->update($validated);

        return response()->json(['data' => $this->formatHook($hook->fresh(), $business)]);
    }

    public function regenerateSecret(Request $request, int $id): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $hook = Webhook::where('business_id', $business->id)->where('id', $id)->firstOrFail();
        $hook->update(['secret' => Webhook::generateSecret(), 'failure_count' => 0]);

        return response()->json(['data' => $this->formatHook($hook->fresh(), $business)]);
    }

    /** Send a sample event now and report what the server answered. */
    public function test(Request $request, int $id): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $hook = Webhook::where('business_id', $business->id)->where('id', $id)->firstOrFail();

        $delivery = $this->dispatcher->newDelivery($hook, $this->dispatcher->testEnvelope($business), isTest: true);
        $result = $this->dispatcher->attempt($hook, $delivery, final: true, countFailure: false);

        // 422 (not 502/503) on failure: those codes flip the desktop app offline.
        return response()->json([
            'ok'      => $result['ok'],
            'status'  => $result['status'],
            'message' => $result['ok']
                ? 'Test event sent - your server answered with HTTP '.$result['status'].'.'
                : $result['error'],
            'data'     => $this->formatHook($hook->fresh(), $business),
            'delivery' => $this->formatDelivery($delivery->fresh()),
        ], $result['ok'] ? 200 : 422);
    }

    /** The delivery log of one webhook, newest first. status=failed shows only failed ones. */
    public function deliveries(Request $request, int $id): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $hook = Webhook::where('business_id', $business->id)->where('id', $id)->firstOrFail();

        $validated = $request->validate([
            'status'   => 'nullable|in:all,success,failed,pending',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $query = WebhookDelivery::where('webhook_id', $hook->id)->orderByDesc('id');
        if (filled($validated['status'] ?? null) && $validated['status'] !== 'all') {
            $query->where('status', $validated['status']);
        }

        $page = $query->paginate((int) ($validated['per_page'] ?? 30));

        return response()->json([
            'data' => collect($page->items())->map(fn (WebhookDelivery $d) => $this->formatDelivery($d))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page'    => $page->lastPage(),
                'total'        => $page->total(),
                'failed'       => WebhookDelivery::where('webhook_id', $hook->id)->where('status', WebhookDelivery::STATUS_FAILED)->count(),
                'keep_days'    => WebhookDelivery::KEEP_DAYS,
            ],
        ]);
    }

    /** One delivery with the JSON that was sent and the reply. */
    public function delivery(Request $request, int $id, int $deliveryId): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $delivery = $this->findDelivery($business, $id, $deliveryId);

        return response()->json(['data' => $this->formatDelivery($delivery, detail: true)]);
    }

    /** Send a logged delivery again, now, as a new delivery row. */
    public function redeliver(Request $request, int $id, int $deliveryId): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $original = $this->findDelivery($business, $id, $deliveryId);
        $hook = Webhook::where('business_id', $business->id)->where('id', $id)->firstOrFail();

        $delivery = $this->dispatcher->newDelivery($hook, (array) $original->payload, $original->is_test, $original->id);
        $result = $this->dispatcher->attempt($hook, $delivery, final: true, countFailure: false);

        return response()->json([
            'ok'       => $result['ok'],
            'message'  => $result['ok']
                ? 'Sent again - your server answered with HTTP '.$result['status'].'.'
                : $result['error'],
            'data'     => $this->formatDelivery($delivery->fresh(), detail: true),
            'webhook'  => $this->formatHook($hook->fresh(), $business),
        ], $result['ok'] ? 200 : 422);
    }

    /**
     * An example body for one event: the latest real one this business sent,
     * else a written sample, else the outer body with empty data.
     */
    public function eventSample(Request $request, string $event): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $sample = $this->dispatcher->sampleFor($business, $event);
        abort_if($sample === null, 404, 'Unknown event.');

        return response()->json(['data' => $sample]);
    }

    private function findDelivery(Business $business, int $webhookId, int $deliveryId): WebhookDelivery
    {
        return WebhookDelivery::where('business_id', $business->id)
            ->where('webhook_id', $webhookId)
            ->where('id', $deliveryId)
            ->firstOrFail();
    }

    private function formatDelivery(WebhookDelivery $d, bool $detail = false): array
    {
        $row = [
            'id'            => $d->id,
            'delivery_uuid' => $d->delivery_uuid,
            'event'         => $d->event,
            'event_label'   => $d->event === 'webhook.test' ? 'Test event' : (WebhookEvents::all()[$d->event] ?? $d->event),
            'status'        => $d->status,
            'is_test'       => $d->is_test,
            'redelivery_of' => $d->redelivery_of,
            'http_status'   => $d->http_status,
            'attempts'      => $d->attempts,
            'duration_ms'   => $d->duration_ms,
            'error'         => $d->error,
            'created_at'    => $d->created_at?->toIso8601String(),
            'delivered_at'  => $d->delivered_at?->toIso8601String(),
        ];

        if ($detail) {
            $headers = (array) ($d->request_headers ?? []);
            $row['request_headers'] = $headers;
            $row['payload']         = $d->payload;
            $row['response_body']   = $d->response_body;
            // Built here, from the same bytes that were signed, so the signature still matches
            $row['curl']            = $d->webhook ? $this->dispatcher->curlFor($d->webhook, $d) : null;
        }

        return $row;
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $deleted = Webhook::where('business_id', $business->id)->where('id', $id)->delete();
        if ($deleted) {
            WebhookDelivery::where('webhook_id', $id)->delete();
        }

        return response()->json(['message' => 'Webhook deleted.']);
    }

    private function messages(): array
    {
        return [
            'events.required' => 'Pick at least one event.',
            'events.min'      => 'Pick at least one event.',
            'events.*.in'     => 'One of the events is not available for this business.',
            'url.url'         => 'Enter a full URL that starts with http:// or https://.',
        ];
    }

    /** Stored events whose feature is turned off. They are kept but not sent. */
    private function pausedEvents(Webhook $hook, Business $business): array
    {
        return array_values(array_filter(
            (array) $hook->events,
            fn ($e) => ! WebhookEvents::isEnabledFor((string) $e, $business),
        ));
    }

    private function formatHook(Webhook $w, Business $business): array
    {
        return [
            'id'                => $w->id,
            'name'              => $w->name,
            'url'               => $w->url,
            'secret'            => $w->secret,
            'headers'           => WebhookHeaders::hints($w->custom_headers), // names + masked values only
            'events'            => $w->events,
            'paused_events'     => $this->pausedEvents($w, $business),
            'is_active'         => $w->is_active,
            'failure_count'     => $w->failure_count, // in a row; a good send resets it
            // Failed rows in the delivery log (kept KEEP_DAYS), same number as the log's Failed tab
            'failed_deliveries' => WebhookDelivery::where('webhook_id', $w->id)->where('status', WebhookDelivery::STATUS_FAILED)->count(),
            'keep_days'         => WebhookDelivery::KEEP_DAYS,
            'max_failures'      => Webhook::MAX_FAILURES,
            'warn_failures'     => Webhook::WARN_FAILURES,
            'last_error'        => $w->last_error,
            'last_failed_at'    => $w->last_failed_at?->toIso8601String(), // with offset, for "5 min ago"
            'disabled_at'       => $w->disabled_at?->toIso8601String(),
            'last_triggered_at' => $w->last_triggered_at?->toIso8601String(),
            'created_at'        => $w->created_at?->toDateTimeString(),
        ];
    }
}
