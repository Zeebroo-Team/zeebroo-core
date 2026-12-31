<?php

namespace Modules\Pos\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Modules\Account\Models\Investment;
use Modules\Account\Models\Property;
use Modules\Account\Services\BillService;
use Modules\Account\Services\InvestmentService;
use Modules\Account\Services\LoanService;
use Modules\Account\Services\RentalService;
use Modules\Business\Models\Business;
use Modules\Business\Models\BusinessMember;
use Modules\Hotel\Services\HotelNotificationService;
use Modules\Payment\Models\Payment;
use Modules\Pos\Models\PosNotification;
use Modules\Pos\Models\Sale;
use Modules\Product\Models\Product;
use Modules\ProjectManage\Models\InboxMessage;
use Modules\ProjectManage\Models\InboxThread;
use Modules\ProjectManage\Models\Project;
use Modules\ProjectManage\Models\Task;
use Modules\ProjectManage\Models\TaskDeleteRequest;
use Modules\Purchase\Models\ChequePayment;
use Modules\Purchase\Models\Purchase;
use Modules\Restaurant\Models\MenuItem;
use Modules\Restaurant\Services\IngredientExpiryService;
use Modules\Restaurant\Services\OutsourceStockService;

class PosNotificationService
{
    private const LOW_STOCK_THRESHOLD = 5;

    private const RENEWAL_REMINDER_DAYS = 7;

    private const SYNC_THROTTLE_SECONDS = 300;

    private const STOCK_SUMMARY_MAX_ITEMS = 300;

    private const STOCK_OUT_SUMMARY_REF_ID = 1;

    private const STOCK_LOW_SUMMARY_REF_ID = 2;

    public function __construct(
        private readonly BillService $bills,
        private readonly LoanService $loans,
        private readonly RentalService $rentals,
        private readonly InvestmentService $investments,
    ) {
    }

    /** @param string|null $tz timezone of the PC that asks; hotel alerts come at an hour of the day */
    public function syncForBusiness(Business $business, ?string $tz = null): void
    {
        app(HotelNotificationService::class)->sync($business, $tz); // has its own, shorter wait

        Cache::remember("pos_notif_synced_{$business->id}", self::SYNC_THROTTLE_SECONDS, function () use ($business) {
            $this->syncStockNotifications($business);
            $this->syncFinanceOverdueNotifications($business);
            $this->syncPurchaseOrderOverdueNotifications($business);
            $this->syncChequeOverdueNotifications($business);
            $this->syncCreditSaleOverdueNotifications($business);
            $this->syncSubscriptionRenewalNotifications($business);
            $this->syncOutsourcedDishNotifications($business);
            $this->syncIngredientExpiryNotifications($business);

            return true;
        });
    }

    /**
     * @param string[]|null $types only these types (null = all)
     * @param string[]|null $hidden types this person may not see (null = look it up)
     * @return array{data: array<int, array<string, mixed>>, unread_count: int}
     */
    public function list(Business $business, ?string $status = null, int $limit = 50, ?int $userId = null, ?array $types = null, ?array $hidden = null): array
    {
        $hidden ??= $this->hiddenTypes($business, $userId);
        $query = $this->visible($business, $userId, $types, $hidden)
            ->notDismissed()
            ->orderByDesc('created_at');

        if ($status === 'unread') {
            $query->unread();
        } elseif ($status === 'read') {
            $query->readOnly();
        }

        $notifications = $query->limit($limit)->get();
        $unreadCount = $this->visible($business, $userId, $types, $hidden)->notDismissed()->unread()->count();

        return [
            'data' => $notifications->map(fn (PosNotification $n) => $this->format($n) + ['mine' => $userId !== null && (int) ($n->payload['user_id'] ?? 0) === $userId])->all(), // mine: made by this user
            'unread_count' => $unreadCount,
        ];
    }

    public function markRead(Business $business, int $id, ?int $userId = null): bool
    {
        return (bool) $this->visible($business, $userId)
            ->whereKey($id)
            ->update(['read_at' => now()]);
    }

    public function markUnread(Business $business, int $id, ?int $userId = null): bool
    {
        return (bool) $this->visible($business, $userId)
            ->whereKey($id)
            ->update(['read_at' => null]);
    }

