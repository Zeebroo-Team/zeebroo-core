<?php

namespace Modules\Pos\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Pos\Models\CustomForm;

/**
 * Custom Form Manager (desktop account menu).
 *
 * A business designs its own forms - installment applications, guarantor
 * details, repair job intake, customer registration - from a blank page or
 * from one of the built-in templates (presets()).
 *
 * Layout shape (`sections`, cleaned by cleanSections()):
 *   [
 *     { id, title, description, repeat, min, max, add_label, fields: [
 *         { id, key, type, label, placeholder, help, required, width,
 *           options[] (select / radio / checkbox), accept + multiple (file),
 *           nic_check (nic) }
 *     ] }
 *   ]
 *  - a repeating section (repeat = true) is filled min..max times, e.g. guarantors
 *  - `key` names the answer when the form is filled; it stays the same when the
 *    label is renamed, and is unique within the form
 *
 * One form per purpose can be the default: the one job orders / installment
 * sales open first.
 */
class PosCustomFormService
{
    public const PURPOSES = [
        'installment' => 'Installment',
        'job' => 'Job / repair',
        'service' => 'Service booking',
        'customer' => 'Customer',
        'general' => 'General',
    ];

    public const FIELD_TYPES = [
        'heading', 'text', 'textarea', 'number', 'amount', 'phone', 'email', 'date',
        'nic', 'select', 'radio', 'checkbox', 'yesno', 'file', 'id_copy', 'signature',
    ];

    public const OPTION_TYPES = ['select', 'radio', 'checkbox'];

    public const WIDTHS = ['full', 'half', 'third'];

    public const FILE_ACCEPT = ['image', 'document', 'any'];

    public const MAX_FORMS = 100;

    public const MAX_SECTIONS = 30;

    public const MAX_FIELDS = 200;

    public const MAX_OPTIONS = 50;

    private const HEX_RE = '/^#[0-9a-fA-F]{6}$/';

    private const ID_RE = '/^[A-Za-z0-9_-]{1,40}$/';

    // ── Reading ────────────────────────────────────────────────────────────

