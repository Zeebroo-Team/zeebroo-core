<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\HRManagement\Models\PayrollCycle;
use Modules\HRManagement\Models\PayrollItem;
use Modules\HRManagement\Services\PayrollAttendanceService;
use Modules\HRManagement\Services\PayrollComputationService;

// Payroll > Compute All: days without pay and overtime come from Attendance, Adjust values stay.
beforeEach(function () {
    Schema::create('users', fn (Blueprint $t) => $t->id());
    Schema::create('businesses', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id');
        $t->string('name');
        $t->timestamps();
    });
    Schema::create('hr_employees', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('full_name');
        $t->string('employee_id', 64);
        $t->unsignedBigInteger('department_id')->nullable();
        $t->unsignedBigInteger('job_title_id')->nullable();
        $t->date('date_of_joining')->nullable();
        $t->boolean('profile_complete')->default(true);
        $t->decimal('basic_salary', 12, 2)->nullable();
        $t->decimal('salary', 12, 2)->nullable();
        $t->timestamps();
    });
    Schema::create('hr_employee_allowances', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('employee_id');
        $t->unsignedBigInteger('allowance_type_id');
        $t->decimal('amount', 12, 2);
        $t->timestamps();
    });
    foreach ([
        'Modules/Settings/database/migrations/2026_04_30_181900_create_settings_table.php',
        'Modules/HRManagement/database/migrations/2026_05_07_163800_create_hr_attendance_records_table.php',
        'Modules/HRManagement/database/migrations/2026_05_10_100000_create_hr_leave_requests_table.php',
        'Modules/HRManagement/database/migrations/2026_05_13_100000_create_hr_payroll_core_tables.php',
        'Modules/HRManagement/database/migrations/2026_10_22_120000_add_duration_columns_to_hr_leave_requests.php',
        'Modules/HRManagement/database/migrations/2026_10_22_130000_add_leave_request_id_to_hr_attendance_records.php',
    ] as $file) {
        (require base_path($file))->up();
    }

    DB::table('businesses')->insert(['id' => 7, 'user_id' => 1, 'name' => 'ABC']);
    DB::table('hr_employees')->insert([
        ['id' => 50, 'business_id' => 7, 'full_name' => 'Nimal', 'employee_id' => '0001', 'basic_salary' => 52000, 'salary' => 52000, 'date_of_joining' => null],
        ['id' => 51, 'business_id' => 7, 'full_name' => 'Kamala', 'employee_id' => '0002', 'basic_salary' => 26000, 'salary' => 26000, 'date_of_joining' => null],
    ]);
    DB::table('hr_payroll_rule_sets')->insert(['id' => 1, 'business_id' => 7, 'name' => 'Rules', 'effective_from' => '2026-01-01', 'is_active' => true]);
    DB::table('hr_payroll_cycles')->insert(['id' => 1, 'business_id' => 7, 'rule_set_id' => 1, 'name' => 'Sep', 'year' => 2026, 'month' => 9, 'period_start' => '2026-09-01', 'period_end' => '2026-09-30']);

    $this->record = fn (int $employee, string $date, string $status, ?string $in = null, ?string $out = null, ?int $minutes = null) => DB::table('hr_attendance_records')->insert([
        'business_id' => 7, 'employee_id' => $employee, 'work_date' => $date, 'status' => $status,
        'check_in_at' => $in ? "{$date} {$in}" : null, 'check_out_at' => $out ? "{$date} {$out}" : null, 'worked_minutes' => $minutes, 'source' => 'manual',
    ]);
    $this->halfLeave = fn (string $type, string $date) => DB::table('hr_leave_requests')->insert([
        'business_id' => 7, 'employee_id' => 50, 'leave_type' => $type, 'starts_on' => $date, 'ends_on' => $date, 'is_half_day' => true, 'status' => 'approved',
    ]);
    $this->compute = function (bool $days = true, bool $overtime = false): void {
        $cycle = PayrollCycle::with('business')->find(1);
        app(PayrollComputationService::class)->computeCycle($cycle, app(PayrollAttendanceService::class)->forCycle($cycle, ['days' => $days, 'overtime' => $overtime]));
    };
    $this->adjust = function (array $inputs): void {
        $cycle = PayrollCycle::with('business')->find(1);
        $item  = ($this->item)(50);
        app(PayrollComputationService::class)->computeEmployee($cycle, $item->employee, $inputs, app(PayrollAttendanceService::class)->forItem($cycle, $item));
    };
    $this->item = fn (int $employee) => PayrollItem::where('employee_id', $employee)->first();
    $this->net  = fn (int $employee = 50) => (float) ($this->item)($employee)->net_pay;
});