    /** @param string[]|null $types only these types (null = all) */
    public function markAllRead(Business $business, ?int $userId = null, ?array $types = null, ?array $hidden = null): int
    {
        return $this->visible($business, $userId, $types, $hidden ?? $this->hiddenTypes($business, $userId))
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function delete(Business $business, int $id, ?int $userId = null): bool
    {
        // Soft-dismiss rather than hard-delete: condition-based notifications
        // (stock, overdue bills, etc.) are re-synced periodically, and without
        // this the sync would just recreate the same alert a few minutes later.
        // upsert() checks dismissed_at and only resurfaces the notification if
        // its underlying condition has materially changed.
        return (bool) $this->visible($business, $userId)
            ->whereKey($id)
            ->update(['dismissed_at' => now()]);
    }

    /** @param string[]|null $types only these types (null = all) */
    public function clearAll(Business $business, ?int $userId = null, ?array $types = null, ?array $hidden = null): int
    {
        return $this->visible($business, $userId, $types, $hidden ?? $this->hiddenTypes($business, $userId))->delete();
    }

    /** @return array<string, mixed> */
    public function getSettings(Business $business): array
    {
        return [
            'large_sale_threshold' => $business->getSetting('pos_notifications.large_sale_threshold'),
        ];
    }

    /** @param array<string, mixed> $data */
    public function updateSettings(Business $business, array $data): void
    {
        if (array_key_exists('large_sale_threshold', $data)) {
            $value = $data['large_sale_threshold'];
            $business->setSetting(
                'pos_notifications.large_sale_threshold',
                $value === null || $value === '' ? null : (float) $value,
            );
        }
    }

    // ---- Event-based notifications (fired once, at the point of action) ----

    /** @param array<string, mixed> $payload */
    public function notifyAutomation(Business $business, ?int $flowId, string $title, string $message, array $payload): PosNotification
    {
        return PosNotification::create([
            'business_id' => $business->id,
            'branch_id' => null,
            'type' => PosNotification::TYPE_AUTOMATION,
            'title' => $title,
            'message' => $message,
            'reference_type' => null,
            'reference_id' => null,
            'payload' => ['flow_id' => $flowId, 'trigger_payload' => $payload],
        ]);
    }

    public function notifyPurchaseOrderReceived(Purchase $purchase): void
    {
        $this->upsert(
            business: $purchase->business,
            branchId: $purchase->branch_id !== null ? (int) $purchase->branch_id : null,
            type: PosNotification::TYPE_PURCHASE_ORDER_RECEIVED,
            referenceType: 'purchase',
            referenceId: (int) $purchase->id,
            title: 'Purchase order received',
            message: "Purchase order {$purchase->po_number} has been received.",
            payload: ['purchase_id' => $purchase->id, 'po_number' => $purchase->po_number],
        );
    }

    public function notifyLargeSale(Business $business, Sale $sale): void
    {
        $threshold = $business->getSetting('pos_notifications.large_sale_threshold');
        if ($threshold === null || $threshold === '' || (float) $sale->total < (float) $threshold) {
            return;
        }

        $this->upsert(
            business: $business,
            branchId: $sale->branch_id !== null ? (int) $sale->branch_id : null,
            type: PosNotification::TYPE_SALE_LARGE,
            referenceType: 'sale',
            referenceId: (int) $sale->id,
            title: 'Large sale',
            message: "Sale {$sale->sale_number} totalled ".number_format((float) $sale->total, 2).'.',
            payload: ['sale_id' => $sale->id, 'sale_number' => $sale->sale_number, 'total' => (float) $sale->total],
        );
    }

    public function notifyPaymentSucceeded(Business $business, Payment $payment): void
    {
        $plan = $payment->package?->name ?? 'subscription';

        $this->upsert(
            business: $business,
            branchId: null,
            type: PosNotification::TYPE_PAYMENT_SUCCEEDED,
            referenceType: 'payment',
            referenceId: (int) $payment->id,
            title: 'Payment successful',
            message: "Your payment of ".number_format((float) $payment->amount, 2)." ".strtoupper($payment->currency)." for {$plan} was successful.",
            payload: [
                'payment_id' => $payment->id,
                'amount' => (float) $payment->amount,
                'currency' => $payment->currency,
                'plan' => $plan,
                'paid_at' => $payment->paid_at?->toIso8601String(),
            ],
        );
    }

    public function notifyPaymentFailed(Business $business, Payment $payment): void
    {
        $plan = $payment->package?->name ?? 'subscription';

        $this->upsert(
            business: $business,
            branchId: null,
            type: PosNotification::TYPE_PAYMENT_FAILED,
            referenceType: 'payment',
            referenceId: (int) $payment->id,
            title: 'Payment failed',
            message: $payment->failure_reason ?: "Your payment for {$plan} could not be processed.",
            payload: [
                'payment_id' => $payment->id,
                'amount' => (float) $payment->amount,
                'currency' => $payment->currency,
                'plan' => $plan,
                'failure_reason' => $payment->failure_reason,
            ],
        );
    }

    /**
     * Tells each newly added team member they were added to the project.
     * The person who added them is skipped — they already know.
     *
     * @param int[] $userIds
     */
    public function notifyProjectMembersAdded(Project $project, array $userIds, ?int $actorId = null): void
    {
        $actor = $actorId ? User::find($actorId)?->name : null;

        foreach ($this->recipients($userIds, $actorId) as $userId) {
            $this->createForUser(
                business: $project->business,
                userId: $userId,
                type: PosNotification::TYPE_PROJECT_MEMBER_ADDED,
                referenceType: 'project',
                referenceId: (int) $project->id,
                title: 'Added to a project',
                message: ($actor ? "{$actor} added you to" : 'You were added to')." the project \"{$project->name}\".",
                payload: ['project_id' => $project->id, 'project_name' => $project->name],
            );
        }
    }

    /**
     * Tells each newly assigned user about the task — including someone who assigns
     * it to themselves, so it still shows up in their notifications.
     *
     * @param int[] $userIds
     */
    public function notifyTaskAssigned(Task $task, array $userIds, ?int $actorId = null): void
    {
        $project = $task->project;
        $actor = $actorId ? User::find($actorId)?->name : null;
        $due = $task->due_date ? ' Due '.$task->due_date->toFormattedDateString().'.' : '';

        foreach ($this->recipients($userIds, null) as $userId) {
            $by = match (true) {
                $userId === (int) $actorId => 'You assigned yourself',
                $actor !== null => "{$actor} assigned you",
                default => 'You were assigned',
            };

            $this->createForUser(
                business: $project->business,
                userId: $userId,
                type: PosNotification::TYPE_TASK_ASSIGNED,
                referenceType: 'task',
                referenceId: (int) $task->id,
                title: 'Task assigned to you',
                message: "{$by} \"{$task->title}\" in {$project->name}.{$due}",
                payload: [
                    'task_id' => $task->id,
                    'task_title' => $task->title,
                    'project_id' => $project->id,
                    'project_name' => $project->name,
                    'due_date' => $task->due_date?->toDateString(),
                ],
            );
        }
    }

    /**
     * Tells each recipient about a new My Projects inbox message. One row per thread,
     * re-surfaced (unread) on every new message instead of stacking duplicates.
     *
     * @param int[] $userIds
     */
    public function notifyInboxMessage(InboxThread $thread, InboxMessage $message, array $userIds, ?int $actorId = null): void
    {
        $sender  = $actorId ? (User::find($actorId)?->name ?? 'A teammate') : 'A teammate';
        $snippet = mb_strimwidth(preg_replace('/\s+/', ' ', trim($message->body)), 0, 120, '…');

        foreach ($this->recipients($userIds, $actorId) as $userId) {
            $this->createForUser(
                business: $thread->business,
                userId: $userId,
                type: PosNotification::TYPE_INBOX_MESSAGE,
                referenceType: 'inbox_thread',
                referenceId: (int) $thread->id,
                title: "New message from {$sender}",
                message: "{$thread->subject} - {$snippet}",
                payload: ['thread_id' => $thread->id, 'message_id' => $message->id, 'subject' => $thread->subject],
            );
        }
    }

    /**
     * A customer sent a complaint from the public page, or wrote again in one. One row per
     * complaint for the whole business, re-surfaced (unread, on top) on every new customer
     * message instead of stacking - like a chat thread in a messaging app.
     */
    public function notifyPageComplaint(\Modules\Business\Models\BusinessPageComplaint $complaint, bool $isNew, string $text): void
    {
        $business = $complaint->business;
        if (! $business) {
            return;
        }
        $name    = $complaint->customer_name ?: 'A customer';
        $snippet = mb_strimwidth(preg_replace('/\s+/', ' ', trim($text)), 0, 120, '...');

        $this->upsert(
            business: $business,
            branchId: null,
            type: PosNotification::TYPE_PAGE_COMPLAINT,
            referenceType: 'business_page_complaint',
            referenceId: (int) $complaint->id,
            title: $isNew ? "New complaint from {$name}" : "New message from {$name}",
            message: "{$complaint->subject} - {$snippet}",
            payload: ['complaint_id' => (int) $complaint->id, 'subject' => $complaint->subject, 'at' => now()->toIso8601String()],
        );

        // A new message makes an already read row unread again and moves it to the top
        PosNotification::query()
            ->where('business_id', $business->id)
            ->where('type', PosNotification::TYPE_PAGE_COMPLAINT)
            ->where('reference_type', 'business_page_complaint')
            ->where('reference_id', $complaint->id)
            ->update(['read_at' => null, 'dismissed_at' => null, 'created_at' => now()]);
    }

    /**
     * A developer webhook turned itself off after too many failed sends.
     * One row per webhook: turned off again later, it comes back unread on top.
     */
    public function notifyWebhookDisabled(Business $business, \Modules\Developers\Models\Webhook $hook): void
    {
        $reason = $hook->last_error ?: 'Your server did not accept the events.';

        $this->upsert(
            business: $business,
            branchId: null,
            type: PosNotification::TYPE_WEBHOOK_DISABLED,
            referenceType: 'developer_webhook',
            referenceId: (int) $hook->id,
            title: "Webhook \"{$hook->name}\" was turned off",
            message: "{$hook->failure_count} sends in a row failed. Last reason: {$reason}",
            payload: [
                'webhook_id'  => (int) $hook->id,
                'url'         => $hook->url,
                'last_error'  => $hook->last_error,
                'disabled_at' => $hook->disabled_at?->toIso8601String(),
            ],
        );

        PosNotification::query()
            ->where('business_id', $business->id)
            ->where('type', PosNotification::TYPE_WEBHOOK_DISABLED)
            ->where('reference_type', 'developer_webhook')
            ->where('reference_id', $hook->id)
            ->update(['read_at' => null, 'dismissed_at' => null, 'created_at' => now()]);
    }

    /**
     * The nightly loan deduction skipped an instalment because the account was short.
     * One row per loan. A new due date brings it back unread on top; the same date
     * again (next night's retry) leaves it as the user left it.
     */
    public function notifyLoanDeductionSkipped(
        Business $business,
        \Modules\Account\Models\Loan $loan,
        \Carbon\CarbonInterface $due,
        float $amount,
        ?\Modules\Account\Models\Account $account,
    ): void {
        $accountName = $account?->account_name ?: 'the account';
        $dueLabel    = $due->format('d M Y');

        $existing = PosNotification::query()
            ->where('business_id', $business->id)
            ->where('type', PosNotification::TYPE_LOAN_DEDUCTION_SKIPPED)
            ->where('reference_type', 'loan')
            ->where('reference_id', $loan->id)
            ->first();
        $sameDate = $existing && ($existing->payload['due_date'] ?? null) === $due->toDateString();

        $this->upsert(
            business: $business,
            branchId: null,
            type: PosNotification::TYPE_LOAN_DEDUCTION_SKIPPED,
            referenceType: 'loan',
            referenceId: (int) $loan->id,
            title: "Loan payment skipped: {$loan->name}",
            message: 'The instalment of '.number_format($amount, 2)." due {$dueLabel} was not taken from {$accountName} because it does not have enough money. Add money to the account and it will be taken on the next run, or pay it by hand.",
            payload: [
                'loan_id'    => (int) $loan->id,
                'account_id' => $account?->id,
                'due_date'   => $due->toDateString(),
                'amount'     => round($amount, 2),
            ],
        );

        if (! $sameDate) {
            PosNotification::query()
                ->where('business_id', $business->id)
                ->where('type', PosNotification::TYPE_LOAN_DEDUCTION_SKIPPED)
                ->where('reference_type', 'loan')
                ->where('reference_id', $loan->id)
                ->update(['read_at' => null, 'dismissed_at' => null, 'created_at' => now()]);
        }
    }

    /** Every due instalment of this loan has now been taken: the skipped notice goes away. */
    public function clearLoanDeductionSkipped(Business $business, \Modules\Account\Models\Loan $loan): void
    {
        PosNotification::query()
            ->where('business_id', $business->id)
            ->where('type', PosNotification::TYPE_LOAN_DEDUCTION_SKIPPED)
            ->where('reference_type', 'loan')
            ->where('reference_id', $loan->id)
            ->delete();
    }

    /** Asks the task owner to approve or reject a teammate's request to delete the task. */
    public function notifyTaskDeleteRequested(TaskDeleteRequest $request): void
    {
        $task = $request->task;
        $project = $task->project;
        $requester = $request->requester?->name ?? 'A teammate';
        $reason = filled($request->reason) ? ' Reason: '.mb_strimwidth($request->reason, 0, 120, '…') : '';

        $this->createForUser(
            business: $project->business,
            userId: (int) $request->owner_id,
            type: PosNotification::TYPE_TASK_DELETE_REQUESTED,
            referenceType: 'task_delete_request',
            referenceId: (int) $request->id,
            title: 'Task delete request',
            message: "{$requester} asked to delete \"{$task->title}\" in {$project->name}.{$reason}",
            payload: [
                'request_id' => $request->id,
                'task_id' => $task->id,
                'task_title' => $task->title,
                'project_id' => $project->id,
                'project_name' => $project->name,
            ],
        );
    }

    /**
     * Tells the requester whether the owner approved (task deleted) or rejected their
     * delete request, and marks the owner's own request notification as read.
     */
    public function notifyTaskDeleteDecided(TaskDeleteRequest $request, Task $task, bool $approved): void
    {
        $project = $task->project;
        $owner = $request->owner?->name ?? 'The task owner';

        PosNotification::query()
            ->where('type', PosNotification::TYPE_TASK_DELETE_REQUESTED)
            ->where('reference_type', 'task_delete_request')
            ->where('reference_id', $request->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $this->createForUser(
            business: $project->business,
            userId: (int) $request->requested_by,
            type: PosNotification::TYPE_TASK_DELETE_DECIDED,
            referenceType: 'task_delete_request',
            referenceId: (int) $request->id,
            title: $approved ? 'Delete request approved' : 'Delete request rejected',
            message: $approved
                ? "{$owner} approved your request - \"{$task->title}\" in {$project->name} was deleted."
                : "{$owner} rejected your request to delete \"{$task->title}\" in {$project->name}.",
            payload: [
                'request_id' => $request->id,
                'approved' => $approved,
                'task_id' => $approved ? null : $task->id,
                'task_title' => $task->title,
                'project_id' => $project->id,
                'project_name' => $project->name,
            ],
        );
    }

    // ---- Sync (condition-based notifications, auto-clear when the condition resolves) ----

    private function syncStockNotifications(Business $business): void
    {
        // One-time cleanup of the old per-product notification rows this used to create.
        PosNotification::query()
            ->where('business_id', $business->id)
            ->whereIn('type', [PosNotification::TYPE_STOCK_OUT, PosNotification::TYPE_STOCK_LOW])
            ->where('reference_type', 'product')
            ->delete();

        $products = Product::query()
            ->where('business_id', $business->id)
            ->where('stock_quantity', '<=', self::LOW_STOCK_THRESHOLD)
            ->orderBy('stock_quantity')
            ->orderBy('name')
            ->get(['id', 'name', 'stock_quantity']);

        $out = $products->filter(fn (Product $p) => (float) $p->stock_quantity <= 0)->values();
        $low = $products->filter(fn (Product $p) => (float) $p->stock_quantity > 0)->values();

        $this->upsertStockSummary(
            $business,
            PosNotification::TYPE_STOCK_OUT,
            self::STOCK_OUT_SUMMARY_REF_ID,
            $out,
            'out of stock',
        );
        $this->upsertStockSummary(
            $business,
            PosNotification::TYPE_STOCK_LOW,
            self::STOCK_LOW_SUMMARY_REF_ID,
            $low,
            'low on stock',
        );
    }

    /** Outsourced restaurant dishes: running low, or on their last day (longer lasting ones a day earlier). */
    private function syncOutsourcedDishNotifications(Business $business): void
    {
        $stock = app(OutsourceStockService::class);
        $stock->levels($business); // moves expired food to Wastage first

        $dishes = MenuItem::where('business_id', $business->id)->outsourcedStock()->orderBy('outsource_stock')->orderBy('name')->get();

        $low = $dishes->filter(fn (MenuItem $m) => $m->outsource_low_stock !== null && (float) $m->outsource_stock <= (float) $m->outsource_low_stock)
            ->map(fn (MenuItem $m) => ['menu_item_id' => (int) $m->id, 'name' => $m->name, 'quantity' => (float) $m->outsource_stock])->values()->all();
        $this->upsertDishes(
            $business, PosNotification::TYPE_OUTSOURCE_LOW, 1, $low,
            fn (int $n) => $n === 1 ? "{$low[0]['name']} is low" : "{$n} outsourced items are low",
            fn (array $r) => $r['name'] . ': ' . ($r['quantity'] > 0 ? $this->plainNumber($r['quantity']) : 'none') . ' left',
        );

        $today    = $stock->today($business);
        $batches  = $dishes->isEmpty() ? collect() : $stock->openBatches($business);
        $expiring = $dishes->map(function (MenuItem $m) use ($batches, $today) {
            $soon = ($batches->get($m->id) ?? collect())->filter(function ($b) use ($today) {
                $early = $b->expires_on && $b->received_on->diffInDays($b->expires_on) > 1 ? 1 : 0;

                return $b->expires_on && $b->expires_on->copy()->subDays($early)->toDateString() <= $today;
            });

            return $soon->isEmpty() ? null : [
                'menu_item_id' => (int) $m->id,
                'name'         => $m->name,
                'quantity'     => round((float) $soon->sum('quantity_remaining'), 3),
                'last_day'     => $soon->map(fn ($b) => $b->expires_on->toDateString())->min(),
            ];
        })->filter()->sortBy('last_day')->values()->all();
        $this->upsertDishes(
            $business, PosNotification::TYPE_OUTSOURCE_EXPIRING, 2, $expiring,
            fn (int $n) => $n === 1 ? "{$expiring[0]['name']} expires soon" : "{$n} outsourced items expire soon",
            fn (array $r) => "{$this->plainNumber($r['quantity'])} x {$r['name']} (last day " . ($r['last_day'] <= $today ? 'today' : 'tomorrow') . ')',
        );
    }

    /** @param list<array{menu_item_id: int, name: string, quantity: float}> $rows everything that expired after that day */
    public function notifyOutsourceExpired(Business $business, string $day, array $rows): void
    {
        $this->upsertDishes(
            $business, PosNotification::TYPE_OUTSOURCE_EXPIRED, (int) str_replace('-', '', $day), $rows,
            fn (int $n) => $n === 1 ? "{$rows[0]['name']} expired" : "{$n} outsourced items expired",
            fn (array $r) => "{$this->plainNumber($r['quantity'])} x {$r['name']}",
            ' Moved to Wastage.',
        );
    }

    /** Restaurant ingredients: close to their last day, or expired and still in stock. */
    private function syncIngredientExpiryNotifications(Business $business): void
    {
        $expiry = app(IngredientExpiryService::class);
        $expiry->expire($business);
        ['soon' => $soon, 'expired' => $expired] = $expiry->alerts($business);

        $this->upsertDishes(
            $business, PosNotification::TYPE_INGREDIENT_EXPIRING, 3, $soon,
            fn (int $n) => $n === 1 ? "{$soon[0]['name']} expires soon" : "{$n} ingredients expire soon",
            fn (array $r) => $this->ingredientLine($r) . ' (last day ' . date('j M', strtotime($r['last_day'])) . ')',
        );
        $this->upsertDishes(
            $business, PosNotification::TYPE_INGREDIENT_CHECK, 4, $expired,
            fn (int $n) => $n === 1 ? "{$expired[0]['name']} is expired" : "{$n} ingredients are expired",
            fn (array $r) => $this->ingredientLine($r),
            ' Still in your stock. Check it, then move it to Wastage in Inventory, under Ingredients.',
        );
    }

    /** @param list<array{name: string, unit: string, quantity: float}> $rows everything that expired after that day */
    public function notifyIngredientsExpired(Business $business, string $day, array $rows): void
    {
        $this->upsertDishes(
            $business, PosNotification::TYPE_INGREDIENT_EXPIRED, (int) str_replace('-', '', $day), $rows,
            fn (int $n) => $n === 1 ? "{$rows[0]['name']} expired" : "{$n} ingredients expired",
            fn (array $r) => $this->ingredientLine($r),
            ' Moved to Wastage.',
        );
    }

    /** "4 kg Cabbage" */
    private function ingredientLine(array $row): string
    {
        return $this->plainNumber($row['quantity']) . " {$row['unit']} {$row['name']}";
    }

    /** One notification for a list of dishes; none when the list is empty. */
    private function upsertDishes(Business $business, string $type, int $referenceId, array $rows, callable $title, callable $line, string $end = ''): void
    {
        if ($rows === []) {
            PosNotification::query()->where('business_id', $business->id)->where('type', $type)
                ->where('reference_type', 'outsource_summary')->where('reference_id', $referenceId)->delete();

            return;
        }

        $count = count($rows);
        $this->upsert(
            business: $business,
            branchId: null,
            type: $type,
            referenceType: 'outsource_summary',
            referenceId: $referenceId,
            title: $title($count),
            message: implode(', ', array_map($line, array_slice($rows, 0, 3))) . ($count > 3 ? ' and ' . ($count - 3) . ' more' : '') . '.' . $end,
            payload: ['total' => $count, 'items' => array_slice($rows, 0, self::STOCK_SUMMARY_MAX_ITEMS)],
        );
    }

    /** "8" or "2.5" */
    private function plainNumber(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.');
    }

    /** @param \Illuminate\Support\Collection<int, Product> $items */
    private function upsertStockSummary(Business $business, string $type, int $sentinelRefId, $items, string $label): void
    {
        if ($items->isEmpty()) {
            PosNotification::query()
                ->where('business_id', $business->id)
                ->where('type', $type)
                ->where('reference_type', 'stock_summary')
                ->delete();

            return;
        }

        $count = $items->count();
        $names = $items->take(3)->pluck('name')->implode(', ');
        $extra = $count > 3 ? ' and '.($count - 3).' more' : '';

        $this->upsert(
            business: $business,
            branchId: null,
            type: $type,
            referenceType: 'stock_summary',
            referenceId: $sentinelRefId,
            title: $count === 1 ? "1 product {$label}" : "{$count} products {$label}",
            message: "{$names}{$extra}.",
            payload: [
                'total' => $count,
                'products' => $items->take(self::STOCK_SUMMARY_MAX_ITEMS)->map(fn (Product $p) => [
                    'product_id' => $p->id,
                    'product_name' => $p->name,
                    'stock_quantity' => (float) $p->stock_quantity,
                ])->values()->all(),
            ],
        );
    }

    private function syncFinanceOverdueNotifications(Business $business): void
    {
        $overdueBillIds = [];
        foreach ($business->bills()->with('ledgerTransactions')->get() as $bill) {
            if (! $this->bills->billHasOverduePayments($bill)) {
                continue;
            }
            $overdueBillIds[] = $bill->id;
            $this->upsert(
                business: $business,
                branchId: $bill->branch_id !== null ? (int) $bill->branch_id : null,
                type: PosNotification::TYPE_BILL_OVERDUE,
                referenceType: 'bill',
                referenceId: (int) $bill->id,
                title: 'Bill overdue',
                message: "Bill \"{$bill->name}\" has an overdue payment.",
                payload: ['bill_id' => $bill->id, 'name' => $bill->name],
            );
        }
        $this->prune((int) $business->id, PosNotification::TYPE_BILL_OVERDUE, 'bill', $overdueBillIds);

        $overdueLoanIds = [];
        foreach ($business->loans()->with('ledgerTransactions')->get() as $loan) {
            if (! $this->loans->loanHasOverduePayments($loan)) {
                continue;
            }
            $overdueLoanIds[] = $loan->id;
            $this->upsert(
                business: $business,
                branchId: null,
                type: PosNotification::TYPE_LOAN_OVERDUE,
                referenceType: 'loan',
                referenceId: (int) $loan->id,
                title: 'Loan overdue',
                message: "Loan \"{$loan->name}\" has an overdue installment.",
                payload: ['loan_id' => $loan->id, 'name' => $loan->name],
            );
        }
        $this->prune((int) $business->id, PosNotification::TYPE_LOAN_OVERDUE, 'loan', $overdueLoanIds);

        $overdueRentalIds = [];
        foreach ($business->rentals()->with('ledgerTransactions')->get() as $rental) {
            if (! $this->rentals->rentalHasOverduePayments($rental)) {
                continue;
            }
            $overdueRentalIds[] = $rental->id;
            $label = $rental->purpose ?: ($rental->property_type ?: 'Rental');
            $this->upsert(
                business: $business,
                branchId: $rental->branch_id !== null ? (int) $rental->branch_id : null,
                type: PosNotification::TYPE_RENTAL_OVERDUE,
                referenceType: 'rental',
                referenceId: (int) $rental->id,
                title: 'Rental overdue',
                message: "Rental \"{$label}\" has an overdue payment.",
                payload: ['rental_id' => $rental->id, 'name' => $label],
            );
        }
        $this->prune((int) $business->id, PosNotification::TYPE_RENTAL_OVERDUE, 'rental', $overdueRentalIds);

        $overdueInvestmentIds = [];
        $investments = Investment::query()
            ->with('ledgerTransactions')
            ->where('business_id', $business->id)
            ->where('status', Investment::STATUS_ACTIVE)
            ->get();
        foreach ($investments as $investment) {
            if ($this->investments->summary($investment)['overdue_count'] <= 0) {
                continue;
            }
            $overdueInvestmentIds[] = $investment->id;
            $this->upsert(
                business: $business,
                branchId: null,
                type: PosNotification::TYPE_INVESTMENT_OVERDUE,
                referenceType: 'investment',
                referenceId: (int) $investment->id,
                title: 'Investment overdue',
                message: "Investment \"{$investment->name}\" has an overdue contribution.",
                payload: ['investment_id' => $investment->id, 'name' => $investment->name],
            );
        }
        $this->prune((int) $business->id, PosNotification::TYPE_INVESTMENT_OVERDUE, 'investment', $overdueInvestmentIds);

        $expiredProperties = Property::query()
            ->where('business_id', $business->id)
            ->where('has_expiry', true)
            ->whereNotNull('expire_date')
            ->where('expire_date', '<', now()->startOfDay())
            ->get(['id', 'property_name']);

        foreach ($expiredProperties as $property) {
            $this->upsert(
                business: $business,
                branchId: null,
                type: PosNotification::TYPE_PROPERTY_EXPIRED,
                referenceType: 'property',
                referenceId: (int) $property->id,
                title: 'Property expired',
                message: "Property \"{$property->property_name}\" has expired.",
                payload: ['property_id' => $property->id, 'name' => $property->property_name],
            );
        }
        $this->prune(
            (int) $business->id,
            PosNotification::TYPE_PROPERTY_EXPIRED,
            'property',
            $expiredProperties->pluck('id')->all(),
        );
    }

    private function syncPurchaseOrderOverdueNotifications(Business $business): void
    {
        $overdue = Purchase::query()
            ->where('business_id', $business->id)
            ->whereIn('status', [Purchase::STATUS_ORDERED, Purchase::STATUS_PARTIALLY_RECEIVED])
            ->whereNotNull('expected_delivery_date')
            ->where('expected_delivery_date', '<', now()->startOfDay())
            ->get(['id', 'branch_id', 'po_number']);

        foreach ($overdue as $purchase) {
            $this->upsert(
                business: $business,
                branchId: $purchase->branch_id !== null ? (int) $purchase->branch_id : null,
                type: PosNotification::TYPE_PURCHASE_ORDER_OVERDUE,
                referenceType: 'purchase',
                referenceId: (int) $purchase->id,
                title: 'Purchase order overdue',
                message: "Purchase order {$purchase->po_number} is past its expected delivery date.",
                payload: ['purchase_id' => $purchase->id, 'po_number' => $purchase->po_number],
            );
        }
        $this->prune(
            (int) $business->id,
            PosNotification::TYPE_PURCHASE_ORDER_OVERDUE,
            'purchase',
            $overdue->pluck('id')->all(),
        );
    }

    private function syncChequeOverdueNotifications(Business $business): void
    {
        $overdue = ChequePayment::query()
            ->where('business_id', $business->id)
            ->where('status', ChequePayment::STATUS_PENDING)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', now()->startOfDay())
            ->get(['id', 'cheque_number', 'due_date', 'amount']);

        foreach ($overdue as $cheque) {
            $this->upsert(
                business: $business,
                branchId: null,
                type: PosNotification::TYPE_CHEQUE_OVERDUE,
                referenceType: 'cheque',
                referenceId: (int) $cheque->id,
                title: 'Cheque overdue',
                message: "Cheque \"{$cheque->cheque_number}\" is past its due date.",
                payload: ['cheque_id' => $cheque->id, 'cheque_number' => $cheque->cheque_number, 'amount' => (float) $cheque->amount],
            );
        }
        $this->prune(
            (int) $business->id,
            PosNotification::TYPE_CHEQUE_OVERDUE,
            'cheque',
            $overdue->pluck('id')->all(),
        );
    }

    /** Credit ("pay later") sales still owing money after their payment due date. */
    private function syncCreditSaleOverdueNotifications(Business $business): void
    {
        $overdue = Sale::query()
            ->where('business_id', $business->id)
            ->where('payment_method', Sale::PAYMENT_CREDIT)
            ->where('status', Sale::STATUS_COMPLETED)
            ->whereRaw('total - amount_paid > 0.005')
            ->whereNotNull('credit_due_date')
            ->whereDate('credit_due_date', '<', now()->startOfDay())
            ->with('customer:id,name')
            ->get(['id', 'branch_id', 'pos_customer_id', 'sale_number', 'total', 'amount_paid', 'credit_due_date']);

        foreach ($overdue as $sale) {
            $due = $sale->creditDue();
            $who = $sale->customer?->name ?? 'a customer';

            $this->upsert(
                business: $business,
                branchId: $sale->branch_id !== null ? (int) $sale->branch_id : null,
                type: PosNotification::TYPE_CREDIT_SALE_OVERDUE,
                referenceType: 'sale',
                referenceId: (int) $sale->id,
                title: 'Credit payment overdue',
                message: "{$who} still owes ".number_format($due, 2)." on {$sale->sale_number} - due {$sale->credit_due_date->toFormattedDateString()}.",
                payload: [
                    'sale_id'     => $sale->id,
                    'sale_number' => $sale->sale_number,
                    'customer_id' => $sale->pos_customer_id,
                    'due_amount'  => $due,
                    'due_date'    => $sale->credit_due_date->toDateString(),
                ],
            );
        }
        $this->prune(
            (int) $business->id,
            PosNotification::TYPE_CREDIT_SALE_OVERDUE,
            'sale',
            $overdue->pluck('id')->all(),
        );
    }

    private function syncSubscriptionRenewalNotifications(Business $business): void
    {
        $payment = Payment::query()
            ->where('business_id', $business->id)
            ->where('payment_type', Payment::TYPE_SUBSCRIPTION)
            ->where('payment_status', Payment::STATUS_SUCCEEDED)
            ->where('stripe_subscription_status', 'active')
            ->whereNotNull('current_period_end')
            ->orderByDesc('current_period_end')
            ->first();

        // whereNotNull() above only excludes SQL NULLs — an empty-string value
        // in the column (seen in production once) still passes that filter but
        // casts to a null Carbon instance, so guard here too before calling
        // methods on it.
        $dueSoon = $payment?->current_period_end !== null
            && $payment->current_period_end->isFuture()
            && $payment->current_period_end->lte(now()->addDays(self::RENEWAL_REMINDER_DAYS));

        if (! $dueSoon) {
            $this->prune((int) $business->id, PosNotification::TYPE_SUBSCRIPTION_RENEWAL_UPCOMING, 'payment', []);

            return;
        }

        $plan = $payment->package?->name ?? 'subscription';

        $this->upsert(
            business: $business,
            branchId: null,
            type: PosNotification::TYPE_SUBSCRIPTION_RENEWAL_UPCOMING,
            referenceType: 'payment',
            referenceId: (int) $payment->id,
            title: 'Subscription renews soon',
            message: "Your {$plan} plan renews on {$payment->current_period_end->toFormattedDateString()} for ".number_format((float) $payment->amount, 2).' '.strtoupper($payment->currency).'.',
            payload: [
                'payment_id' => $payment->id,
                'plan' => $plan,
                'amount' => (float) $payment->amount,
                'currency' => $payment->currency,
                'renews_at' => $payment->current_period_end->toIso8601String(),
            ],
        );
    }

    // ---- Shared helpers ----

    /**
     * Notifications in this business that the given user may see.
     * $types narrows to those types (POS Lite only shows the ones it has screens for);
     * null means every type.
     *
     * @param string[]|null $types
     * @param string[] $hidden
     */
    private function visible(Business $business, ?int $userId, ?array $types = null, array $hidden = [])
    {
        return PosNotification::query()
            ->where('business_id', $business->id)
            ->visibleTo($userId)
            ->when($types !== null, fn ($q) => $q->whereIn('type', $types))
            ->when($hidden !== [], fn ($q) => $q->whereNotIn('type', $hidden));
    }

    /** Types that need a permission this user does not have. The owner sees everything. @return string[] */
    private function hiddenTypes(Business $business, ?int $userId): array
    {
        if ($userId === null || $userId === (int) $business->user_id) {
            return [];
        }
        $member = BusinessMember::where('business_id', $business->id)->where('user_id', $userId)->where('status', 'active')->first();

        return $member ? $this->hiddenFrom($member) : [];
    }

    /** @return string[] */
    public function hiddenFrom(?BusinessMember $member): array
    {
        return $member ? HotelNotificationService::hiddenTypes(fn (string $p) => $member->hasPermission($p)) : [];
    }

    /**
     * Alerts of one kind, one per record.
     *
     * @param list<array{id: int, title: string, message: string, payload: array<string, mixed>}> $alerts
     * @param bool $only these are all of them: the others of this kind are over and go away
     */
    public function putAlerts(Business $business, string $type, string $referenceType, array $alerts, bool $only = false): void
    {
        foreach ($alerts as $a) {
            $this->upsert($business, null, $type, $referenceType, $a['id'], mb_substr($a['title'], 0, 255), $a['message'], $a['payload']);
        }
        if ($only) {
            $this->prune($business->id, $type, $referenceType, array_column($alerts, 'id'));
        }
    }

    /**
     * @param int[] $userIds
     * @return int[]
     */
    private function recipients(array $userIds, ?int $actorId): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', $userIds),
            fn (int $id) => $id > 0 && $id !== (int) $actorId,
        )));
    }

    /**
     * One-off notification addressed to a single user. Re-assigning re-surfaces
     * the same row (unread, undismissed) instead of stacking duplicates.
     *
     * @param array<string, mixed> $payload
     */
    private function createForUser(
        Business $business,
        int $userId,
        string $type,
        string $referenceType,
        int $referenceId,
        string $title,
        string $message,
        array $payload,
    ): void {
        $notification = PosNotification::query()->updateOrCreate(
            [
                'business_id' => $business->id,
                'user_id' => $userId,
                'type' => $type,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
            ],
            [
                'branch_id' => null,
                'title' => $title,
                'message' => $message,
                'payload' => $payload,
                'read_at' => null,
                'dismissed_at' => null,
            ],
        );

        // Bump to the top of the list when an old row is re-surfaced.
        if (! $notification->wasRecentlyCreated) {
            $notification->forceFill(['created_at' => now()])->save();
        }
    }

    /** @param array<string, mixed> $payload */
    private function upsert(
        Business $business,
        ?int $branchId,
        string $type,
        string $referenceType,
        int $referenceId,
        string $title,
        string $message,
        array $payload,
    ): void {
        $existing = PosNotification::query()
            ->where('business_id', $business->id)
            ->where('type', $type)
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->first();

        if ($existing && $existing->isDismissed()) {
            $unchanged = $existing->title === $title
                && $existing->message === $message
                && $existing->payload == $payload;

            if ($unchanged) {
                // User dismissed this and nothing about the underlying
                // condition has changed since — keep it hidden.
                return;
            }
        }

        $notification = PosNotification::query()->updateOrCreate(
            [
                'business_id' => $business->id,
                'type' => $type,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
            ],
            [
                'branch_id' => $branchId,
                'title' => $title,
                'message' => $message,
                'payload' => $payload,
                'dismissed_at' => null,
                'read_at' => $existing && $existing->isDismissed() ? null : $existing?->read_at,
            ],
        );

        // Only fire the automation trigger for a genuinely new alert, not every
        // periodic re-sync of a condition that was already surfaced.
        if ($notification->wasRecentlyCreated) {
            app(\Modules\AutomationEditor\Services\AutomationRunnerService::class)->dispatch(
                'notification.created',
                $business,
                ['notification' => $this->format($notification)],
            );
        }
    }

    /** @param array<int, int> $currentIds */
    private function prune(int $businessId, string $type, string $referenceType, array $currentIds): void
    {
        PosNotification::query()
            ->where('business_id', $businessId)
            ->where('type', $type)
            ->where('reference_type', $referenceType)
            ->when(
                $currentIds !== [],
                fn ($q) => $q->whereNotIn('reference_id', $currentIds),
            )
            ->delete();
    }

    /** @return array<string, mixed> */
    private function format(PosNotification $n): array
    {
        return [
            'id' => $n->id,
            'type' => $n->type,
            'title' => $n->title,
            'message' => $n->message,
            'reference_type' => $n->reference_type,
            'reference_id' => $n->reference_id,
            'payload' => $n->payload ?? [],
            'action_url' => $n->action_url,
            'read' => $n->isRead(),
            'created_at' => $n->created_at?->toDateTimeString(),
        ];
    }
}
