<?php

namespace Modules\CRM\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\CRM\Models\Lead;
use Modules\CRM\Models\LeadCustomField;
use Modules\CRM\Models\LeadForm;
use Modules\CRM\Models\LeadStage;
use Modules\CRM\Models\Project;

/**
 * Leads from outside the app: a business's own website posting its own HTML form, or another
 * system (website backend, booking tool, ERP) creating leads and moving their status with an
 * API key. Everything still goes through the normal lead intake (duplicate check, marketing
 * inbox) and the normal stage rules, so a lead from the API behaves like any other.
 *
 * Field keys: an outside caller sends readable keys ("name", "email", "budget") rather than
 * the block paths the form builder stores. Core fields keep their own key; a custom field
 * uses its label in snake_case ("Preferred date" -> "preferred_date"), or custom_{id} when two
 * fields would share a key. custom_{id} and the raw block path are always accepted too.
 */
class CrmExternalApiService
{
    /** Scopes an API key can carry for the CRM. A key with no scopes may do everything. */
    public const SCOPE_READ  = 'crm.leads.read';
    public const SCOPE_WRITE = 'crm.leads.write';
    public const SCOPES      = [
        self::SCOPE_READ  => 'Read pipelines, stages and leads',
        self::SCOPE_WRITE => 'Create leads, edit them and change their status',
    ];

    private const CORE_FIELDS = ['name', 'email', 'phone', 'company'];

    public function __construct(
        private readonly LeadFormService $forms,
        private readonly LeadIntakeService $intake,
        private readonly LeadService $leads,
        private readonly LeadStageService $stages,
        private readonly LostReasonService $lostReasons,
    ) {}

    // ── Pipelines, stages and forms ────────────────────────────────────────────

    /** Every pipeline of the business with its stages and forms (what an integrator needs to know). */
    public function pipelines(Business $business, ?Collection $onlyProjectIds = null): array
    {
        $projects = Project::query()
            ->where('business_id', $business->id)
            ->when($onlyProjectIds !== null, fn ($q) => $q->whereIn('id', $onlyProjectIds->all()))
            ->orderBy('name')
            ->get();

        return $projects->map(fn (Project $project) => [
            'id'     => $project->id,
            'name'   => $project->name,
            'status' => $project->status,
            'stages' => $this->stages->listForProject($project)->map(fn (LeadStage $s) => $this->presentStage($s))->values()->all(),
            'forms'  => $this->forms->listForProject($project)->map(fn (LeadForm $f) => $this->presentForm($f))->values()->all(),
        ])->values()->all();
    }

    public function presentStage(LeadStage $stage): array
    {
        return [
            'id'             => $stage->id,
            'name'           => $stage->name,
            'status'         => $stage->system_key,
            'status_label'   => LeadStage::statusLabel($stage->system_key),
            'color'          => $stage->color,
            'is_won'         => (bool) $stage->is_won,
            'is_lost'        => (bool) $stage->is_lost,
            'needs_approval' => (bool) $stage->needs_approval,
            'workflow_only'  => $stage->isReserved(),
        ];
    }

    public function presentForm(LeadForm $form, bool $withFields = true): array
    {
        $data = [
            'id'              => $form->id,
            'name'            => $form->name,
            'token'           => $form->token,
            'is_published'    => (bool) $form->is_published,
            'is_default'      => (bool) $form->is_default,
            'public_url'      => $form->publicUrl(),
            'submit_url'      => url('/api/v1/public/crm/forms/' . $form->token . '/submit'),
            'schema_url'      => url('/api/v1/public/crm/forms/' . $form->token),
            'success_message' => $form->success_message,
        ];

        if ($withFields) {
            $data['fields'] = $this->formFields($form);
        }

        return $data;
    }

    /** The standard statuses, in pipeline order, as the API names them. */
    public function statuses(): array
    {
        return collect(LeadStage::STATUSES)->map(fn (array $s, string $key) => [
            'key'           => $key,
            'label'         => $s[0],
            'workflow_only' => in_array($key, LeadStage::RESERVED_STATUSES, true),
        ])->values()->all();
    }