    /** Everything the manager needs in one call. */
    public function payload(Business $business, bool $canEdit): array
    {
        return [
            'forms' => $this->forms($business)->map(fn (CustomForm $f) => $this->present($f))->values()->all(),
            'presets' => $this->presets(),
            'purposes' => collect(self::PURPOSES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values()->all(),
            'business' => $this->businessInfo($business),
            'can_edit' => $canEdit,
            'limits' => [
                'max_forms' => self::MAX_FORMS,
                'max_sections' => self::MAX_SECTIONS,
                'max_fields' => self::MAX_FIELDS,
            ],
        ];
    }

    /** @return Collection<int, CustomForm> */
    public function forms(Business $business): Collection
    {
        return CustomForm::query()
            ->where('business_id', $business->id)
            ->orderByDesc('is_default')
            ->orderBy('purpose')
            ->orderBy('name')
            ->get();
    }

    public function find(Business $business, int $id): CustomForm
    {
        return CustomForm::query()->where('business_id', $business->id)->findOrFail($id);
    }

    public function present(CustomForm $form): array
    {
        $sections = $form->sections ?? [];

        return [
            'id' => $form->id,
            'name' => $form->name,
            'description' => $form->description,
            'purpose' => $form->purpose,
            'preset_key' => $form->preset_key,
            'is_default' => (bool) $form->is_default,
            'is_active' => (bool) $form->is_active,
            'settings' => $this->cleanSettings($form->settings ?? []),
            'sections' => $sections,
            'field_count' => $this->countInputs($sections),
            'created_at' => $form->created_at?->toIso8601String(),
            'updated_at' => $form->updated_at?->toIso8601String(),
        ];
    }

    // ── Writing ────────────────────────────────────────────────────────────

    /**
     * New form: from a template when `preset` is given (its layout, renamed if
     * `name` is given), otherwise from the posted layout (or an empty one).
     */
    public function create(Business $business, array $data, ?int $userId = null): CustomForm
    {
        if (CustomForm::query()->where('business_id', $business->id)->count() >= self::MAX_FORMS) {
            throw ValidationException::withMessages(['name' => 'You can keep up to '.self::MAX_FORMS.' forms. Delete one you no longer use first.']);
        }

        $presetKey = isset($data['preset']) ? (string) $data['preset'] : null;
        if ($presetKey !== null && $presetKey !== '') {
            $preset = collect($this->presets())->firstWhere('key', $presetKey);
            if ($preset === null) {
                throw ValidationException::withMessages(['preset' => 'That template does not exist.']);
            }
            $data = array_merge([
                'description' => $preset['description'],
                'purpose' => $preset['purpose'],
                'settings' => $preset['settings'],
                'sections' => $preset['sections'],
            ], array_filter($data, fn ($v) => $v !== null && $v !== ''), [
                'name' => trim((string) ($data['name'] ?? '')) !== '' ? $data['name'] : $preset['name'],
            ]);
        } else {
            $presetKey = null;
        }

        $purpose = $this->purpose($data['purpose'] ?? 'general');
        $form = new CustomForm([
            'business_id' => $business->id,
            'name' => $this->name($data['name'] ?? ''),
            'description' => $this->str($data, 'description', 255),
            'purpose' => $purpose,
            'preset_key' => $presetKey,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'settings' => $this->cleanSettings($data['settings'] ?? []),
            'sections' => $this->cleanSections($data['sections'] ?? [['title' => 'Details', 'fields' => []]]),
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);

        // The first form of a purpose becomes its default
        $form->is_default = ! empty($data['is_default'])
            || ! CustomForm::query()->where('business_id', $business->id)->where('purpose', $purpose)->exists();
        $form->save();
        $this->keepOneDefault($form);

        return $form->refresh();
    }

    public function update(CustomForm $form, array $data, ?int $userId = null): CustomForm
    {
        $oldPurpose = $form->purpose;

        if (array_key_exists('name', $data)) {
            $form->name = $this->name($data['name']);
        }
        if (array_key_exists('description', $data)) {
            $form->description = $this->str($data, 'description', 255);
        }
        if (array_key_exists('purpose', $data)) {
            $form->purpose = $this->purpose($data['purpose']);
        }
        if (array_key_exists('is_active', $data)) {
            $form->is_active = (bool) $data['is_active'];
        }
        if (array_key_exists('settings', $data)) {
            $form->settings = $this->cleanSettings((array) $data['settings']);
        }
        if (array_key_exists('sections', $data)) {
            $form->sections = $this->cleanSections((array) $data['sections']);
        }
        if (array_key_exists('is_default', $data)) {
            $form->is_default = (bool) $data['is_default'];
        } elseif ($oldPurpose !== $form->purpose) {
            $form->is_default = false; // moved to another purpose: that one keeps its default
        }
        // A switched off form cannot be the one opened first
        if (! $form->is_active) {
            $form->is_default = false;
        }

        $form->updated_by = $userId;
        $form->save();
        $this->keepOneDefault($form);
        if ($oldPurpose !== $form->purpose) {
            $this->ensureDefault($form->business_id, $oldPurpose);
        }

        return $form->refresh();
    }

    public function duplicate(CustomForm $form, ?int $userId = null): CustomForm
    {
        $business = Business::findOrFail($form->business_id);

        return $this->create($business, [
            'name' => Str::limit($form->name.' (copy)', 120, ''),
            'description' => $form->description,
            'purpose' => $form->purpose,
            'settings' => $form->settings ?? [],
            'sections' => $this->freshIds($form->sections ?? []),
            'is_default' => false,
        ], $userId);
    }

    public function delete(CustomForm $form): void
    {
        $businessId = $form->business_id;
        $purpose = $form->purpose;
        $form->delete();
        $this->ensureDefault($businessId, $purpose);
    }

    // ── Defaults ───────────────────────────────────────────────────────────

    private function keepOneDefault(CustomForm $form): void
    {
        if ($form->is_default) {
            CustomForm::query()
                ->where('business_id', $form->business_id)
                ->where('purpose', $form->purpose)
                ->whereKeyNot($form->id)
                ->where('is_default', true)
                ->update(['is_default' => false]);
        }
    }

    /** After a delete or move, the purpose falls back to its oldest active form. */
    private function ensureDefault(int $businessId, string $purpose): void
    {
        $q = CustomForm::query()->where('business_id', $businessId)->where('purpose', $purpose);
        if ((clone $q)->where('is_default', true)->exists()) {
            return;
        }
        $next = (clone $q)->where('is_active', true)->orderBy('id')->first();
        $next?->forceFill(['is_default' => true])->save();
    }

    // ── Cleaning ───────────────────────────────────────────────────────────

    public function defaultSettings(): array
    {
        return [
            'accent_color' => '#2563eb',
            'show_logo' => true,
            'show_business_name' => true,
            'intro' => null,
            'footer_note' => null,
        ];
    }

    public function cleanSettings(array $s): array
    {
        $d = $this->defaultSettings();
        $accent = (string) ($s['accent_color'] ?? '');

        return [
            'accent_color' => preg_match(self::HEX_RE, $accent) ? strtolower($accent) : $d['accent_color'],
            'show_logo' => array_key_exists('show_logo', $s) ? (bool) $s['show_logo'] : $d['show_logo'],
            'show_business_name' => array_key_exists('show_business_name', $s) ? (bool) $s['show_business_name'] : $d['show_business_name'],
            'intro' => $this->str($s, 'intro', 1000),
            'footer_note' => $this->str($s, 'footer_note', 2000),
        ];
    }

    public function cleanSections(array $sections): array
    {
        $usedIds = [];
        $usedKeys = [];
        $fieldCount = 0;
        $out = [];

        foreach (array_slice(array_values(array_filter($sections, 'is_array')), 0, self::MAX_SECTIONS) as $i => $sec) {
            $repeat = (bool) ($sec['repeat'] ?? false);
            $min = $this->int($sec['min'] ?? null, 0, 10, 1);
            $max = max($min, $this->int($sec['max'] ?? null, 1, 10, 3));
            $fields = [];

            foreach (array_values(array_filter((array) ($sec['fields'] ?? []), 'is_array')) as $f) {
                if ($fieldCount >= self::MAX_FIELDS) {
                    break;
                }
                $type = in_array($f['type'] ?? null, self::FIELD_TYPES, true) ? $f['type'] : 'text';
                $label = $this->str($f, 'label', 160) ?? ($type === 'heading' ? 'Heading' : 'Untitled field');

                $field = [
                    'id' => $this->uniqueId($f['id'] ?? null, 'f', $usedIds),
                    'key' => $this->uniqueKey($f['key'] ?? null, $label, $usedKeys),
                    'type' => $type,
                    'label' => $label,
                    'placeholder' => $this->str($f, 'placeholder', 160),
                    'help' => $this->str($f, 'help', 300),
                    'required' => $type === 'heading' ? false : (bool) ($f['required'] ?? false),
                    'width' => in_array($f['width'] ?? null, self::WIDTHS, true) ? $f['width'] : ($type === 'heading' || $type === 'textarea' ? 'full' : 'half'),
                ];

                if (in_array($type, self::OPTION_TYPES, true)) {
                    $opts = collect((array) ($f['options'] ?? []))
                        ->map(fn ($o) => Str::limit(trim((string) (is_array($o) ? ($o['label'] ?? '') : $o)), 120, ''))
                        ->filter(fn ($o) => $o !== '')
                        ->unique()
                        ->take(self::MAX_OPTIONS)
                        ->values()
                        ->all();
                    $field['options'] = $opts ?: ['Option 1', 'Option 2'];
                }
                if ($type === 'file') {
                    $field['accept'] = in_array($f['accept'] ?? null, self::FILE_ACCEPT, true) ? $f['accept'] : 'any';
                    $field['multiple'] = (bool) ($f['multiple'] ?? false);
                }
                if ($type === 'nic') {
                    $field['nic_check'] = array_key_exists('nic_check', $f) ? (bool) $f['nic_check'] : true;
                }

                $fields[] = $field;
                $fieldCount++;
            }

            $out[] = [
                'id' => $this->uniqueId($sec['id'] ?? null, 's', $usedIds),
                'title' => $this->str($sec, 'title', 120) ?? 'Section '.($i + 1),
                'description' => $this->str($sec, 'description', 300),
                'repeat' => $repeat,
                'min' => $repeat ? $min : 1,
                'max' => $repeat ? $max : 1,
                'add_label' => $repeat ? ($this->str($sec, 'add_label', 60) ?? 'Add another') : null,
                'fields' => $fields,
            ];
        }

        return $out ?: [[
            'id' => $this->uniqueId(null, 's', $usedIds),
            'title' => 'Details', 'description' => null, 'repeat' => false, 'min' => 1, 'max' => 1, 'add_label' => null, 'fields' => [],
        ]];
    }

    /** Fields that take an answer (headings are only text on the page). */
    public function countInputs(array $sections): int
    {
        return collect($sections)->sum(fn ($s) => collect($s['fields'] ?? [])->where('type', '!=', 'heading')->count());
    }

    private function freshIds(array $sections): array
    {
        return array_map(function ($s) {
            $s['id'] = null;
            $s['fields'] = array_map(fn ($f) => array_merge($f, ['id' => null]), $s['fields'] ?? []);

            return $s;
        }, $sections);
    }

    private function uniqueId(mixed $id, string $prefix, array &$used): string
    {
        $id = is_string($id) && preg_match(self::ID_RE, $id) && ! isset($used[$id]) ? $id : null;
        while ($id === null || isset($used[$id])) {
            $id = $prefix.Str::lower(Str::random(8));
        }
        $used[$id] = true;

        return $id;
    }

    private function uniqueKey(mixed $key, string $label, array &$used): string
    {
        if (is_string($key) && preg_match('/^[a-z][a-z0-9_]{0,47}$/', $key)) {
            $base = $key; // kept as saved, so answers stay linked when the label is renamed
        } else {
            $base = trim(Str::slug($label, '_'), '_') ?: 'field';
            if (! preg_match('/^[a-z]/', $base)) {
                $base = 'f_'.$base;
            }
            $base = rtrim(substr($base, 0, 36), '_');
        }
        $candidate = $base;
        $n = 2;
        while (isset($used[$candidate])) {
            $candidate = $base.'_'.$n++;
        }
        $used[$candidate] = true;

        return $candidate;
    }

    private function name(mixed $name): string
    {
        $name = trim((string) $name);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Give the form a name.']);
        }

        return Str::limit($name, 120, '');
    }

    private function purpose(mixed $p): string
    {
        return array_key_exists((string) $p, self::PURPOSES) ? (string) $p : 'general';
    }

    private function str(array $a, string $k, int $max): ?string
    {
        $v = trim((string) ($a[$k] ?? ''));

        return $v === '' ? null : Str::limit($v, $max, '');
    }

    private function int(mixed $v, int $min, int $max, int $default): int
    {
        return is_numeric($v) ? max($min, min($max, (int) $v)) : $default;
    }

    private function businessInfo(Business $business): array
    {
        $logo = '';
        try {
            $logo = (string) (app(PosSettingsService::class)->forBusiness($business)['business_logo_url'] ?? '');
        } catch (\Throwable) {
            // The forms work without a logo
        }

        return ['name' => (string) $business->name, 'logo_url' => $logo !== '' ? $logo : null];
    }

    // ── Templates ──────────────────────────────────────────────────────────

    /**
     * Built-in templates. Each is a complete, cleaned layout so the manager can
     * preview it before the business makes its own copy.
     */
    public function presets(): array
    {
        $f = fn (string $label, string $type = 'text', string $width = 'half', array $extra = []) => array_merge(
            ['label' => $label, 'type' => $type, 'width' => $width], $extra
        );
        $req = ['required' => true];

        $person = fn (bool $required) => [
            $f('Full name', 'text', 'full', $required ? $req : []),
            $f('Name with initials', 'text', 'half'),
            $f('NIC number', 'nic', 'half', ($required ? $req : []) + ['placeholder' => '200012345678 or 991234567V']),
            $f('Date of birth', 'date', 'third'),
            $f('Mobile number', 'phone', 'third', $required ? $req : []),
            $f('Other phone', 'phone', 'third'),
            $f('Permanent address', 'textarea', 'full', $required ? $req : []),
        ];

        $templates = [
            [
                'key' => 'installment_application',
                'name' => 'Installment application',
                'description' => 'Customer, income and two guarantors with NIC copies - for easy payment sales.',
                'purpose' => 'installment',
                'icon' => 'fa-file-signature',
                'settings' => [
                    'accent_color' => '#2563eb',
                    'intro' => 'Please fill in every required field. Attach clear copies of the NIC (front and back) for the customer and each guarantor.',
                    'footer_note' => 'I confirm the details above are true. I agree to pay every installment on or before its due date. If I fail to pay, the business may contact my guarantors and take back the item.',
                ],
                'sections' => [
                    ['title' => 'Customer details', 'fields' => array_merge($person(true), [
                        $f('Current address (if different)', 'textarea', 'full'),
                        $f('Email', 'email', 'half'),
                        $f('Civil status', 'select', 'half', ['options' => ['Single', 'Married', 'Other']]),
                    ])],
                    ['title' => 'Work and income', 'fields' => [
                        $f('Occupation', 'text', 'half', $req),
                        $f('Employer / workplace', 'text', 'half'),
                        $f('Workplace address', 'textarea', 'full'),
                        $f('Monthly income', 'amount', 'half', $req),
                        $f('Years in this job', 'number', 'half'),
                    ]],
                    ['title' => 'Customer documents', 'fields' => [
                        $f('NIC copy', 'id_copy', 'full', $req + ['help' => 'Front and back of the national identity card']),
                        $f('Proof of address', 'file', 'half', ['accept' => 'any', 'help' => 'Utility bill or Grama Niladhari certificate']),
                        $f('Customer photo', 'file', 'half', ['accept' => 'image']),
                    ]],
                    ['title' => 'Guarantor', 'description' => 'A person who agrees to pay if the customer does not.', 'repeat' => true, 'min' => 1, 'max' => 2, 'add_label' => 'Add another guarantor', 'fields' => array_merge($person(true), [
                        $f('Relationship to customer', 'select', 'half', $req + ['options' => ['Parent', 'Spouse', 'Brother / sister', 'Relative', 'Friend', 'Colleague', 'Other']]),
                        $f('Occupation', 'text', 'half'),
                        $f('Guarantor NIC copy', 'id_copy', 'full', $req),
                    ])],
                    ['title' => 'Agreement', 'fields' => [
                        $f('Customer agreed to the installment terms', 'yesno', 'half', $req),
                    ]],
                ],
            ],
            [
                'key' => 'guarantor_form',
                'name' => 'Guarantor details',
                'description' => 'One guarantor with NIC and NIC copy, to add to an existing account.',
                'purpose' => 'installment',
                'icon' => 'fa-user-shield',
                'settings' => [
                    'accent_color' => '#7c3aed',
                    'footer_note' => 'I agree to pay the remaining balance if the customer named above fails to pay.',
                ],
                'sections' => [
                    ['title' => 'Customer', 'fields' => [
                        $f('Customer name', 'text', 'half', $req),
                        $f('Customer NIC', 'nic', 'half', $req),
                        $f('Account / invoice number', 'text', 'half'),
                    ]],
                    ['title' => 'Guarantor', 'fields' => array_merge($person(true), [
                        $f('Relationship to customer', 'text', 'half', $req),
                        $f('Occupation', 'text', 'half'),
                        $f('Monthly income', 'amount', 'half'),
                        $f('NIC copy', 'id_copy', 'full', $req),
                        $f('Guarantor agreed to pay if the customer does not', 'yesno', 'half', $req),
                    ])],
                ],
            ],
            [
                'key' => 'repair_job_intake',
                'name' => 'Repair job intake',
                'description' => 'Device, serial, password, condition, fault and items received - for job types.',
                'purpose' => 'job',
                'icon' => 'fa-screwdriver-wrench',
                'settings' => [
                    'accent_color' => '#ea580c',
                    'footer_note' => 'Items not collected within 60 days of the repair being done may be disposed of. The business is not responsible for data on the device - please keep a backup.',
                ],
                'sections' => [
                    ['title' => 'Customer', 'fields' => [
                        $f('Customer name', 'text', 'half', $req),
                        $f('Mobile number', 'phone', 'half', $req),
                        $f('NIC number', 'nic', 'half'),
                        $f('Address', 'text', 'half'),
                    ]],
                    ['title' => 'Device', 'fields' => [
                        $f('Device type', 'select', 'third', $req + ['options' => ['Laptop', 'Desktop', 'Mobile phone', 'Tablet', 'Printer', 'Monitor', 'Other']]),
                        $f('Brand', 'text', 'third', $req),
                        $f('Model', 'text', 'third'),
                        $f('Serial / IMEI number', 'text', 'half'),
                        $f('Password / pattern', 'text', 'half', ['help' => 'Only if the customer agrees to share it for testing']),
                        $f('Condition when received', 'textarea', 'full', ['placeholder' => 'Scratches, cracks, missing screws...']),
                        $f('Device photos', 'file', 'full', ['accept' => 'image', 'multiple' => true]),
                    ]],
                    ['title' => 'Problem and items received', 'fields' => [
                        $f('Fault reported by customer', 'textarea', 'full', $req),
                        $f('Accessories received', 'text', 'full', ['placeholder' => 'Charger, battery, bag, cable, SIM card']),
                        $f('Under warranty', 'yesno', 'third'),
                        $f('Estimated cost', 'amount', 'third'),
                        $f('Expected ready date', 'date', 'third'),
                        $f('Received by', 'text', 'half'),
                    ]],
                ],
            ],
            [
                'key' => 'service_booking',
                'name' => 'Service booking',
                'description' => 'Visit or appointment request with preferred date and service details.',
                'purpose' => 'service',
                'icon' => 'fa-calendar-check',
                'settings' => ['accent_color' => '#0d9488'],
                'sections' => [
                    ['title' => 'Contact', 'fields' => [
                        $f('Name', 'text', 'half', $req),
                        $f('Mobile number', 'phone', 'half', $req),
                        $f('Email', 'email', 'half'),
                        $f('Service address', 'textarea', 'full'),
                    ]],
                    ['title' => 'Booking', 'fields' => [
                        $f('Service needed', 'select', 'half', $req + ['options' => ['Installation', 'Repair', 'Maintenance', 'Inspection', 'Other']]),
                        $f('Preferred date', 'date', 'third', $req),
                        $f('Preferred time', 'radio', 'full', ['options' => ['Morning', 'Afternoon', 'Evening']]),
                        $f('Details', 'textarea', 'full'),
                    ]],
                ],
            ],
            [
                'key' => 'customer_kyc',
                'name' => 'Customer registration (KYC)',
                'description' => 'Identity check for credit customers and new accounts.',
                'purpose' => 'customer',
                'icon' => 'fa-id-card',
                'settings' => [
                    'accent_color' => '#0891b2',
                    'footer_note' => 'I confirm the information given is true and correct.',
                ],
                'sections' => [
                    ['title' => 'Personal details', 'fields' => array_merge($person(true), [
                        $f('Gender', 'radio', 'half', ['options' => ['Male', 'Female', 'Other']]),
                        $f('Email', 'email', 'half'),
                    ])],
                    ['title' => 'Documents', 'fields' => [
                        $f('NIC copy', 'id_copy', 'full', $req),
                        $f('Photo', 'file', 'half', ['accept' => 'image']),
                    ]],
                ],
            ],
            [
                'key' => 'warranty_claim',
                'name' => 'Warranty claim',
                'description' => 'Invoice, product, serial number and the problem, with photos.',
                'purpose' => 'job',
                'icon' => 'fa-shield-halved',
                'settings' => ['accent_color' => '#16a34a'],
                'sections' => [
                    ['title' => 'Purchase', 'fields' => [
                        $f('Customer name', 'text', 'half', $req),
                        $f('Mobile number', 'phone', 'half', $req),
                        $f('Invoice number', 'text', 'third', $req),
                        $f('Purchase date', 'date', 'third', $req),
                        $f('Product', 'text', 'third', $req),
                        $f('Serial number', 'text', 'half'),
                    ]],
                    ['title' => 'Problem', 'fields' => [
                        $f('What is wrong?', 'textarea', 'full', $req),
                        $f('Photos', 'file', 'full', ['accept' => 'image', 'multiple' => true]),
                        $f('Invoice copy', 'file', 'half', ['accept' => 'any']),
                    ]],
                ],
            ],
        ];

        return array_map(function (array $t) {
            $t['settings'] = $this->cleanSettings($t['settings'] ?? []);
            $t['sections'] = $this->cleanSections($t['sections']);
            $t['field_count'] = $this->countInputs($t['sections']);

            return $t;
        }, $templates);
    }
}
