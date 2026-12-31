<?php

namespace Modules\AutomationEditor\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\AIBot\Services\GeminiGenerateContentClient;
use Modules\AutomationEditor\Jobs\ResumeAutomationJob;
use Modules\AutomationEditor\Mail\AutomationMail;
use Modules\AutomationEditor\Models\AutomationFlow;
use Modules\AutomationEditor\Models\AutomationRun;
use Modules\AutomationEditor\Services\WhatsappSenderService;
use Modules\Business\Models\Business;
use Modules\CRM\Models\Lead;
use Modules\CRM\Models\Project;
use Modules\CRM\Models\Task;
use Modules\Mail\Services\BusinessMailerService;
use Modules\Pos\Services\PosNotificationService;
use Modules\Product\Models\Product;

class AutomationRunnerService
{
    private ?int $currentFlowId = null;

    /** Delay boxes reached in this part of the run, see startWaits(). */
    private array $waits = [];

    public function __construct(
        private readonly BusinessMailerService $mailer,
    ) {}

    /**
     * Find all active flows for the business matching the trigger and run them.
     */
    public function dispatch(string $triggerKey, Business $business, array $payload): void
    {
        // Every trigger is also a webhook event (Developers > Webhooks).
        try {
            app(\Modules\Developers\Services\WebhookDispatcher::class)->dispatch($triggerKey, $business, $payload);
        } catch (\Throwable $e) {
            Log::warning('Webhook dispatch failed', ['event' => $triggerKey, 'error' => $e->getMessage()]);
        }

        $flows = AutomationFlow::query()
            ->where('business_id', $business->id)
            ->where('trigger_type', $triggerKey)
            ->where('is_active', true)
            ->get();

        foreach ($flows as $flow) {
            if (!$this->matchesTriggerConfig($flow, $payload)) {
                continue;
            }
            try {
                $this->run($flow, $business, $payload);
            } catch (\Throwable $e) {
                Log::error('AutomationRunner: flow run failed', [
                    'flow_id' => $flow->id,
                    'error'   => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * A flow scoped to a specific CRM Relation (trigger_config.relation_id) only
     * runs for payloads carrying that same relation/project id. Unscoped flows
     * (no trigger_config) match every payload for the trigger key.
     */
    private function matchesTriggerConfig(AutomationFlow $flow, array $payload): bool
    {
        $relationId = $flow->trigger_config['relation_id'] ?? null;
        if ($relationId === null) {
            return true;
        }

        $payloadRelationId = $payload['relation']['id'] ?? $payload['lead']['project_id'] ?? null;

        return $payloadRelationId !== null && (int) $payloadRelationId === (int) $relationId;
    }

    private function run(AutomationFlow $flow, Business $business, array $payload): void
    {
        $this->currentFlowId = $flow->id;
        $this->waits = [];

        $run = AutomationRun::create([
            'flow_id'         => $flow->id,
            'status'          => AutomationRun::STATUS_RUNNING,
            'trigger_payload' => $payload,
            'result'          => null,
            'error_message'   => null,
        ]);

        $log = [];
        try {
            $nodes = $this->extractNodes($flow);

            if (empty($nodes)) {
                throw new \RuntimeException('Flow has no nodes.');
            }

            $this->executeFromTrigger($nodes, $payload, $business, $log);
        } catch (\Throwable $e) {
            $this->waits = [];
            $run->update(['status' => AutomationRun::STATUS_FAILED, 'result' => $this->cancelWaits($log), 'error_message' => $e->getMessage()]);
            throw $e;
        }

        $run->update(['result' => $log] + $this->outcome($log));
        $flow->increment('run_count');
        $flow->update(['last_run_at' => now()]);

        $this->startWaits($run);
    }

    /**
     * Go on after a Delay box, called by ResumeAutomationJob. Uses the flow as it is saved now, so a text
     * corrected during the wait is used. Stops when the flow was turned off or deleted, or the box is gone.
     */
    public function resume(int $runId, string $waitKey, array $payload, array $path = []): void
    {
        $step = $this->claimWait($runId, $waitKey);
        if ($step === null) {
            return; // already continued
        }

        $run      = AutomationRun::find($runId);
        $flow     = $run?->flow;
        $business = $flow ? Business::find($flow->business_id) : null;
        $node     = $flow ? ($this->extractNodes($flow)[(string) $step['node_id']] ?? null) : null;

        $reason = match (true) {
            $flow === null, $business === null            => 'Stopped: the flow was deleted.',
            ! $flow->is_active                            => 'Stopped: the flow was turned off during the wait.',
            ($node['data']['type'] ?? '') !== 'delay'     => 'Stopped: this Delay box was removed from the flow.',
            default                                       => null,
        };
        if ($reason !== null) {
            $this->markStopped($runId, $waitKey, $reason, false);

            return;
        }

        $this->currentFlowId = $flow->id;
        $this->waits = [];
        $log = [];
        try {
            $this->traverseNext($node, $this->extractNodes($flow), $payload, $business, $log, 'output_1', $path);
        } catch (\Throwable $e) {
            Log::error('AutomationRunner: flow failed after a delay', ['flow_id' => $flow->id, 'run_id' => $runId, 'error' => $e->getMessage()]);
            $this->waits = [];
            $log = $this->cancelWaits($log);
        }

        $run = $this->changeRun($runId, fn (array $saved) => [...$saved, ...$log]);
        if ($run) {
            $this->startWaits($run);
        }
    }

    /** Ends one waiting delay: $failed says if this is an error or only a stop. */
    public function markStopped(int $runId, string $waitKey, string $reason, bool $failed = true): void
    {
        $this->changeRun($runId, fn (array $log) => array_map(fn ($s) => ($s['key'] ?? null) !== $waitKey ? $s
            : [...$s, 'state' => $failed ? 'failed' : 'stopped', 'note' => $reason], $log));
    }

    /** Marks the delay as done. Null when another worker did it first, so nothing is sent twice. */
    private function claimWait(int $runId, string $waitKey): ?array
    {
        $claimed = null;
        $this->changeRun($runId, function (array $log) use ($waitKey, &$claimed) {
            foreach ($log as $i => $step) {
                if (($step['key'] ?? null) === $waitKey && ($step['state'] ?? '') === 'waiting') {
                    $claimed = $log[$i] = [...$step, 'state' => 'done', 'note' => 'Waited ' . $step['wait']];
                }
            }

            return $log;
        });

        return $claimed;
    }

    /** Change the log of a run under a lock: two delays of one run can end at the same moment. */
    private function changeRun(int $runId, callable $change): ?AutomationRun
    {
        return DB::transaction(function () use ($runId, $change) {
            $run = AutomationRun::whereKey($runId)->lockForUpdate()->first();
            if ($run) {
                $log = $change($run->result ?? []);
                $run->update(['result' => $log] + $this->outcome($log));
            }

            return $run;
        });
    }

    /** Send the waiting parts to the queue. Only after the log is saved, resume() looks for the step there. */
    private function startWaits(AutomationRun $run): void
    {
        $waits = $this->waits;
        $this->waits = [];
        foreach ($waits as $w) {
            ResumeAutomationJob::dispatch($run->id, $w['key'], $w['payload'], $w['path'])->delay($w['until']);
        }
    }

    private function cancelWaits(array $log): array
    {
        return array_map(fn ($s) => ($s['state'] ?? '') === 'waiting' ? [...$s, 'state' => 'stopped', 'note' => 'Stopped: another step failed.'] : $s, $log);
    }

    /** Status and error of a run, read from its steps. One failed step makes the run failed. */
    private function outcome(array $log): array
    {
        $error = null;
        foreach ($log as $s) {
            if (($s['type'] ?? '') === 'action' && ($s['result']['success'] ?? true) === false) {
                $error ??= $s['result']['error'] ?? null ?: 'A step did not work.';
            } elseif (($s['state'] ?? '') === 'failed') {
                $error ??= $s['note'];
            }
        }
        $waiting = in_array('waiting', array_column($log, 'state'), true);

        return [
            'status'        => $waiting ? AutomationRun::STATUS_WAITING : ($error === null ? AutomationRun::STATUS_SUCCESS : AutomationRun::STATUS_FAILED),
            'error_message' => $error,
        ];
    }

    /**
     * Extract Drawflow nodes from flow_data.
     * Stored as: flow_data.drawflow.drawflow.Home.data
     */
    private function extractNodes(AutomationFlow $flow): array
    {
        $fd = $flow->flow_data ?? [];
        return $fd['drawflow']['drawflow']['Home']['data'] ?? [];
    }

    private function executeFromTrigger(array $nodes, array $payload, Business $business, array &$log): void
    {
        $triggerNode = null;
        foreach ($nodes as $node) {
            if (($node['data']['type'] ?? '') === 'trigger') {
                $triggerNode = $node;
                break;
            }
        }

        if (!$triggerNode) {
            throw new \RuntimeException('No trigger node found in flow.');
        }

        $this->traverseNext($triggerNode, $nodes, $payload, $business, $log);
    }

    private function traverseNext(array $currentNode, array $nodes, array $payload, Business $business, array &$log, string $port = 'output_1', array $path = []): void
    {
        $connections = $currentNode['outputs'][$port]['connections'] ?? [];

        foreach ($connections as $conn) {
            $nextId   = (string) $conn['node'];
            $nextNode = $nodes[$nextId] ?? null;
            // A line that goes back to an earlier box would run forever
            if ($nextNode && ! in_array($nextId, $path, true)) {
                $this->executeNode($nextNode, $nodes, $payload, $business, $log, [...$path, $nextId]);
            }
        }
    }

    private function executeNode(array $node, array $nodes, array $payload, Business $business, array &$log, array $path): void
    {
        $type   = $node['data']['type']   ?? '';
        $config = $node['data']['config'] ?? [];

        if ($type === 'action') {
            $step = ['node_id' => $node['id'], 'type' => $type, 'action' => $config['action'] ?? $config['preset'] ?? ''];
            try {
                $res = $this->executeAction($config, $payload, $business);
            } catch (\Throwable $e) {
                $log[] = $step + ['result' => ['success' => false, 'error' => $e->getMessage()]];
                throw $e;
            }
            $log[] = $step + ['result' => $res];

            $nextPayload = $payload;
            if (!empty($res['success']) && array_key_exists('output', $res) && !empty($res['output_var'])) {
                $nextPayload[$res['output_var']] = $res['output'];
            }

            $this->traverseNext($node, $nodes, $nextPayload, $business, $log, 'output_1', $path);
        } elseif ($type === 'condition') {
            $passes = $this->evaluateCondition($config, $payload);
            $port   = $passes ? 'output_1' : 'output_2';
            $log[]  = ['node_id' => $node['id'], 'type' => $type, 'passed' => $passes];
            $this->traverseNext($node, $nodes, $payload, $business, $log, $port, $path);
        } elseif ($type === 'delay') {
            $amount = min((int) ($config['duration'] ?? 0), 1000);
            $unit   = in_array($config['unit'] ?? '', ['hours', 'days'], true) ? $config['unit'] : 'minutes';

            if ($amount < 1) {
                $log[] = ['node_id' => $node['id'], 'type' => 'delay', 'state' => 'done', 'note' => 'No time was set, so it did not wait'];
                $this->traverseNext($node, $nodes, $payload, $business, $log, 'output_1', $path);

                return;
            }

            $wait  = $amount . ' ' . ($amount === 1 ? rtrim($unit, 's') : $unit);
            $until = now()->add($unit, $amount);
            $key   = (string) Str::uuid();
            $log[] = ['node_id' => $node['id'], 'type' => 'delay', 'state' => 'waiting', 'key' => $key, 'wait' => $wait, 'until' => $until->toIso8601String(), 'note' => 'Waiting ' . $wait];
            $this->waits[] = ['key' => $key, 'until' => $until, 'payload' => $payload, 'path' => $path];
        }
    }

    private function executeAction(array $config, array $payload, Business $business): array
    {
        $action = $config['action'] ?? $config['preset'] ?? '';

        return match ($action) {
            'send_email'      => $this->actionSendEmail($config, $payload, $business),
            'send_webhook'    => $this->actionSendWebhook($config, $payload),
            'create_task'     => $this->actionCreateTask($config, $payload, $business),
            'create_lead'     => $this->actionCreateLead($config, $payload, $business),
            'deduct_stock'    => $this->actionDeductStock($config, $payload, $business),
            'ai_send_email'       => $this->actionAiSendEmail($config, $payload, $business),
            'ai_whatsapp_message' => $this->actionAiWhatsappMessage($config, $payload, $business),
            'ai_generate'         => $this->actionAiGenerate($config, $payload, $business),
            'send_notification'   => $this->actionSendNotification($config, $payload, $business),
            default           => ['success' => false, 'error' => "Action '{$action}' is not yet implemented."],
        };
    }

    private function actionSendEmail(array $config, array $payload, Business $business): array
    {
        $to      = $this->render($config['to']      ?? '', $payload);
        $subject = $this->render($config['subject'] ?? '', $payload);
        $body    = $this->render($config['body']    ?? '', $payload);

        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => "Invalid email address: {$to}"];
        }

        $bodyHtml = nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8'));
        return $this->mailer->send($business, new AutomationMail($subject, $bodyHtml), $to);
    }

    private function actionSendWebhook(array $config, array $payload): array
    {
        $url = $this->render($config['url'] ?? '', $payload);
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return ['success' => false, 'error' => 'Invalid webhook URL'];
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'User-Agent: Socibiz-Automation/1.0'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        return ['success' => $code >= 200 && $code < 300, 'http_code' => $code, 'error' => $err ?: null];
    }

    private function actionCreateTask(array $config, array $payload, Business $business): array
    {
        $title   = $this->render($config['title']    ?? 'Automation task', $payload);
        $desc    = $this->render($config['desc']     ?? '', $payload);
        $dueDays = max(0, (int) ($config['due_days'] ?? 1));

        $task = Task::create([
            'business_id' => $business->id,
            'title'       => $title ?: 'Automation task',
            'description' => $desc ?: null,
            'due_at'      => now()->addDays($dueDays),
            'status'      => Task::STATUS_PENDING,
        ]);

        return ['success' => true, 'task_id' => $task->id, 'title' => $task->title];
    }

    private function actionCreateLead(array $config, array $payload, Business $business): array
    {
        $name  = $this->render($config['lead_name']  ?? '', $payload);
        $email = $this->render($config['lead_email'] ?? '', $payload);
        $phone = $this->render($config['lead_phone'] ?? '', $payload);

        if (empty($name)) {
            return ['success' => false, 'error' => 'Lead name is empty after rendering template.'];
        }

        // Use first project for this business, or create none (stage_id nullable)
        $project = Project::where('business_id', $business->id)->orderBy('id')->first();

        $lead = Lead::create([
            'business_id' => $business->id,
            'project_id'  => $project?->id,
            'name'        => $name,
            'email'       => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
            'phone'       => $phone ?: null,
            // So CRM lead intake's duplicate check finds this lead too
            'normalized_phone' => app(\Modules\CRM\Services\CrmSettingsService::class)->normalizePhone($business, $phone),
            'source'      => 'automation',
        ]);

        return ['success' => true, 'lead_id' => $lead->id, 'name' => $lead->name];
    }

    private function actionDeductStock(array $config, array $payload, Business $business): array
    {
        $sku = trim($this->render($config['product_sku'] ?? '', $payload));
        $qty = (float) $this->render((string) ($config['qty'] ?? '1'), $payload);

        if ($sku === '') {
            return ['success' => false, 'error' => 'Product SKU is empty.'];
        }
        if ($qty <= 0) {
            return ['success' => false, 'error' => 'Quantity must be greater than zero.'];
        }

        $product = Product::where('business_id', $business->id)
            ->where('sku', $sku)
            ->first();

        if (!$product) {
            return ['success' => false, 'error' => "Product with SKU '{$sku}' not found."];
        }

        $before = (float) $product->stock_quantity;
        $after  = max(0.0, round($before - $qty, 3));

        Product::where('id', $product->id)->update(['stock_quantity' => $after]);
        // A query update skips model events, so fire stock.low / stock.out here
        \Modules\Developers\Support\StockLevelEvents::changed($product, $before, $after);

        return [
            'success'     => true,
            'product_id'  => $product->id,
            'sku'         => $sku,
            'qty_deducted' => $qty,
            'qty_before'  => $before,
            'qty_after'   => $after,
        ];
    }

    private function actionAiSendEmail(array $config, array $payload, Business $business): array
    {
        $to       = $this->render($config['to']        ?? '', $payload);
        $subject  = $this->render($config['subject']   ?? 'Message from ' . $business->name, $payload);
        $prompt   = $this->render($config['ai_prompt'] ?? '', $payload);

        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => "Invalid email address: {$to}"];
        }
        if (empty($prompt)) {
            return ['success' => false, 'error' => 'AI prompt is empty.'];
        }

        $apiKey = (string) config('aibot.gemini.api_key', '');
        if ($apiKey === '') {
            return ['success' => false, 'error' => 'GEMINI_API_KEY is not configured.'];
        }

        $gemini  = app(GeminiGenerateContentClient::class);
        $resp    = $gemini->generate([
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $prompt]]],
            ],
            'generationConfig' => ['temperature' => 0.7, 'maxOutputTokens' => 800],
        ]);

        if (!$resp->successful()) {
            return ['success' => false, 'error' => 'Gemini API error: ' . $resp->status()];
        }

        $generated = $resp->json('candidates.0.content.parts.0.text') ?? '';
        if (empty($generated)) {
            return ['success' => false, 'error' => 'Gemini returned empty content.'];
        }

        $bodyHtml = nl2br(htmlspecialchars($generated, ENT_QUOTES, 'UTF-8'));
        $result   = $this->mailer->send($business, new AutomationMail($subject, $bodyHtml), $to);

        return array_merge($result, ['ai_generated' => true, 'prompt_length' => strlen($prompt)]);
    }

    private function actionAiWhatsappMessage(array $config, array $payload, Business $business): array
    {
        $to     = trim($this->render($config['whatsapp_to']     ?? '', $payload));
        $prompt = trim($this->render($config['whatsapp_prompt'] ?? '', $payload));

        if ($to === '') {
            return ['success' => false, 'error' => 'Recipient phone number is empty.'];
        }
        if ($prompt === '') {
            return ['success' => false, 'error' => 'AI prompt is empty.'];
        }

        $phoneNumberId = (string) scope_setting($business, 'whatsapp_phone_number_id', '');
        $accessToken   = (string) scope_setting($business, 'whatsapp_access_token', '');

        if ($phoneNumberId === '' || $accessToken === '') {
            return ['success' => false, 'error' => 'WhatsApp credentials not configured (whatsapp_phone_number_id / whatsapp_access_token).'];
        }

        $apiKey = (string) config('aibot.gemini.api_key', '');
        if ($apiKey === '') {
            return ['success' => false, 'error' => 'GEMINI_API_KEY is not configured.'];
        }

        $gemini = app(GeminiGenerateContentClient::class);
        $resp   = $gemini->generate([
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $prompt]]],
            ],
            'generationConfig' => ['temperature' => 0.7, 'maxOutputTokens' => 500],
        ]);

        if (!$resp->successful()) {
            return ['success' => false, 'error' => 'Gemini API error: ' . $resp->status()];
        }

        $generated = $resp->json('candidates.0.content.parts.0.text') ?? '';
        if (empty($generated)) {
            return ['success' => false, 'error' => 'Gemini returned empty content.'];
        }

        // Strip HTML tags — WhatsApp plain-text only
        $message = strip_tags(html_entity_decode($generated, ENT_QUOTES, 'UTF-8'));

        $result = app(WhatsappSenderService::class)->send($to, $message, $phoneNumberId, $accessToken);

        return array_merge($result, ['ai_generated' => true, 'prompt_length' => strlen($prompt)]);
    }

    /**
     * Generates text via Gemini from a prompt and stores it under a named
     * variable in the payload (no send/side effect) — downstream nodes can
     * reference it as {{output_var}} in their own template fields.
     */
    private function actionAiGenerate(array $config, array $payload, Business $business): array
    {
        $prompt    = trim($this->render($config['ai_generate_prompt'] ?? '', $payload));
        $outputVar = $this->sanitizeVarName($config['ai_generate_output_var'] ?? 'ai_output');

        if ($prompt === '') {
            return ['success' => false, 'error' => 'AI prompt is empty.'];
        }

        $apiKey = (string) config('aibot.gemini.api_key', '');
        if ($apiKey === '') {
            return ['success' => false, 'error' => 'GEMINI_API_KEY is not configured.'];
        }

        $gemini = app(GeminiGenerateContentClient::class);
        $resp   = $gemini->generate([
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $prompt]]],
            ],
            'generationConfig' => ['temperature' => 0.7, 'maxOutputTokens' => 800],
        ]);

        if (!$resp->successful()) {
            return ['success' => false, 'error' => 'Gemini API error: ' . $resp->status()];
        }

        $generated = $resp->json('candidates.0.content.parts.0.text') ?? '';
        if (empty($generated)) {
            return ['success' => false, 'error' => 'Gemini returned empty content.'];
        }

        return ['success' => true, 'output' => $generated, 'output_var' => $outputVar];
    }

    private function actionSendNotification(array $config, array $payload, Business $business): array
    {
        $title   = $this->render($config['notif_title']   ?? 'Automation Alert', $payload);
        $message = $this->render($config['message']       ?? '', $payload);

        if (empty($message)) {
            return ['success' => false, 'error' => 'Notification message is empty.'];
        }

        $notif = app(PosNotificationService::class)->notifyAutomation(
            $business,
            $this->currentFlowId,
            $title ?: 'Automation Alert',
            $message,
            $payload,
        );

        return ['success' => true, 'notification_id' => $notif->id, 'title' => $notif->title];
    }

    private function evaluateCondition(array $config, array $payload): bool
    {
        $field  = $this->stripPlaceholderBraces($config['field'] ?? '');
        $op     = $config['op']    ?? 'eq';
        $value  = $config['value'] ?? '';
        $actual = $this->dotGet($payload, $field);

        return match ($op) {
            'eq'       => (string) $actual === (string) $value,
            'neq'      => (string) $actual !== (string) $value,
            'gt'       => is_numeric($actual) && is_numeric($value) && (float) $actual >  (float) $value,
            'lt'       => is_numeric($actual) && is_numeric($value) && (float) $actual <  (float) $value,
            'contains' => str_contains((string) $actual, (string) $value),
            default    => false,
        };
    }

    /**
     * Replace {{dot.path}} placeholders with values from the payload.
     */
    private function render(string $template, array $payload): string
    {
        return preg_replace_callback('/\{\{([^}]+)\}\}/', function ($m) use ($payload) {
            return (string) ($this->dotGet($payload, trim($m[1])) ?? $m[0]);
        }, $template);
    }

    /**
     * The trigger's "View sample data" panel copies variables as {{lead.stage_name}},
     * and users paste that straight into the Condition's Field/Variable box — so accept
     * both that form and a bare dot path (lead.stage_name).
     */
    private function stripPlaceholderBraces(string $field): string
    {
        $field = trim($field);
        if (str_starts_with($field, '{{') && str_ends_with($field, '}}')) {
            $field = trim(substr($field, 2, -2));
        }
        return $field;
    }

    /**
     * Turn a user-typed "Save Output As" field into a safe payload key
     * (lowercase, alnum + underscore only) so it can be used as {{var}}.
     */
    private function sanitizeVarName(string $name): string
    {
        $name = strtolower(trim($name));
        $name = preg_replace('/[^a-z0-9_]+/', '_', $name);
        $name = trim($name, '_');
        return $name !== '' ? $name : 'ai_output';
    }

    private function dotGet(array $data, string $path): mixed
    {
        $cursor = $data;
        foreach (explode('.', $path) as $key) {
            if (!is_array($cursor) || !array_key_exists($key, $cursor)) {
                return null;
            }
            $cursor = $cursor[$key];
        }
        return $cursor;
    }
}