    public function lostReasons(Business $business): array
    {
        return $this->lostReasons->present($this->lostReasons->listForBusiness($business));
    }

    public function sources(): array
    {
        return collect(Lead::SOURCES)->map(fn (array $s, string $key) => ['key' => $key, 'label' => $s[0]])->values()->all();
    }

    // ── Form fields ────────────────────────────────────────────────────────────

    /**
     * The form's input fields with the key an outside caller sends for each.
     *
     * @return list<array{key:string,path:string,label:string,type:string,required:bool,options:array}>
     */
    public function formFields(LeadForm $form): array
    {
        $custom = $this->customFieldsOf($form->project_id);
        $keys   = $this->customFieldKeys($custom);
        $fields = [];

        foreach ($form->fieldBlocksWithPaths() as $path => $block) {
            $field = (string) ($block['field'] ?? '');
            $cf    = str_starts_with($field, 'custom:') ? ($custom[(int) substr($field, 7)] ?? null) : null;
            $key   = in_array($field, self::CORE_FIELDS, true) ? $field : ($cf ? $keys[$cf->id] : 'field_' . str_replace('-', '_', (string) $path));

            $fields[] = [
                'key'      => $key,
                'path'     => (string) $path,
                'label'    => (string) ($block['label'] ?? ($cf?->label ?? ucfirst($key))),
                'type'     => $cf ? (string) $cf->type : ($field === 'email' ? 'email' : ($field === 'phone' ? 'tel' : 'text')),
                'required' => (bool) ($block['required'] ?? false),
                'multiple' => (bool) $cf?->isMultiValue(),
                'options'  => $cf ? $cf->optionList() : [],
            ];
        }

        return $fields;
    }

    /**
     * Turn the caller's data (readable keys, custom_{id} or raw paths, either at the top level or
     * inside a "fields" object) into the path-keyed input the form expects, then validate it with
     * the form's own rules. Validation messages name the caller's key, not the internal path.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function formInput(LeadForm $form, array $data): array
    {
        $given  = array_merge($data, is_array($data['fields'] ?? null) ? $data['fields'] : []);
        $input  = [];
        $keyFor = [];

        foreach ($this->formFields($form) as $f) {
            $keyFor[$f['path']] = $f['key'];
            $aliases = [$f['key'], $f['path'], 'field_' . str_replace('-', '_', $f['path'])];
            if (preg_match('/^custom_(\d+)$/', $f['key']) !== 1 && ($cfId = $this->customFieldIdOfPath($form, $f['path'])) !== null) {
                $aliases[] = 'custom_' . $cfId;
            }
            foreach ($aliases as $alias) {
                if (array_key_exists($alias, $given)) {
                    $value = $given[$alias];
                    $input[$f['path']] = is_array($value) ? array_values($value) : (is_scalar($value) ? (string) $value : null);
                    break;
                }
            }
        }

        $rules     = $this->forms->submissionRules($form);
        $attrNames = [];
        foreach ($rules as $path => $_) {
            $base = explode('.', (string) $path)[0];
            $attrNames[$path] = $keyFor[$base] ?? $path;
        }

        $validator = Validator::make($input, $rules, [], $attrNames);
        if ($validator->fails()) {
            // Report errors under the caller's own keys
            $errors = [];
            foreach ($validator->errors()->messages() as $path => $messages) {
                $base = explode('.', (string) $path)[0];
                $errors[$keyFor[$base] ?? $path] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }

        // A form with no required fields would otherwise turn an empty post into a blank lead
        $filled = array_filter($input, fn ($v) => is_array($v) ? array_filter($v, fn ($x) => trim((string) $x) !== '') !== [] : trim((string) $v) !== '');
        if ($filled === []) {
            throw ValidationException::withMessages(['fields' => 'Fill in at least one field of the form.']);
        }

        return $input;
    }

    /**
     * Custom field values for a lead given by readable key or custom_{id}, for the pipeline's own
     * custom fields (used on create without a form and on update).
     *
     * @return array<int, string|null>
     */
    public function customFieldInput(int $projectId, array $fields): array
    {
        $custom = $this->customFieldsOf($projectId);
        $keys   = $this->customFieldKeys($custom);
        $out    = [];

        foreach ($custom as $id => $cf) {
            foreach ([$keys[$id], 'custom_' . $id] as $alias) {
                if (array_key_exists($alias, $fields)) {
                    $value    = $fields[$alias];
                    $out[$id] = is_array($value)
                        ? implode(', ', array_filter(array_map(fn ($v) => trim((string) $v), $value), fn ($v) => $v !== ''))
                        : ($value === null ? null : mb_substr(trim((string) $value), 0, 2000));
                    break;
                }
            }
        }

        return $out;
    }

