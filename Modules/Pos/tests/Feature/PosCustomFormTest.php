<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Pos\Models\CustomForm;
use Modules\Pos\Services\PosCustomFormService;

// Custom Form Manager: templates, layout cleaning and one default form per purpose.
// Builds only the tables it touches.
beforeEach(function () {
    foreach ([
        'database/migrations/0001_01_01_000000_create_users_table.php',
        'Modules/Business/database/migrations/2026_04_30_103500_create_businesses_table.php',
        'Modules/Settings/database/migrations/2026_04_30_181900_create_settings_table.php',
        'Modules/Pos/database/migrations/2026_12_08_120000_create_pos_custom_forms_table.php',
    ] as $file) {
        (require base_path($file))->up();
    }
});

function cfBusiness(): Business
{
    $userId = DB::table('users')->insertGetId([
        'name' => 'Owner', 'email' => 'owner'.uniqid().'@example.test', 'password' => 'x',
    ]);

    return Business::findOrFail(DB::table('businesses')->insertGetId(['user_id' => $userId, 'name' => 'Abc Solution', 'category' => 'retail']));
}

function cfFields(array $sections): array
{
    return collect($sections)->flatMap(fn ($s) => $s['fields'])->all();
}

it('ships templates for installments and job orders with NIC copies and guarantors', function () {
    $presets = collect(app(PosCustomFormService::class)->presets());

    expect($presets->pluck('key')->all())->toContain('installment_application', 'guarantor_form', 'repair_job_intake');

    $inst = $presets->firstWhere('key', 'installment_application');
    $guarantor = collect($inst['sections'])->firstWhere('title', 'Guarantor');
    $types = collect(cfFields($inst['sections']))->pluck('type');

    expect($inst['purpose'])->toBe('installment')
        ->and($types)->toContain('nic', 'id_copy', 'yesno')
        ->and($types)->not->toContain('signature')
        ->and($guarantor['repeat'])->toBeTrue()
        ->and($guarantor['min'])->toBe(1)
        ->and($guarantor['max'])->toBe(2);

    // Keys are unique across the form even though customer and guarantor share labels
    $keys = collect(cfFields($inst['sections']))->pluck('key');
    expect($keys->unique()->count())->toBe($keys->count());
});

it('creates a form from a template and makes the first one of a purpose the default', function () {
    $svc = app(PosCustomFormService::class);
    $biz = cfBusiness();

    $a = $svc->create($biz, ['preset' => 'installment_application']);
    $b = $svc->create($biz, ['preset' => 'guarantor_form', 'name' => 'Guarantor only']);

    expect($a->name)->toBe('Installment application')
        ->and($a->preset_key)->toBe('installment_application')
        ->and($a->is_default)->toBeTrue()
        ->and($b->name)->toBe('Guarantor only')
        ->and($b->is_default)->toBeFalse();

    $svc->update($b, ['is_default' => true]);
    expect($a->fresh()->is_default)->toBeFalse()
        ->and($b->fresh()->is_default)->toBeTrue();

    // Deleting the default hands it to the remaining form
    $svc->delete($b->fresh());
    expect($a->fresh()->is_default)->toBeTrue();
});

it('cleans the layout and keeps field keys when labels are renamed', function () {
    $svc = app(PosCustomFormService::class);
    $form = $svc->create(cfBusiness(), [
        'name' => 'Test',
        'sections' => [[
            'title' => 'Customer',
            'fields' => [
                ['type' => 'text', 'label' => 'Full name', 'width' => 'huge'],
                ['type' => 'evil', 'label' => 'Full name'],
                ['type' => 'select', 'label' => 'Colour', 'options' => ['Red', '', 'Red', 'Blue']],
                ['type' => 'heading', 'label' => 'Note', 'required' => true],
            ],
        ]],
        'settings' => ['accent_color' => 'red', 'intro' => '  Hello  '],
    ]);

    $fields = $form->sections[0]['fields'];
    expect($fields[0]['key'])->toBe('full_name')
        ->and($fields[0]['width'])->toBe('half')
        ->and($fields[1]['type'])->toBe('text')
        ->and($fields[1]['key'])->toBe('full_name_2')
        ->and($fields[2]['options'])->toBe(['Red', 'Blue'])
        ->and($fields[3]['required'])->toBeFalse()
        ->and($form->settings['accent_color'])->toBe('#2563eb')
        ->and($form->settings['intro'])->toBe('Hello');

    $sections = $form->sections;
    $sections[0]['fields'][0]['label'] = 'Customer name';
    $form = $svc->update($form, ['sections' => $sections]);

    expect($form->sections[0]['fields'][0]['key'])->toBe('full_name')
        ->and($form->sections[0]['fields'][0]['id'])->toBe($fields[0]['id']);
});

it('duplicates a form with new ids and needs a name for a blank form', function () {
    $svc = app(PosCustomFormService::class);
    $biz = cfBusiness();
    $form = $svc->create($biz, ['preset' => 'repair_job_intake']);
    $copy = $svc->duplicate($form);

    expect($copy->name)->toBe('Repair job intake (copy)')
        ->and($copy->is_default)->toBeFalse()
        ->and($copy->sections[0]['id'])->not->toBe($form->sections[0]['id'])
        ->and(CustomForm::count())->toBe(2);

    expect(fn () => $svc->create($biz, ['name' => '   ']))->toThrow(ValidationException::class);
});
