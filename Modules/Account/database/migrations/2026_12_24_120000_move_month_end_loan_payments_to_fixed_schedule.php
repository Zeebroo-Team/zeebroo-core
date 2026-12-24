<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Account\Services\LoanMonthEndScheduleRepair;

/**
 * Loans first due on the 29th-31st now fall due on the month's last day instead of
 * skipping a month (31 Jan, 28 Feb, 31 Mar rather than 31 Jan, 3 Mar, 3 Apr). Move their
 * saved payments and "already paid" marks to the new date of the same instalment.
 */
return new class extends Migration
{
    public function up(): void
    {
        $result = DB::transaction(fn () => app(LoanMonthEndScheduleRepair::class)->run());
        Log::info('Month-end loan schedule repair', $result);
    }

    public function down(): void
    {
        DB::transaction(fn () => app(LoanMonthEndScheduleRepair::class)->reverse());
    }
};