    // ── Leads ──────────────────────────────────────────────────────────────────

    /**
     * Submit one of the business's published forms (the website form flow).
     */
    public function submitForm(LeadForm $form, array $data, string $source = 'website', array $extra = []): IntakeResult
    {
        $input = $this->formInput($form, $data);

        return $this->forms->submit($form, $input, $source, null, $extra);
    }

    /**
     * Create a lead from another system. Either a form (by token or id) decides the fields and the
     * starting stage, or a pipeline_id with plain contact fields. A repeated external_id returns
     * the lead already made for it, so a retry never makes a second lead.
     *
     * @return array{result: IntakeResult, existing: bool}
     */
    public function createLead(Business $business, array $data): array
    {
        $v = Validator::make($data, [
            'form_token'      => ['nullable', 'string', 'max:100'],
            'form_id'         => ['nullable', 'integer'],
            'pipeline_id'     => ['nullable', 'integer'],
            'name'            => ['nullable', 'string', 'max:255'],
            'email'           => ['nullable', 'email', 'max:255'],
            'phone'           => ['nullable', 'string', 'max:50'],
            'company'         => ['nullable', 'string', 'max:255'],
            'notes'           => ['nullable', 'string', 'max:5000'],
            'estimated_value' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'external_id'     => ['nullable', 'string', 'max:191'],
            'source'          => ['nullable', 'string', 'in:' . implode(',', array_keys(Lead::SOURCES))],
            'fields'          => ['nullable', 'array'],
        ])->after(function ($v) use ($data) {
            if (blank($data['form_token'] ?? null) && blank($data['form_id'] ?? null) && blank($data['pipeline_id'] ?? null)) {
                $v->errors()->add('pipeline_id', 'Send a form_token, form_id or pipeline_id so the lead knows which pipeline it belongs to.');
            }
        });
        $valid = $v->validate();

        $externalId = filled($valid['external_id'] ?? null) ? trim($valid['external_id']) : null;
        if ($externalId !== null && ($existing = $this->findByExternalId($business, $externalId)) !== null) {
            return ['result' => new IntakeResult($existing, created: false), 'existing' => true];
        }

        $source = $valid['source'] ?? 'website';
        $extra  = array_filter([
            'external_id'     => $externalId,
            'notes'           => $valid['notes'] ?? null,
            'estimated_value' => $valid['estimated_value'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        $form = $this->formFor($business, $valid['form_token'] ?? null, $valid['form_id'] ?? null);
        if ($form !== null) {
            return ['result' => $this->submitForm($form, $data, $source, $extra), 'existing' => false];
        }

        $project = Project::query()->where('business_id', $business->id)->find((int) $valid['pipeline_id']);
        if ($project === null) {
            throw ValidationException::withMessages(['pipeline_id' => 'No pipeline with this id.']);
        }
        if (blank($valid['name'] ?? null) && blank($valid['email'] ?? null) && blank($valid['phone'] ?? null) && blank($valid['company'] ?? null)) {
            throw ValidationException::withMessages(['name' => 'Send at least a name, email, phone or company.']);
        }

        $result = $this->intake->capture($extra + [
            'name'          => $valid['name'] ?? null,
            'email'         => $valid['email'] ?? null,
            'phone'         => $valid['phone'] ?? null,
            'company'       => $valid['company'] ?? null,
            'custom_fields' => $this->customFieldInput($project->id, (array) ($valid['fields'] ?? [])),
        ], $source, $project);

        return ['result' => $result, 'existing' => false];
    }

    public function findLead(Business $business, int $leadId): ?Lead
    {
        return Lead::query()->where('business_id', $business->id)->find($leadId);
    }

    public function findByExternalId(Business $business, string $externalId): ?Lead
    {
        return Lead::query()->where('business_id', $business->id)->where('external_id', $externalId)->latest('id')->first();
    }

    /** Leads of the business, newest change first. */
    public function listLeads(Business $business, array $filters): LengthAwarePaginator
    {
        $valid = Validator::make($filters, [
            'pipeline_id'   => ['nullable', 'integer'],
            'stage_id'      => ['nullable', 'integer'],
            'status'        => ['nullable', 'string', 'in:' . implode(',', array_keys(LeadStage::STATUSES))],
            'external_id'   => ['nullable', 'string', 'max:191'],
            'email'         => ['nullable', 'string', 'max:255'],
            'phone'         => ['nullable', 'string', 'max:50'],
            'updated_since' => ['nullable', 'date'],
            'per_page'      => ['nullable', 'integer', 'min:1', 'max:100'],
        ])->validate();

        return Lead::query()
            ->where('crm_leads.business_id', $business->id)
            ->with(['stage', 'project', 'customFieldValues'])
            ->when(filled($valid['pipeline_id'] ?? null), fn ($q) => $q->where('project_id', (int) $valid['pipeline_id']))
            ->when(filled($valid['stage_id'] ?? null), fn ($q) => $q->where('stage_id', (int) $valid['stage_id']))
            ->when(filled($valid['status'] ?? null), fn ($q) => $q->whereHas('stage', fn ($s) => $s->where('system_key', $valid['status'])))
            ->when(filled($valid['external_id'] ?? null), fn ($q) => $q->where('external_id', $valid['external_id']))
            ->when(filled($valid['email'] ?? null), fn ($q) => $q->where('email', mb_strtolower(trim($valid['email']))))
            ->when(filled($valid['phone'] ?? null), fn ($q) => $q->where('phone', trim($valid['phone'])))
            ->when(filled($valid['updated_since'] ?? null), fn ($q) => $q->where('updated_at', '>=', $valid['updated_since']))
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate((int) ($valid['per_page'] ?? 25));
    }

    /** Change contact details, notes, value or custom fields. Keys left out keep their value. */
    public function updateLead(Lead $lead, array $data): Lead
    {
        $valid = Validator::make($data, [
            'name'            => ['sometimes', 'required', 'string', 'max:255'],
            'email'           => ['sometimes', 'nullable', 'email', 'max:255'],
            'phone'           => ['sometimes', 'nullable', 'string', 'max:50'],
            'company'         => ['sometimes', 'nullable', 'string', 'max:255'],
            'notes'           => ['sometimes', 'nullable', 'string', 'max:5000'],
            'estimated_value' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999999'],
            'external_id'     => ['sometimes', 'nullable', 'string', 'max:191'],
            'fields'          => ['sometimes', 'array'],
        ])->validate();

        $payload = [
            'name'    => $valid['name'] ?? $lead->name,
            'email'   => array_key_exists('email', $valid) ? $valid['email'] : $lead->email,
            'phone'   => array_key_exists('phone', $valid) ? $valid['phone'] : $lead->phone,
            'company' => array_key_exists('company', $valid) ? $valid['company'] : $lead->company,
            // LeadService::update() clears notes when the key is missing - send the current text
            'notes'   => array_key_exists('notes', $valid) ? $valid['notes'] : $lead->notes,
            'custom_fields' => $this->customFieldInput($lead->project_id, (array) ($valid['fields'] ?? [])),
        ];
        if (array_key_exists('estimated_value', $valid)) {
            $payload['estimated_value'] = $valid['estimated_value'];
        }

        $lead = $this->leads->update($lead, $payload);

        if (array_key_exists('external_id', $valid)) {
            $lead->forceFill(['external_id' => filled($valid['external_id']) ? trim($valid['external_id']) : null])->save();
        }

        return $lead->fresh();
    }

    /**
     * Move a lead by status key ("in_process", "won", "lost", …) or by stage_id. Won converts the
     * lead to a customer, lost needs a lost reason when the stage asks for one, a closed lead is
     * reopened first, and the stage rules (checklist, no skipping) apply as for a move by hand.
     * Stages that need a head's approval or belong to the quotation workflow are refused.
     */
    public function changeStatus(Lead $lead, array $data): Lead
    {
        $valid = Validator::make($data, [
            'status'         => ['nullable', 'string', 'in:' . implode(',', array_keys(LeadStage::STATUSES)), 'required_without:stage_id'],
            'stage_id'       => ['nullable', 'integer', 'required_without:status'],
            'reason'         => ['nullable', 'string', 'max:500'],
            'lost_reason_id' => ['nullable', 'integer'],
            'lost_reason'    => ['nullable', 'string', 'max:255'],
            'follow_up_at'        => ['nullable', 'date'],
            'expected_close_date' => ['nullable', 'date'],
            'estimated_value'     => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
        ])->validate();

        $lead->loadMissing(['stage', 'project']);

        $target = filled($valid['stage_id'] ?? null)
            ? LeadStage::query()->where('project_id', $lead->project_id)->find((int) $valid['stage_id'])
            : $this->stages->stageForStatus($lead->project, $valid['status']);

        if ($target === null) {
            throw ValidationException::withMessages([
                filled($valid['stage_id'] ?? null) ? 'stage_id' : 'status' => filled($valid['stage_id'] ?? null)
                    ? 'This stage is not in the lead\'s pipeline.'
                    : 'This pipeline has no "' . LeadStage::statusLabel($valid['status']) . '" stage.',
            ]);
        }

        if ((int) $target->id === (int) $lead->stage_id) {
            return $lead;
        }
        if ($target->isReserved()) {
            throw ValidationException::withMessages(['status' => '"' . $target->name . '" is set by the quotation workflow only.']);
        }
        if ($target->needs_approval) {
            throw ValidationException::withMessages(['status' => 'Moving to "' . $target->name . '" needs a head\'s approval - move it in the app.']);
        }

        $context = array_intersect_key($valid, array_flip(['reason', 'lost_reason_id', 'lost_reason', 'follow_up_at', 'expected_close_date', 'estimated_value']));

        if ($target->isWonStage()) {
            if (! $lead->isOpen()) {
                $lead = $this->leads->reopen($lead, null, $valid['reason'] ?? 'Reopened from the API');
            }

            return $this->leads->convertToCustomer($lead);
        }

        if ($target->isLostStage()) {
            if (! $lead->isOpen()) {
                $lead = $this->leads->reopen($lead, null, $valid['reason'] ?? 'Reopened from the API');
            }

            return $this->leads->markLost($lead->fresh(['stage', 'project']), $context['lost_reason_id'] ?? null, $context['lost_reason'] ?? null);
        }

        if (! $lead->isOpen()) {
            $lead = $this->leads->reopen($lead, null, $valid['reason'] ?? 'Reopened from the API')->fresh(['stage', 'project']);
            if ((int) $lead->stage_id === (int) $target->id) {
                return $lead;
            }
        }

        if ($target->isOnHold()) {
            return $this->leads->putOnHold($lead, $valid['reason'] ?? null);
        }

        return $this->leads->moveStage($lead, $target->id, null, $context);
    }

    /** The lead as the external API returns it. */
    public function presentLead(Lead $lead): array
    {
        $lead->loadMissing(['stage', 'project', 'customFieldValues']);
        $custom = $this->customFieldsOf($lead->project_id);
        $keys   = $this->customFieldKeys($custom);

        $fields = [];
        foreach ($lead->customFieldValues as $value) {
            if (isset($keys[$value->custom_field_id])) {
                $fields[$keys[$value->custom_field_id]] = $value->value;
            }
        }

        return [
            'id'              => $lead->id,
            'external_id'     => $lead->external_id,
            'name'            => $lead->name,
            'company'         => $lead->company,
            'email'           => $lead->email,
            'phone'           => $lead->phone,
            'source'          => $lead->source,
            'status'          => $lead->stage?->system_key,
            'status_label'    => LeadStage::statusLabel($lead->stage?->system_key),
            'stage'           => $lead->stage ? ['id' => $lead->stage->id, 'name' => $lead->stage->name] : null,
            'pipeline'        => $lead->project ? ['id' => $lead->project->id, 'name' => $lead->project->name] : null,
            'is_open'         => $lead->isOpen(),
            'is_won'          => $lead->isWon(),
            'is_lost'         => $lead->isLost(),
            'lost_reason'     => $lead->lost_reason,
            'estimated_value' => $lead->estimated_value !== null ? (float) $lead->estimated_value : null,
            'notes'           => $lead->notes,
            'fields'          => (object) $fields,
            'needs_review'    => (bool) $lead->needs_review,
            'customer_id'     => $lead->customer_id,
            'converted_at'    => $lead->converted_at?->toIso8601String(),
            'created_at'      => $lead->created_at?->toIso8601String(),
            'updated_at'      => $lead->updated_at?->toIso8601String(),
        ];
    }

    /** The lead's stage changes, newest first. */
    public function statusHistory(Lead $lead): array
    {
        return $this->leads->stageLogsForLead($lead)->map(fn ($log) => [
            'from'       => $log->fromStage ? ['id' => $log->fromStage->id, 'name' => $log->fromStage->name, 'status' => $log->fromStage->system_key] : null,
            'to'         => $log->toStage ? ['id' => $log->toStage->id, 'name' => $log->toStage->name, 'status' => $log->toStage->system_key] : null,
            'reason'     => $log->reason,
            'changed_by' => $log->changedBy?->name,
            'at'         => $log->created_at?->toIso8601String(),
        ])->values()->all();
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    private function formFor(Business $business, ?string $token, mixed $formId): ?LeadForm
    {
        if (blank($token) && blank($formId)) {
            return null;
        }

        $form = LeadForm::query()
            ->with('project')
            ->whereHas('project', fn ($q) => $q->where('business_id', $business->id))
            ->when(filled($token), fn ($q) => $q->where('token', $token), fn ($q) => $q->whereKey((int) $formId))
            ->first();

        if ($form === null) {
            throw ValidationException::withMessages([filled($token) ? 'form_token' : 'form_id' => 'No form with this ' . (filled($token) ? 'token.' : 'id.')]);
        }

        return $form;
    }

    /** @return Collection<int, LeadCustomField> keyed by id */
    private function customFieldsOf(int $projectId): Collection
    {
        return LeadCustomField::query()->where('project_id', $projectId)->orderBy('sort_order')->orderBy('id')->get()->keyBy('id');
    }

    /**
     * id => readable key. A label that is empty, clashes with a core field or with another
     * field's label falls back to custom_{id}.
     *
     * @return array<int, string>
     */
    private function customFieldKeys(Collection $custom): array
    {
        $slugs = $custom->map(fn (LeadCustomField $cf) => Str::slug((string) $cf->label, '_'));
        $counts = $slugs->countBy();

        return $custom->mapWithKeys(function (LeadCustomField $cf, int $id) use ($slugs, $counts) {
            $slug = $slugs[$id];
            $bad  = $slug === '' || in_array($slug, self::CORE_FIELDS, true) || in_array($slug, ['fields', 'notes', 'source', 'external_id', 'estimated_value', 'form_token', 'form_id', 'pipeline_id'], true)
                || $counts[$slug] > 1 || preg_match('/^(custom|field)_\d/', $slug) === 1;

            return [$id => $bad ? 'custom_' . $id : $slug];
        })->all();
    }

    private function customFieldIdOfPath(LeadForm $form, string $path): ?int
    {
        $field = (string) ($form->fieldBlocksWithPaths()[$path]['field'] ?? '');

        return str_starts_with($field, 'custom:') ? (int) substr($field, 7) : null;
    }
}