test('absent days and unpaid leave lower the salary, paid leave and missing records do not', function () {
    ($this->record)(50, '2026-09-01', 'absent');
    ($this->record)(50, '2026-09-02', 'unpaid_leave');
    ($this->record)(50, '2026-09-03', 'paid_leave');
    ($this->record)(50, '2026-10-01', 'absent'); // next month
    ($this->compute)();

    expect(($this->net)())->toBe(48000.0)      // 52,000 / 26 = 2,000 a day
        ->and(($this->net)(51))->toBe(26000.0); // nothing recorded
});

test('half days count as half, and paid half-day leave is not taken off', function () {
    ($this->halfLeave)('unpaid', '2026-09-01');
    ($this->record)(50, '2026-09-02', 'half_day');
    ($this->halfLeave)('casual', '2026-09-03');
    ($this->record)(50, '2026-09-03', 'half_day');
    ($this->compute)();

    expect(($this->net)())->toBe(50000.0);
});

test('without the switches attendance changes nothing', function () {
    ($this->record)(50, '2026-09-01', 'absent');
    ($this->record)(50, '2026-09-02', 'present', '09:00', '20:00', 660);
    ($this->compute)(false, false);

    expect(($this->net)())->toBe(52000.0)
        ->and(($this->item)(50)->snapshot_json['attendance'])->toBeNull();
});

test('overtime is paid with the number of the Attendance tab', function () {
    ($this->record)(50, '2026-09-02', 'present', '08:00', '22:00', 840);
    ($this->compute)(false, true);
    $item  = ($this->item)(50);
    $hours = $item->snapshot_json['attendance']['overtime_hours'];

    expect($hours)->toBeGreaterThan(0)
        ->and((float) $item->overtime_amount)->toBe(round($hours * round(52000 / 240, 2), 2));
});

test('values typed in with Adjust stay after Compute All and win over attendance', function () {
    ($this->record)(50, '2026-09-01', 'absent');
    ($this->compute)();
    ($this->adjust)(['attendance_days' => 25.5, 'overtime_hours' => 2, 'overtime_rate' => 500]);
    expect(($this->net)())->toBe(52000.0); // 51,000 + 1,000

    ($this->record)(50, '2026-09-02', 'absent');
    ($this->compute)();
    expect(($this->net)())->toBe(52000.0)
        ->and(($this->item)(50)->inputs_json)->toEqual(['attendance_days' => 25.5, 'overtime_hours' => 2, 'overtime_rate' => 500]);
});

test('adjusting overtime keeps the days from attendance, and they are read again', function () {
    ($this->record)(50, '2026-09-01', 'absent');
    ($this->compute)();
    ($this->adjust)(['overtime_hours' => 1, 'overtime_rate' => 500]);
    expect(($this->net)())->toBe(50500.0)
        ->and(($this->item)(50)->inputs_json)->not->toHaveKey('attendance_days');

    ($this->record)(50, '2026-09-02', 'absent');
    ($this->compute)();
    expect(($this->net)())->toBe(48500.0);
});

test('typed days without pay lower the salary', function () {
    ($this->compute)(false);
    ($this->adjust)(['leave_without_pay_days' => 3]);

    expect(($this->net)())->toBe(46000.0);
});

test('a rule that takes the days off itself does not make them count twice', function () {
    DB::table('hr_payroll_rules')->insert(['rule_set_id' => 1, 'code' => 'LWP', 'name' => 'No pay', 'component_type' => 'deduction', 'calculation_mode' => 'formula',
        'config_json' => json_encode(['formula' => 'leave_without_pay_days*2000'])]);
    ($this->record)(50, '2026-09-01', 'absent');
    ($this->compute)();

    expect(($this->net)())->toBe(50000.0);
});

test('whoever missed every work day gets no salary, and days before joining do not count', function () {
    for ($d = 1; $d <= 30; $d++) {
        ($this->record)(50, sprintf('2026-09-%02d', $d), date('N', strtotime("2026-09-{$d}")) < 6 ? 'absent' : 'weekend');
    }
    DB::table('hr_employees')->where('id', 51)->update(['date_of_joining' => '2026-09-16']);
    ($this->record)(51, '2026-09-10', 'absent');
    ($this->compute)();

    expect(($this->net)())->toBe(0.0)
        ->and(($this->net)(51))->toBe(13000.0); // half the month
});
