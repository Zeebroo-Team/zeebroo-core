<?php

namespace Modules\Service\Services;

use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Account\Models\Account;
use Modules\Account\Services\AccountService;
use Modules\Business\Models\Business;
use Modules\Pos\Models\Customer;
use Modules\Pos\Models\Sale;
use Modules\Pos\Services\PosSettingsService;
use Modules\Pos\Services\SaleStockConsumptionService;
use Modules\Product\Models\Product;
use Modules\Service\Models\JobOrder;
use Modules\Service\Models\JobOrderLine;
use Modules\Service\Models\JobOrderPayment;
use Modules\Service\Models\JobStatus;
use Modules\Service\Models\JobStatusLog;
use Modules\Service\Models\JobTemplate;

/**
 * Repair / job orders: the business's statuses and job templates, taking a
 * job in (with an advance), moving it through the statuses, and handing it
 * back through a POS sale (SaleService calls lockForIssue / markIssued).
 */
class JobOrderService
{
    private const MONEY_TOLERANCE = 0.005;

    public function __construct(
        private readonly AccountService $accounts,
        private readonly PosSettingsService $posSettings,
        private readonly SaleStockConsumptionService $stockConsumption,
    ) {}

    // ── Statuses ────────────────────────────────────────────────────────────

    /** A business starts with a workflow that fits most repair shops; it can rename or replace every step. */
    public function ensureDefaultStatuses(Business $business): void
    {
        if (JobStatus::query()->where('business_id', $business->id)->exists()) {
            return;
        }

        $defaults = [
            ['name' => 'Received',          'color' => '#64748b', 'is_initial' => true],
            ['name' => 'Pending',           'color' => '#f59e0b'],
            ['name' => 'In Repair',         'color' => '#3b82f6'],
            ['name' => 'Waiting for Parts', 'color' => '#8b5cf6'],
            ['name' => 'Completed',         'color' => '#10b981', 'can_issue' => true],
            ['name' => 'Cannot Repair',     'color' => '#ef4444', 'can_issue' => true],
            ['name' => 'Delivered',         'color' => '#0f766e', 'is_closed' => true],
            ['name' => 'Cancelled',         'color' => '#94a3b8', 'is_closed' => true, 'is_cancelled' => true],
        ];

        DB::transaction(function () use ($business, $defaults) {
            foreach ($defaults as $i => $row) {
                JobStatus::query()->create(array_merge([
                    'business_id' => $business->id,
                    'sort_order'  => $i + 1,
                    'is_active'   => true,
                ], $row));
            }
        });
    }

