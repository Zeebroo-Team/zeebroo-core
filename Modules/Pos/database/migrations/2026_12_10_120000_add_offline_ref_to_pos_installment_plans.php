<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Desktop offline mode: a plan sold while the till was offline keeps the
        // number printed on its agreement (OFF-INS-…), so scanning that barcode
        // still finds the plan once it has its real INS- number.
        Schema::table('pos_installment_plans', function (Blueprint $table): void {
            $table->string('offline_ref', 40)->nullable()->after('client_uuid');
            $table->index(['business_id', 'offline_ref']);
        });
    }

    public function down(): void
    {
        Schema::table('pos_installment_plans', function (Blueprint $table): void {
            $table->dropIndex(['business_id', 'offline_ref']);
            $table->dropColumn('offline_ref');
        });
    }
};
