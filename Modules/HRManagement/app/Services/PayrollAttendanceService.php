<?php

declare(strict_types=1);

namespace Modules\HRManagement\Services;

use Carbon\CarbonImmutable;
use Modules\HRManagement\Models\AttendanceRecord;
use Modules\HRManagement\Models\Employee;
use Modules\HRManagement\Models\LeaveRequest;
use Modules\HRManagement\Models\PayrollCycle;
use Modules\HRManagement\Models\PayrollItem;

/**
 * What the Attendance tab says about one payroll period: days without pay and overtime hours.
 * Only recorded days count (absent, unpaid leave). A work day with no record at all is never taken off the
 * salary: HR decides about those in Attendance > Check missing.
 */
final class PayrollAttendanceService
{
    public function __construct(
        private readonly AttendanceReportService $reports,
        private readonly LeaveRequestService $leaveRequests,
    ) {}

    /**
     * @param  array{days?: bool, overtime?: bool}  $options  what to use from attendance
     * @return array<int, array<string, mixed>> by employee id: options, no_pay_days, all_days_missed, overtime_hours. Empty when nothing is used
     */
    public function forCycle(PayrollCycle $cycle, array $options, ?int $employeeId = null): array
    {
        $options = ['days' => ! empty($options['days']), 'overtime' => ! empty($options['overtime'])];
        if (! $options['days'] && ! $options['overtime']) {
            return [];
        }

        $from = CarbonImmutable::parse($cycle->period_start)->startOfDay();
        $to = CarbonImmutable::parse($cycle->period_end)->startOfDay();

        $noPay = $options['days'] ? $this->noPayByDate($cycle, $from, $to, $employeeId) : [];
        $overtime = $options['overtime'] ? $this->overtimeMinutes($cycle, $from, $to, $employeeId) : [];
        $workDays = $options['days'] ? $this->leaveRequests->workingDates($cycle->business, $from, $to) : [];

        $employees = Employee::query()
            ->where('business_id', $cycle->business_id)
            ->when($employeeId, fn ($q) => $q->whereKey($employeeId))
            ->get(['id', 'date_of_joining']);

        $out = [];
        foreach ($employees as $employee) {
            $joined = $employee->date_of_joining?->toDateString();
            $onStaff = static fn (string $date): bool => $joined === null || $date >= $joined;

            $days = array_filter($noPay[$employee->id] ?? [], $onStaff, ARRAY_FILTER_USE_KEY);
            $total = round((float) array_sum($days), 2);
            $expected = count(array_filter($workDays, $onStaff));

            $out[$employee->id] = [
                'options' => $options,
                'no_pay_days' => $total,
                // A 5-day week has about 22 work days, but the salary is divided by 26: whoever missed them all gets nothing
                'all_days_missed' => $expected > 0 && $total >= $expected,
                'overtime_hours' => round(($overtime[$employee->id] ?? 0) / 60, 2),
            ];
        }

        return $out;
    }

    /**
     * The same choice as the last Compute All, for one person who is adjusted.
     *
     * @return array<string, mixed>
     */
    public function forItem(PayrollCycle $cycle, PayrollItem $item): array
    {
        $options = $item->snapshot_json['attendance']['options'] ?? null;

        return is_array($options)
            ? ($this->forCycle($cycle, $options, (int) $item->employee_id)[(int) $item->employee_id] ?? [])
            : [];
    }

    /** @return array<int, array<string, float>> employee id => date => 1 or 0.5 */
    private function noPayByDate(PayrollCycle $cycle, CarbonImmutable $from, CarbonImmutable $to, ?int $employeeId): array
    {
        // Half-day leave never writes an attendance record, so it is read from the leave itself
        $halfLeaves = LeaveRequest::query()
            ->where('business_id', $cycle->business_id)
            ->where('status', LeaveRequest::STATUS_APPROVED)
            ->where('is_half_day', true)
            ->whereDate('starts_on', '>=', $from->toDateString())
            ->whereDate('starts_on', '<=', $to->toDateString())
            ->when($employeeId, fn ($q) => $q->where('employee_id', $employeeId))
            ->get(['employee_id', 'starts_on', 'leave_type']);

        $days = [];
        $hasHalfLeave = [];
        foreach ($halfLeaves as $leave) {
            $date = $leave->starts_on->toDateString();
            $hasHalfLeave[$leave->employee_id][$date] = true;
            if ($leave->leave_type === 'unpaid') {
                $days[$leave->employee_id][$date] = ($days[$leave->employee_id][$date] ?? 0.0) + 0.5;
            }
        }

        $records = AttendanceRecord::query()
            ->where('business_id', $cycle->business_id)
            ->whereIn('status', [AttendanceRecord::STATUS_ABSENT, AttendanceRecord::STATUS_UNPAID_LEAVE, AttendanceRecord::STATUS_HALF_DAY])
            ->whereDate('work_date', '>=', $from->toDateString())
            ->whereDate('work_date', '<=', $to->toDateString())
            ->when($employeeId, fn ($q) => $q->where('employee_id', $employeeId))
            ->get(['employee_id', 'work_date', 'status']);

        foreach ($records as $record) {
            $date = $record->work_date->toDateString();
            if ($record->status !== AttendanceRecord::STATUS_HALF_DAY) {
                $days[$record->employee_id][$date] = 1.0;
            } elseif (! isset($hasHalfLeave[$record->employee_id][$date])) {
                $days[$record->employee_id][$date] = 0.5;
            }
        }

        return $days;
    }

    /** @return array<int, int> employee id => minutes, the same numbers as the Attendance tab */
    private function overtimeMinutes(PayrollCycle $cycle, CarbonImmutable $from, CarbonImmutable $to, ?int $employeeId): array
    {
        $report = $this->reports->report($cycle->business, ['from' => $from, 'to' => $to, 'employee' => $employeeId]);

        return array_column($report['employees'], 'overtime_minutes', 'employee_key');
    }
}