    /** @return Collection<int, JobStatus> */
    public function statuses(Business $business, bool $activeOnly = false): Collection
    {
        $this->ensureDefaultStatuses($business);

        return JobStatus::query()
            ->where('business_id', $business->id)
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->withCount('jobs')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function saveStatus(Business $business, array $data, ?JobStatus $status = null): JobStatus
    {
        return DB::transaction(function () use ($business, $data, $status) {
            $status ??= new JobStatus(['business_id' => $business->id]);
            if ($status->exists && (int) $status->business_id !== (int) $business->id) {
                abort(404);
            }

            if (! $status->exists && ! isset($data['sort_order'])) {
                $data['sort_order'] = (int) JobStatus::query()->where('business_id', $business->id)->max('sort_order') + 1;
            }

            // A cancelled status is always closed; a closed one can't also be where jobs start.
            if (! empty($data['is_cancelled'])) {
                $data['is_closed'] = true;
                $data['can_issue'] = false;
            }
            if (! empty($data['is_closed'])) {
                $data['is_initial'] = false;
            }

            $status->fill($data)->save();

            // Only one status is where new jobs start.
            if ($status->is_initial) {
                JobStatus::query()
                    ->where('business_id', $business->id)
                    ->whereKeyNot($status->id)
                    ->update(['is_initial' => false]);
            }

            return $status->refresh()->loadCount('jobs');
        });
    }

    public function deleteStatus(Business $business, JobStatus $status): void
    {
        if ((int) $status->business_id !== (int) $business->id) {
            abort(404);
        }
        if ($status->jobs()->exists()) {
            throw ValidationException::withMessages([
                'status' => 'Jobs are using this status. Move them to another status first, or turn this one off instead.',
            ]);
        }
        $status->delete();
    }

    /** @param list<int> $ids */
    public function reorderStatuses(Business $business, array $ids): void
    {
        DB::transaction(function () use ($business, $ids) {
            foreach (array_values($ids) as $i => $id) {
                JobStatus::query()
                    ->where('business_id', $business->id)
                    ->whereKey((int) $id)
                    ->update(['sort_order' => $i + 1]);
            }
        });
    }

    private function statusFor(Business $business, ?int $id): ?JobStatus
    {
        if ($id === null) {
            return null;
        }
        $status = JobStatus::query()->where('business_id', $business->id)->whereKey($id)->first();
        if ($status === null) {
            throw ValidationException::withMessages(['job_status_id' => 'That status does not exist.']);
        }

        return $status;
    }

    private function initialStatus(Business $business, ?JobTemplate $template): ?JobStatus
    {
        $this->ensureDefaultStatuses($business);

        if ($template?->initial_status_id) {
            $status = JobStatus::query()->where('business_id', $business->id)->whereKey($template->initial_status_id)->where('is_active', true)->first();
            if ($status) {
                return $status;
            }
        }

        return JobStatus::query()->where('business_id', $business->id)->where('is_active', true)->where('is_initial', true)->first()
            ?? JobStatus::query()->where('business_id', $business->id)->where('is_active', true)->where('is_closed', false)->orderBy('sort_order')->first();
    }

    /** Where a job goes once its POS sale is done: the template's choice, else the first closed (not cancelled) status. */
    private function issuedStatus(JobOrder $job): ?JobStatus
    {
        $template = $job->template;
        if ($template?->issue_status_id) {
            $status = JobStatus::query()->where('business_id', $job->business_id)->whereKey($template->issue_status_id)->first();
            if ($status) {
                return $status;
            }
        }

        return JobStatus::query()
            ->where('business_id', $job->business_id)
            ->where('is_active', true)
            ->where('is_closed', true)
            ->where('is_cancelled', false)
            ->orderBy('sort_order')
            ->first();
    }

    // ── Templates ───────────────────────────────────────────────────────────

    /** @return Collection<int, JobTemplate> */
    public function templates(Business $business, bool $activeOnly = false): Collection
    {
        return JobTemplate::query()
            ->where('business_id', $business->id)
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->with(['initialStatus', 'issueStatus'])
            ->withCount('jobs')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    public function saveTemplate(Business $business, array $data, ?JobTemplate $template = null): JobTemplate
    {
        $template ??= new JobTemplate(['business_id' => $business->id]);
        if ($template->exists && (int) $template->business_id !== (int) $business->id) {
            abort(404);
        }

        foreach (['initial_status_id', 'issue_status_id'] as $key) {
            if (array_key_exists($key, $data) && $data[$key] !== null) {
                $this->statusFor($business, (int) $data[$key]);
            }
        }

        if (array_key_exists('fields', $data)) {
            $data['fields'] = $this->normalizeFields($data['fields'] ?? []);
        }
        if (isset($data['estimate_min'], $data['estimate_max']) && (float) $data['estimate_min'] > (float) $data['estimate_max']) {
            throw ValidationException::withMessages(['estimate_max' => 'The highest estimate must be at least the lowest estimate.']);
        }

        $template->fill($data)->save();

        return $template->refresh()->load(['initialStatus', 'issueStatus'])->loadCount('jobs');
    }

    public function deleteTemplate(Business $business, JobTemplate $template): void
    {
        if ((int) $template->business_id !== (int) $business->id) {
            abort(404);
        }
        // Jobs keep their own copy of every detail, so they stay as they are.
        $template->delete();
    }

    /**
     * Same shape as service custom requirement fields, with unique keys.
     *
     * @return list<array{key: string, label: string, type: string, options: list<string>, required: bool, print: bool}>
     */
    private function normalizeFields(mixed $fields): array
    {
        $out  = [];
        $seen = [];
        foreach (is_array($fields) ? $fields : [] as $f) {
            $label = trim((string) ($f['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $type = in_array($f['type'] ?? 'text', ['text', 'textarea', 'select', 'number', 'date', 'checkbox', 'radio'], true) ? $f['type'] : 'text';
            $key  = trim((string) ($f['key'] ?? '')) ?: $label;
            $key  = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($key)) ?? '', '_') ?: 'field';
            $base = $key;
            $n    = 2;
            while (isset($seen[$key])) {
                $key = $base.'_'.$n++;
            }
            $seen[$key] = true;

            $options = $f['options'] ?? [];
            if (is_string($options)) {
                $options = explode(',', $options);
            }
            $options = array_values(array_filter(array_map(fn ($o) => trim((string) $o), (array) $options), fn ($o) => $o !== ''));

            $out[] = [
                'key'      => $key,
                'label'    => mb_substr($label, 0, 255),
                'type'     => $type,
                'options'  => in_array($type, ['select', 'radio'], true) ? $options : [],
                'required' => (bool) ($f['required'] ?? false),
                // Older templates have no flag: they always printed, so keep that.
                'print'    => (bool) ($f['print'] ?? true),
            ];
        }

        return $out;
    }

    // ── Jobs ────────────────────────────────────────────────────────────────

    /**
     * @param array{q?: ?string, status?: ?string, template_id?: ?int, page?: int, per_page?: int} $filters
     * @return array{rows: Collection<int, JobOrder>, total: int, page: int, last_page: int, counts: array<string, int>}
     */
    public function list(Business $business, array $filters = [], ?int $branchId = null): array
    {
        $this->ensureDefaultStatuses($business);

        // Columns are table-qualified: the status counts below join job_statuses.
        $base = JobOrder::query()->where('job_orders.business_id', $business->id);

        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            $like   = '%'.addcslashes($term, '%_\\').'%';
            $digits = preg_replace('/\D+/', '', $term);
            $base->where(function ($q) use ($like, $digits) {
                $q->where('job_orders.job_number', 'like', $like)
                  ->orWhere('job_orders.offline_ref', 'like', $like)
                  ->orWhere('job_orders.customer_name', 'like', $like)
                  ->orWhere('job_orders.customer_phone', 'like', $like)
                  ->orWhere('job_orders.title', 'like', $like);
                // "077 123 4567" finds 0771234567
                if ($digits !== '' && strlen($digits) >= 4) {
                    $q->orWhereRaw("REPLACE(REPLACE(REPLACE(job_orders.customer_phone, ' ', ''), '-', ''), '+', '') like ?", ['%'.$digits.'%']);
                }
            });
        }
        if (! empty($filters['template_id'])) {
            $base->where('job_orders.job_template_id', (int) $filters['template_id']);
        }

        // Counts per status for the filter chips, before the status filter itself.
        $counts = ['all' => 0, 'open' => 0, 'ready' => 0];
        $rows = (clone $base)
            ->leftJoin('job_statuses', 'job_statuses.id', '=', 'job_orders.job_status_id')
            ->selectRaw('job_orders.job_status_id as sid, COUNT(*) as n,
                SUM(CASE WHEN COALESCE(job_statuses.is_closed, 0) = 0 THEN 1 ELSE 0 END) as open_n,
                SUM(CASE WHEN job_statuses.can_issue = 1 AND job_orders.pos_sale_id IS NULL THEN 1 ELSE 0 END) as ready_n')
            ->groupBy('job_orders.job_status_id')
            ->get();
        foreach ($rows as $r) {
            $counts[(string) ($r->sid ?? 'none')] = (int) $r->n;
            $counts['all']   += (int) $r->n;
            $counts['open']  += (int) $r->open_n;
            $counts['ready'] += (int) $r->ready_n;
        }

        $status = (string) ($filters['status'] ?? '');
        if ($status === 'open') {
            $base->where(fn ($q) => $q->whereNull('job_orders.job_status_id')
                ->orWhereHas('status', fn ($s) => $s->where('is_closed', false)));
        } elseif ($status === 'ready') {
            $base->whereNull('job_orders.pos_sale_id')->whereHas('status', fn ($s) => $s->where('can_issue', true));
        } elseif ($status === 'closed') {
            $base->whereHas('status', fn ($s) => $s->where('is_closed', true));
        } elseif (ctype_digit($status)) {
            $base->where('job_orders.job_status_id', (int) $status);
        }

        $perPage = max(1, min(200, (int) ($filters['per_page'] ?? 50)));
        $page    = max(1, (int) ($filters['page'] ?? 1));
        $total   = (clone $base)->count();

        $jobs = $base
            ->with(['status', 'template.issueStatus', 'sale:id,sale_number', 'user:id,name'])
            ->orderByDesc('job_orders.received_at')
            ->orderByDesc('job_orders.id')
            ->forPage($page, $perPage)
            ->get();

        return [
            'rows'      => $jobs,
            'total'     => $total,
            'page'      => $page,
            'last_page' => max(1, (int) ceil($total / $perPage)),
            'counts'    => $counts,
        ];
    }

    public function find(Business $business, int $id): JobOrder
    {
        $job = JobOrder::query()->where('business_id', $business->id)->whereKey($id)->first();
        if ($job === null) {
            abort(404, 'Job not found.');
        }

        return $job->load(['status', 'template.issueStatus', 'sale:id,sale_number,sold_at,total', 'user:id,name', 'payments.user:id,name', 'logs.user:id,name', 'lines.product:id,sku,stock_quantity']);
    }

    /**
     * Take a job in. $data: job_template_id?, pos_customer_id?, customer_name?, customer_phone?, customer_email?,
     * title?, field_values?, problem?, remark?, notes?, estimate_min?, estimate_max?, promised_at?,
     * cost_amount?, selling_price?, advance_amount?, advance_method?, offline_ref?
     *
     * $occurredAt: when it happened on a till that was offline (null = now).
     */
    public function create(Business $business, User $user, array $data, ?CarbonInterface $occurredAt = null, ?int $branchId = null): JobOrder
    {
        $job = $this->createRecord($business, $user, $data, $occurredAt, $branchId);
        $this->fireJob('job_order.created', $job);

        return $job;
    }

    private function createRecord(Business $business, User $user, array $data, ?CarbonInterface $occurredAt, ?int $branchId): JobOrder
    {
        // An offline intake uploaded twice is the same job.
        $offlineRef = filled($data['offline_ref'] ?? null) ? (string) $data['offline_ref'] : null;
        if ($offlineRef !== null) {
            $existing = JobOrder::query()->where('business_id', $business->id)->where('offline_ref', $offlineRef)->first();
            if ($existing) {
                return $this->find($business, $existing->id);
            }
        }

        $template = null;
        if (! empty($data['job_template_id'])) {
            $template = JobTemplate::query()->where('business_id', $business->id)->whereKey((int) $data['job_template_id'])->first();
            if ($template === null) {
                throw ValidationException::withMessages(['job_template_id' => 'That job type does not exist.']);
            }
        }

        $customer = null;
        if (! empty($data['pos_customer_id'])) {
            $customer = Customer::query()->where('business_id', $business->id)->whereKey((int) $data['pos_customer_id'])->first();
            if ($customer === null) {
                throw ValidationException::withMessages(['pos_customer_id' => 'That customer does not exist.']);
            }
        }

        $customerName  = trim((string) ($data['customer_name'] ?? '')) ?: $customer?->name;
        $customerPhone = trim((string) ($data['customer_phone'] ?? '')) ?: $customer?->phone;
        $customerEmail = trim((string) ($data['customer_email'] ?? '')) ?: ($customer?->email ?: null);
        if (blank($customerName) && blank($customerPhone)) {
            throw ValidationException::withMessages(['customer_name' => 'Pick a customer, or enter the customer\'s name or phone number.']);
        }

        $title = trim((string) ($data['title'] ?? '')) ?: ($template?->name ?? 'Job');
        $at    = $occurredAt ?? now();

        $advance = round(max(0, (float) ($data['advance_amount'] ?? 0)), 2);
        $method  = in_array($data['advance_method'] ?? 'cash', ['cash', 'card'], true) ? ($data['advance_method'] ?? 'cash') : 'cash';

        $status = $this->initialStatus($business, $template);

        $attempts = 0;
        while (true) {
            try {
                $job = DB::transaction(function () use ($business, $user, $data, $template, $customer, $customerName, $customerPhone, $customerEmail, $title, $at, $advance, $method, $status, $offlineRef, $branchId) {
                    $seq = (int) JobOrder::query()->where('business_id', $business->id)->lockForUpdate()->max('sequence') + 1;

                    $job = JobOrder::query()->create([
                        'business_id'     => $business->id,
                        'branch_id'       => $branchId,
                        'job_template_id' => $template?->id,
                        'job_status_id'   => $status?->id,
                        'pos_customer_id' => $customer?->id,
                        'sequence'        => $seq,
                        'job_number'      => 'JOB-'.str_pad((string) $seq, 5, '0', STR_PAD_LEFT),
                        'offline_ref'     => $offlineRef,
                        'customer_name'   => $customerName !== null ? mb_substr($customerName, 0, 150) : null,
                        'customer_phone'  => $customerPhone !== null ? mb_substr($customerPhone, 0, 40) : null,
                        'customer_email'  => $customerEmail !== null ? mb_substr($customerEmail, 0, 191) : null,
                        'title'           => mb_substr($title, 0, 191),
                        'field_values'    => $this->normalizeValues($data['field_values'] ?? [], $template),
                        'problem'         => $data['problem'] ?? null,
                        'remark'          => $data['remark'] ?? null,
                        'notes'           => $data['notes'] ?? null,
                        'estimate_min'    => $data['estimate_min'] ?? $template?->estimate_min,
                        'estimate_max'    => $data['estimate_max'] ?? $template?->estimate_max,
                        'advance_amount'  => 0,
                        'cost_amount'     => $data['cost_amount'] ?? $template?->default_cost,
                        'selling_price'   => $data['selling_price'] ?? $template?->default_price,
                        'warranty_days'   => $data['warranty_days'] ?? $template?->warranty_days,
                        'received_at'     => $at,
                        'promised_at'     => $data['promised_at'] ?? null,
                        'user_id'         => $user->id,
                    ]);

                    $this->log($job, null, $status, $user, 'Job received', $at);

                    if ($advance > self::MONEY_TOLERANCE) {
                        $this->recordPayment($business, $job, $user, JobOrderPayment::TYPE_ADVANCE, $advance, $method, 'Advance at intake', $at);
                    }

                    return $job;
                });

                return $this->find($business, $job->id);
            } catch (QueryException $e) {
                // Two tills took a job in at the same moment: take the next number.
                if (++$attempts >= 3 || ! str_contains(strtolower($e->getMessage()), 'duplicate')) {
                    throw $e;
                }
            }
        }
    }

    public function update(Business $business, JobOrder $job, array $data): JobOrder
    {
        if ((int) $job->business_id !== (int) $business->id) {
            abort(404);
        }
        if ($job->isIssued() && array_key_exists('selling_price', $data) && round((float) $data['selling_price'], 2) !== round((float) $job->selling_price, 2)) {
            throw ValidationException::withMessages(['selling_price' => 'This job was already handed over on sale '.$job->sale?->sale_number.'. Its price can no longer change.']);
        }
        if ($job->isIssued() && array_key_exists('lines', $data)) {
            throw ValidationException::withMessages(['lines' => 'This job was already handed over on sale '.$job->sale?->sale_number.'. Its bill can no longer change.']);
        }
        // With billing lines the price and cost are worked out from the lines.
        $lines = array_key_exists('lines', $data) && is_array($data['lines']) ? $data['lines'] : null;
        if ($lines !== null && $lines !== []) {
            unset($data['selling_price'], $data['cost_amount']);
        }

        if (array_key_exists('pos_customer_id', $data) && $data['pos_customer_id']) {
            $customer = Customer::query()->where('business_id', $business->id)->whereKey((int) $data['pos_customer_id'])->first();
            if ($customer === null) {
                throw ValidationException::withMessages(['pos_customer_id' => 'That customer does not exist.']);
            }
            $data['customer_name']  = $data['customer_name']  ?? $customer->name;
            $data['customer_phone'] = $data['customer_phone'] ?? $customer->phone;
            $data['customer_email'] = $data['customer_email'] ?? $customer->email;
        }
        if (array_key_exists('field_values', $data)) {
            $data['field_values'] = $this->normalizeValues($data['field_values'], $job->template);
        }

        DB::transaction(function () use ($business, $job, $data, $lines) {
            $job = JobOrder::query()->whereKey($job->id)->lockForUpdate()->first();

            $job->fill(array_intersect_key($data, array_flip([
                'pos_customer_id', 'customer_name', 'customer_phone', 'customer_email', 'title', 'field_values', 'problem', 'remark', 'notes',
                'estimate_min', 'estimate_max', 'cost_amount', 'selling_price', 'promised_at', 'warranty_days',
            ])))->save();

            if ($lines !== null) {
                $this->syncLines($business, $job, $lines);
            }
        });

        return $this->find($business, $job->id);
    }

    // ── Billing lines ───────────────────────────────────────────────────────

    /**
     * Make the job's bill match $lines (the whole list, matched on uid).
     *
     * A part's stock is taken from inventory when its line is first saved and
     * given back when the line is removed; a changed quantity or product gives
     * the old stock back and takes the new. Lines saved twice (an offline save
     * replayed) change nothing the second time.
     *
     * A line without "unit_cost" keeps the cost it had (people who cannot see
     * the job cost never send it).
     *
     * @param list<array<string, mixed>> $lines
     */
    private function syncLines(Business $business, JobOrder $job, array $lines): void
    {
        $existing       = JobOrderLine::query()->where('job_order_id', $job->id)->lockForUpdate()->get()->keyBy('uid');
        $branchSeparate = (bool) ($this->posSettings->forBusiness($business)['branch_stock_separate'] ?? false);
        $branchId       = $job->branch_id !== null ? (int) $job->branch_id : null;
        $seen           = [];

        foreach (array_values($lines) as $i => $in) {
            $uid = mb_substr(trim((string) ($in['uid'] ?? '')), 0, 64) ?: (string) Str::uuid();
            if (isset($seen[$uid])) {
                throw ValidationException::withMessages(['lines' => 'The same line is on the bill twice.']);
            }
            $seen[$uid] = true;

            $type = in_array($in['line_type'] ?? null, JobOrderLine::TYPES, true) ? $in['line_type'] : JobOrderLine::TYPE_MANUAL;
            /** @var JobOrderLine $line */
            $line = $existing->get($uid) ?? new JobOrderLine([
                'business_id'  => $business->id,
                'job_order_id' => $job->id,
                'uid'          => $uid,
            ]);
            $isNew       = ! $line->exists;
            $typeChanged = ! $isNew && $line->line_type !== $type;

            $template = null;
            $product  = null;
            if ($type === JobOrderLine::TYPE_JOB_TYPE && ! empty($in['job_template_id'])) {
                $template = JobTemplate::query()->where('business_id', $business->id)->whereKey((int) $in['job_template_id'])->first();
                // A job type deleted since the line was added: the line stays as it is.
                if ($template === null && (int) $line->job_template_id !== (int) $in['job_template_id']) {
                    throw ValidationException::withMessages(['lines' => 'A job type on the bill no longer exists.']);
                }
            }
            $productId = null;
            if ($type === JobOrderLine::TYPE_PRODUCT) {
                $productId = (int) ($in['product_id'] ?? 0);
                $product   = $productId > 0 ? Product::query()->where('business_id', $business->id)->whereKey($productId)->first() : null;
                if ($product === null && ($isNew || (int) $line->product_id !== $productId)) {
                    throw ValidationException::withMessages(['lines' => 'A product on the bill no longer exists. Remove it and add it again.']);
                }
                if ($product !== null && ($product->is_rental || $product->is_subscription)) {
                    throw ValidationException::withMessages(['lines' => $product->name.' is a rental or subscription product and cannot be used as a part.']);
                }
            }

            $description = trim((string) ($in['description'] ?? '')) ?: ($template?->name ?? $product?->name ?? '');
            if ($description === '') {
                throw ValidationException::withMessages(['lines' => 'Every line on the bill needs a description.']);
            }
            $qty = round((float) ($in['quantity'] ?? 1), 3);
            if ($qty <= 0) {
                throw ValidationException::withMessages(['lines' => 'The quantity of "'.$description.'" must be more than zero.']);
            }
            $price    = round(max(0, (float) ($in['unit_price'] ?? 0)), 2);
            $discount = round(min(100, max(0, (float) ($in['discount_percent'] ?? 0))), 2);
            $free     = (bool) ($in['is_free'] ?? false);

            // Stock: a part is taken now (take_stock_now) or only when the job is
            // sold at the POS. Give the old part back and take the new one when
            // anything about it changed, or when "take now" was switched.
            $isPart   = $type === JobOrderLine::TYPE_PRODUCT;
            $takeNow  = $isPart && (bool) ($in['take_stock_now'] ?? ($isNew || $line->take_stock_now === null ? true : $line->take_stock_now));
            $held     = ! $isNew && $line->holdsStock();
            $partMoved = $isPart && ($isNew || $typeChanged || (int) $line->product_id !== $productId || abs((float) $line->quantity - $qty) > 0.0005);
            if ($isPart && ($partMoved || $takeNow !== $held) && $product === null) {
                throw ValidationException::withMessages(['lines' => 'A product on the bill no longer exists. Remove it and add it again.']);
            }
            if ($held && (! $isPart || $partMoved || ! $takeNow)) {
                $this->returnLineStock($line);
                $line->stock_allocations = null;
                $held = false;
            }
            if ($isPart && $takeNow && ! $held) {
                $this->takeLineStock($line, $product, $qty, $branchId, $branchSeparate);
            } elseif ($isPart && ! $takeNow && ($partMoved || $line->unit_cost === null)) {
                // Not taken yet: the product's cost price stands in until the sale takes the stock.
                $line->unit_cost = (float) $product?->cost_price > 0 ? round((float) $product->cost_price, 2) : null;
            } elseif (! $isPart) {
                if (array_key_exists('unit_cost', $in)) {
                    $line->unit_cost = $in['unit_cost'] !== null && $in['unit_cost'] !== '' ? round(max(0, (float) $in['unit_cost']), 2) : null;
                } elseif ($isNew || $typeChanged) {
                    $line->unit_cost = $template?->default_cost;
                }
            }

            // Warranty: what was typed, else (new line) the product's or the job type's.
            if (array_key_exists('warranty', $in)) {
                $warranty = trim((string) ($in['warranty'] ?? ''));
                $line->warranty = $warranty !== '' ? mb_substr($warranty, 0, 120) : null;
            } elseif ($isNew || $typeChanged) {
                $line->warranty = $product?->has_warranty
                    ? ($product->warranty_duration ?: 'Lifetime')
                    : ($template?->warranty_days ? $template->warranty_days.' days' : null);
            }

            $line->fill([
                'line_type'        => $type,
                'job_template_id'  => $type === JobOrderLine::TYPE_JOB_TYPE ? ($template?->id ?? $line->job_template_id) : null,
                'product_id'       => $type === JobOrderLine::TYPE_PRODUCT ? $productId : null,
                'description'      => mb_substr($description, 0, 255),
                'quantity'         => $qty,
                'unit_price'       => $price,
                'discount_percent' => $discount,
                'is_free'          => $free,
                'take_stock_now'   => $isPart ? $takeNow : true,
                'line_total'       => $free ? 0 : round($qty * $price * (1 - $discount / 100), 2),
                'sort_order'       => $i + 1,
            ])->save();
        }

        // Lines taken off the bill: their parts go back into stock.
        foreach ($existing as $uid => $line) {
            if (! isset($seen[$uid])) {
                if ($line->holdsStock()) {
                    $this->returnLineStock($line);
                }
                $line->delete();
            }
        }

        $saved = JobOrderLine::query()->where('job_order_id', $job->id)->get();
        if ($saved->isNotEmpty()) {
            $costed = $saved->filter(fn ($l) => $l->unit_cost !== null);
            $job->forceFill([
                'selling_price' => round((float) $saved->sum('line_total'), 2),
                'cost_amount'   => $costed->isNotEmpty()
                    ? round((float) $costed->sum(fn ($l) => (float) $l->unit_cost * (float) $l->quantity), 2)
                    : $job->cost_amount,
            ])->save();
        }
    }

    /**
     * Take a part's stock (FIFO) and keep the batches on the line, so removing
     * it puts the same stock back. The line's cost becomes what the stock cost.
     * Also used by the hand-over sale for parts left to be taken at the sale.
     */
    public function takeLineStock(JobOrderLine $line, Product $product, float $qty, ?int $branchId, bool $branchSeparate): void
    {
        $allocations = $this->stockConsumption->consumeFifo($product, $qty, $branchId, $branchSeparate);
        $line->stock_allocations = array_map(fn ($a) => [
            'product_stock_layer_id' => $a['product_stock_layer_id'],
            'quantity'               => (float) $a['quantity'],
            'unit_cost'              => $a['unit_cost'],
        ], $allocations);
        $costTotal = array_sum(array_map(fn ($a) => (float) ($a['unit_cost'] ?? 0) * (float) $a['quantity'], $allocations));
        $hasCost   = array_filter($allocations, fn ($a) => $a['unit_cost'] !== null) !== [];
        $line->unit_cost = $hasCost ? round($costTotal / $qty, 2) : null;
    }

    /** Put a part's stock back into the batches it was taken from. */
    private function returnLineStock(JobOrderLine $line): void
    {
        $product = $line->product_id ? Product::query()->whereKey($line->product_id)->first() : null;
        if ($product === null) {
            return;
        }
        foreach ((array) ($line->stock_allocations ?? []) as $a) {
            $this->stockConsumption->restoreSaleItem(
                isset($a['product_stock_layer_id']) ? (int) $a['product_stock_layer_id'] : null,
                (float) ($a['quantity'] ?? 0),
                $product,
            );
        }
    }

    /**
     * A warranty text ("1 year", "6 months", "30 days", "Lifetime") from a
     * start date, in the shape a sale line stores.
     *
     * @return array{type: ?string, days: ?int, expires_at: ?string}
     */
    public function warrantyFrom(?string $text, CarbonInterface $from): array
    {
        $text = trim((string) $text);
        if ($text === '') {
            return ['type' => null, 'days' => null, 'expires_at' => null];
        }
        if (! preg_match('/^(\d+(?:\.\d+)?)\s*(day|days|week|weeks|month|months|year|years)$/i', $text, $m)) {
            return ['type' => 'lifetime', 'days' => null, 'expires_at' => null];
        }
        $n     = (float) $m[1];
        $unit  = strtolower($m[2]);
        $start = Carbon::instance($from)->startOfDay();
        $end   = match (true) {
            str_starts_with($unit, 'day')   => $start->copy()->addDays((int) round($n)),
            str_starts_with($unit, 'week')  => $start->copy()->addDays((int) round($n * 7)),
            str_starts_with($unit, 'month') => $start->copy()->addMonthsNoOverflow((int) round($n)),
            default                         => $start->copy()->addYearsNoOverflow((int) round($n)),
        };

        return ['type' => 'date', 'days' => (int) $start->diffInDays($end), 'expires_at' => $end->toDateString()];
    }

    /**
     * Move a job to another status. Cancelling a job that holds an advance
     * gives it back when $refundAdvance is set.
     */
    public function changeStatus(Business $business, JobOrder $job, User $user, int $statusId, ?string $note = null, bool $refundAdvance = false, string $refundMethod = 'cash', ?CarbonInterface $occurredAt = null): JobOrder
    {
        $before = (int) $job->job_status_id;
        $result = $this->changeStatusRecord($business, $job, $user, $statusId, $note, $refundAdvance, $refundMethod, $occurredAt);
        if ((int) $result->job_status_id !== $before) {
            $this->fireJob('job_order.status', $result);
        }

        return $result;
    }

    private function changeStatusRecord(Business $business, JobOrder $job, User $user, int $statusId, ?string $note, bool $refundAdvance, string $refundMethod, ?CarbonInterface $occurredAt): JobOrder
    {
        if ((int) $job->business_id !== (int) $business->id) {
            abort(404);
        }
        $status = $this->statusFor($business, $statusId);
        $at     = $occurredAt ?? now();

        return DB::transaction(function () use ($business, $job, $user, $status, $note, $refundAdvance, $refundMethod, $at) {
            $job = JobOrder::query()->whereKey($job->id)->lockForUpdate()->first();
            $from = $job->status;

            if ($job->isIssued() && $status->is_cancelled) {
                throw ValidationException::withMessages(['job_status_id' => 'This job was already handed over and paid. Void its sale first.']);
            }
            if ((int) $job->job_status_id === (int) $status->id) {
                // Same status: nothing moves, but a note is still worth keeping in the history.
                if ($note !== null && trim($note) !== '') {
                    $this->log($job, $from, $status, $user, trim($note), $at);
                }

                return $this->find($business, $job->id);
            }

            $job->job_status_id = $status->id;
            if ($status->can_issue && $job->completed_at === null) {
                $job->completed_at = $at;
            }
            $job->save();

            $this->log($job, $from, $status, $user, $note, $at);

            if ($status->is_cancelled && $refundAdvance && (float) $job->advance_amount > self::MONEY_TOLERANCE) {
                $this->recordPayment($business, $job, $user, JobOrderPayment::TYPE_REFUND, (float) $job->advance_amount, $refundMethod, 'Advance refunded: job cancelled', $at);
            }

            return $this->find($business, $job->id);
        });
    }

    /** Take another advance, or give part of it back, before the job is handed over. */
    public function addPayment(Business $business, JobOrder $job, User $user, string $type, float $amount, string $method, ?string $note = null, ?CarbonInterface $occurredAt = null): JobOrder
    {
        if ((int) $job->business_id !== (int) $business->id) {
            abort(404);
        }

        return DB::transaction(function () use ($business, $job, $user, $type, $amount, $method, $note, $occurredAt) {
            $job = JobOrder::query()->whereKey($job->id)->lockForUpdate()->first();
            if ($job->isIssued()) {
                throw ValidationException::withMessages(['amount' => 'This job was already handed over. Take payments on its sale instead.']);
            }
            $amount = round($amount, 2);
            if ($type === JobOrderPayment::TYPE_REFUND && $amount > (float) $job->advance_amount + self::MONEY_TOLERANCE) {
                throw ValidationException::withMessages(['amount' => 'Only '.number_format((float) $job->advance_amount, 2).' is held for this job.']);
            }

            $this->recordPayment($business, $job, $user, $type, $amount, $method, $note, $occurredAt ?? now());

            return $this->find($business, $job->id);
        });
    }

    /**
     * Money in (advance) or out (refund) for a job: the deposit account moves,
     * the job's held advance follows. Not a sale, so sales totals stay right.
     */
    private function recordPayment(Business $business, JobOrder $job, User $user, string $type, float $amount, string $method, ?string $note, CarbonInterface $at, ?Sale $sale = null): JobOrderPayment
    {
        $amount = round($amount, 2);
        $method = in_array($method, ['cash', 'card'], true) ? $method : 'cash';

        $settings  = $this->posSettings->forBusiness($business);
        $accountId = $settings['default_deposit_account_id'] ?? null;
        $account   = $accountId
            ? Account::query()->whereKey((int) $accountId)->where('business_id', $business->id)->lockForUpdate()->first()
            : null;

        $payment = JobOrderPayment::query()->create([
            'business_id'       => $business->id,
            'job_order_id'      => $job->id,
            'type'              => $type,
            'amount'            => $amount,
            'payment_method'    => $method,
            'credit_account_id' => $account?->id,
            'pos_sale_id'       => $sale?->id,
            'user_id'           => $user->id,
            'note'              => $note !== null ? mb_substr($note, 0, 255) : null,
            'paid_at'           => $at,
        ]);

        // No deposit account set: the payment is still recorded (same as a sale).
        if ($account !== null) {
            $type === JobOrderPayment::TYPE_REFUND
                ? $this->accounts->applyBalanceDeduction($account, $amount)
                : $this->accounts->applyBalanceAddition($account, $amount);

            $currency = (string) (get_settings('business.currency', '', $business) ?: '');
            $payment->ledgerTransactions()->create([
                'business_id'            => $business->id,
                'user_id'                => $user->id,
                'deduct_account_id'      => $account->id,
                'occurrence_date'        => $at->toDateString(),
                'period_number'          => null,
                'amount'                 => $amount,
                'currency'               => $currency !== '' ? $currency : null,
                'cadence_snapshot'       => null,
                'periods_total_snapshot' => null,
                'meta'                   => [
                    'payment_method'    => $method,
                    'job_number'        => $job->job_number,
                    'settlement_source' => $type === JobOrderPayment::TYPE_REFUND ? 'job_refund' : 'job_advance',
                    'direction'         => $type === JobOrderPayment::TYPE_REFUND ? 'expense' : 'income',
                ],
            ]);
        }

        $held = $type === JobOrderPayment::TYPE_REFUND
            ? (float) $job->advance_amount - $amount
            : (float) $job->advance_amount + $amount;
        $job->forceFill(['advance_amount' => round(max(0, $held), 2)])->save();

        return $payment;
    }

    private function log(JobOrder $job, ?JobStatus $from, ?JobStatus $to, ?User $user, ?string $note, CarbonInterface $at): void
    {
        JobStatusLog::query()->create([
            'job_order_id'   => $job->id,
            'from_status_id' => $from?->id,
            'to_status_id'   => $to?->id,
            'from_name'      => $from?->name,
            'to_name'        => $to?->name,
            'user_id'        => $user?->id,
            'note'           => $note !== null && $note !== '' ? mb_substr($note, 0, 500) : null,
            'created_at'     => $at,
        ]);
    }

    /**
     * Values entered for the template's fields, each with its label kept so the
     * job reads right after the template changes.
     *
     * The "print on the ticket" flag comes from the template field when it still
     * exists, else from what the client sent, else true (older jobs printed all).
     *
     * @return list<array{key: string, label: string, type: string, value: string, print: bool}>
     */
    private function normalizeValues(mixed $values, ?JobTemplate $template): array
    {
        $printByKey = [];
        foreach ((array) ($template?->fields ?? []) as $f) {
            if (is_array($f) && isset($f['key'])) {
                $printByKey[(string) $f['key']] = (bool) ($f['print'] ?? true);
            }
        }

        $out = [];
        foreach (is_array($values) ? $values : [] as $v) {
            if (! is_array($v)) {
                continue;
            }
            $key   = trim((string) ($v['key'] ?? ''));
            $label = trim((string) ($v['label'] ?? ''));
            if ($key === '' && $label === '') {
                continue;
            }
            $out[] = [
                'key'   => mb_substr($key !== '' ? $key : $label, 0, 100),
                'label' => mb_substr($label !== '' ? $label : $key, 0, 255),
                'type'  => mb_substr((string) ($v['type'] ?? 'text'), 0, 20),
                'value' => mb_substr(is_scalar($v['value'] ?? null) ? (string) $v['value'] : '', 0, 2000),
                'print' => $printByKey[$key] ?? (bool) ($v['print'] ?? true),
            ];
        }

        return $out;
    }

    // ── Hand-over through a POS sale (called by SaleService) ───────────────

    /** Lock a job for the sale being made, and check it can be handed over. Call inside the sale's transaction. */
    public function lockForIssue(Business $business, int $jobId): JobOrder
    {
        $job = JobOrder::query()
            ->where('business_id', $business->id)
            ->whereKey($jobId)
            ->lockForUpdate()
            ->first();

        if ($job === null) {
            throw ValidationException::withMessages(['items' => 'A job in the cart no longer exists.']);
        }
        $job->load(['status', 'template', 'sale:id,sale_number', 'lines.product']);

        if ($job->isIssued()) {
            throw ValidationException::withMessages(['items' => "Job {$job->job_number} was already handed over on sale {$job->sale?->sale_number}."]);
        }
        if ($job->status?->is_cancelled) {
            throw ValidationException::withMessages(['items' => "Job {$job->job_number} is cancelled and cannot be sold."]);
        }
        if ($job->selling_price === null) {
            throw ValidationException::withMessages(['items' => "Set the selling price of job {$job->job_number} before handing it over."]);
        }

        return $job;
    }

    /** The sale is saved: link the job to it and move it to its "handed over" status. */
    public function markIssued(JobOrder $job, Sale $sale, User $user, CarbonInterface $at): void
    {
        $from = $job->status;
        $to   = $this->issuedStatus($job);

        $job->forceFill([
            'pos_sale_id'   => $sale->id,
            'issued_at'     => $at,
            'job_status_id' => $to?->id ?? $job->job_status_id,
            'completed_at'  => $job->completed_at ?? $at,
        ])->save();

        $this->log($job, $from, $to ?? $from, $user, 'Handed over on sale '.$sale->sale_number, $at);
        $this->fireJob('job_order.completed', $job);
    }

    /**
     * An advance bigger than the final bill: the difference is given back on
     * the hand-over sale (cash), so the job holds exactly what the sale used.
     */
    public function refundExcess(Business $business, JobOrder $job, User $user, float $amount, Sale $sale, CarbonInterface $at): void
    {
        if ($amount <= self::MONEY_TOLERANCE) {
            return;
        }
        $this->recordPayment($business, $job, $user, JobOrderPayment::TYPE_REFUND, $amount, 'cash', 'Advance more than the final bill: returned on sale '.$sale->sale_number, $at, $sale);
    }

    /** Its sale was voided: the job is back with the shop, ready to hand over again. */
    public function releaseFromSale(Sale $sale, ?User $user = null): void
    {
        $jobs = JobOrder::query()->where('pos_sale_id', $sale->id)->lockForUpdate()->get();
        foreach ($jobs as $job) {
            $from = $job->status;
            // Skip note-only entries (same status on both sides) to find the real previous status.
            $last = JobStatusLog::query()->where('job_order_id', $job->id)
                ->where(fn ($q) => $q->whereNull('from_status_id')->orWhereColumn('from_status_id', '!=', 'to_status_id'))
                ->orderByDesc('id')->first();
            $back = $last?->from_status_id
                ? JobStatus::query()->whereKey($last->from_status_id)->first()
                : null;
            $back ??= JobStatus::query()->where('business_id', $job->business_id)->where('can_issue', true)->where('is_active', true)->orderBy('sort_order')->first();

            $job->forceFill([
                'pos_sale_id'   => null,
                'issued_at'     => null,
                'job_status_id' => $back?->id ?? $job->job_status_id,
            ])->save();

            $this->log($job, $from, $back ?? $from, $user, 'Sale '.$sale->sale_number.' was voided', now());
        }
    }

    /** Net cash taken for jobs on a day (advances - refunds paid in cash), for the cash drawer. */
    public function cashForDate(Business $business, string $date): float
    {
        $rows = JobOrderPayment::query()
            ->where('business_id', $business->id)
            ->where('payment_method', 'cash')
            ->whereDate('paid_at', $date)
            ->selectRaw('type, SUM(amount) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        return round((float) ($rows[JobOrderPayment::TYPE_ADVANCE] ?? 0) - (float) ($rows[JobOrderPayment::TYPE_REFUND] ?? 0), 2);
    }

    // ── JSON shapes for the desktop app ─────────────────────────────────────

    public function formatStatus(JobStatus $s): array
    {
        return [
            'id'           => (int) $s->id,
            'name'         => $s->name,
            'color'        => $s->color,
            'sort_order'   => (int) $s->sort_order,
            'is_initial'   => (bool) $s->is_initial,
            'can_issue'    => (bool) $s->can_issue,
            'is_closed'    => (bool) $s->is_closed,
            'is_cancelled' => (bool) $s->is_cancelled,
            'is_active'    => (bool) $s->is_active,
            'jobs_count'   => (int) ($s->jobs_count ?? 0),
        ];
    }

    private function statusBrief(?JobStatus $s): ?array
    {
        return $s ? [
            'id'           => (int) $s->id,
            'name'         => $s->name,
            'color'        => $s->color,
            'can_issue'    => (bool) $s->can_issue,
            'is_closed'    => (bool) $s->is_closed,
            'is_cancelled' => (bool) $s->is_cancelled,
        ] : null;
    }

    public function formatTemplate(JobTemplate $t, bool $showCost = true): array
    {
        return [
            'id'                => (int) $t->id,
            'name'              => $t->name,
            'description'       => $t->description,
            'fields'            => $t->fields ?? [],
            'estimate_min'      => $t->estimate_min !== null ? (float) $t->estimate_min : null,
            'estimate_max'      => $t->estimate_max !== null ? (float) $t->estimate_max : null,
            'advance_type'      => $t->advance_type,
            'advance_value'     => (float) $t->advance_value,
            'suggested_advance' => $t->suggestedAdvance(),
            'default_cost'      => $showCost && $t->default_cost !== null ? (float) $t->default_cost : null,
            'default_price'     => $t->default_price !== null ? (float) $t->default_price : null,
            'initial_status_id' => $t->initial_status_id !== null ? (int) $t->initial_status_id : null,
            'issue_status_id'   => $t->issue_status_id !== null ? (int) $t->issue_status_id : null,
            'initial_status'    => $this->statusBrief($t->initialStatus),
            'issue_status'      => $this->statusBrief($t->issueStatus),
            'warranty_days'     => $t->warranty_days,
            'sort_order'        => (int) $t->sort_order,
            'is_active'         => (bool) $t->is_active,
            'jobs_count'        => (int) ($t->jobs_count ?? 0),
        ];
    }

    public function formatJob(JobOrder $j, bool $showCost = true, bool $detail = false): array
    {
        $out = [
            'id'              => (int) $j->id,
            'job_number'      => $j->job_number,
            'offline_ref'     => $j->offline_ref,
            'title'           => $j->title,
            'job_template_id' => $j->job_template_id !== null ? (int) $j->job_template_id : null,
            'template_name'   => $j->template?->name,
            'job_status_id'   => $j->job_status_id !== null ? (int) $j->job_status_id : null,
            'status'          => $this->statusBrief($j->status),
            // Where the job goes once handed over (for the POS to show / the offline copy to follow)
            'issue_status'    => $this->statusBrief($j->template?->issueStatus),
            'pos_customer_id' => $j->pos_customer_id !== null ? (int) $j->pos_customer_id : null,
            'customer_name'   => $j->customer_name,
            'customer_phone'  => $j->customer_phone,
            'customer_email'  => $j->customer_email,
            'field_values'    => $j->field_values ?? [],
            'problem'         => $j->problem,
            'remark'          => $j->remark,
            'notes'           => $j->notes,
            'estimate_min'    => $j->estimate_min !== null ? (float) $j->estimate_min : null,
            'estimate_max'    => $j->estimate_max !== null ? (float) $j->estimate_max : null,
            'advance_amount'  => (float) $j->advance_amount,
            'cost_amount'     => $showCost && $j->cost_amount !== null ? (float) $j->cost_amount : null,
            'selling_price'   => $j->selling_price !== null ? (float) $j->selling_price : null,
            'balance_due'     => $j->balanceDue(),
            'warranty_days'   => $j->warranty_days,
            'received_at'     => $j->received_at?->toIso8601String(),
            'promised_at'     => $j->promised_at?->toIso8601String(),
            'completed_at'    => $j->completed_at?->toIso8601String(),
            'issued_at'       => $j->issued_at?->toIso8601String(),
            'is_issued'       => $j->isIssued(),
            'sale'            => $j->sale ? ['id' => (int) $j->sale->id, 'sale_number' => $j->sale->sale_number] : null,
            'received_by'     => $j->user?->name,
            'created_at'      => $j->created_at?->toIso8601String(),
        ];

        if ($detail) {
            $out['payments'] = $j->payments->map(fn (JobOrderPayment $p) => [
                'id'             => (int) $p->id,
                'type'           => $p->type,
                'amount'         => (float) $p->amount,
                'payment_method' => $p->payment_method,
                'note'           => $p->note,
                'paid_at'        => $p->paid_at?->toIso8601String(),
                'received_by'    => $p->user?->name,
            ])->values()->all();
            $out['lines'] = $j->lines->map(fn (JobOrderLine $l) => [
                'id'               => (int) $l->id,
                'uid'              => $l->uid,
                'line_type'        => $l->line_type,
                'job_template_id'  => $l->job_template_id !== null ? (int) $l->job_template_id : null,
                'product_id'       => $l->product_id !== null ? (int) $l->product_id : null,
                'sku'              => $l->product?->sku,
                'stock_quantity'   => $l->product ? (float) $l->product->stock_quantity : null,
                'description'      => $l->description,
                'quantity'         => (float) $l->quantity,
                'unit_price'       => (float) $l->unit_price,
                'discount_percent' => (float) $l->discount_percent,
                'is_free'          => (bool) $l->is_free,
                'line_total'       => (float) $l->line_total,
                'unit_cost'        => $showCost && $l->unit_cost !== null ? (float) $l->unit_cost : null,
                'warranty'         => $l->warranty,
                'take_stock_now'   => $l->isProduct() ? (bool) ($l->take_stock_now ?? true) : null,
                'stock_taken'      => $l->holdsStock(),
            ])->values()->all();
            $out['logs'] = $j->logs->map(fn (JobStatusLog $l) => [
                'id'        => (int) $l->id,
                'from_name' => $l->from_name,
                'to_name'   => $l->to_name,
                'note'      => $l->note,
                'user'      => $l->user?->name,
                'at'        => $l->created_at?->toIso8601String(),
            ])->values()->all();
        }

        return $out;
    }

    /** job_order.* webhook / automation events. */
    private function fireJob(string $event, JobOrder $job): void
    {
        try {
            $payload = ['job_order' => $this->formatJob($job->fresh() ?? $job)];
        } catch (\Throwable) {
            return;
        }

        \Modules\Developers\Support\BusinessEvent::fireFor($event, (int) $job->business_id, $payload);
    }
}
