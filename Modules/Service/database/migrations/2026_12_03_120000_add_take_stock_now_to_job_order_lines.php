<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When a part on a job's bill leaves stock: straight away when the line is
 * saved (take_stock_now, the default - the part is in the customer's device),
 * or only when the job is sold at the POS (a part quoted but not fitted yet).
 * A part's stock is held while stock_allocations is set.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_order_lines', function (Blueprint $table) {
            $table->boolean('take_stock_now')->default(true)->after('warranty');
        });
    }

    public function down(): void
    {
        Schema::table('job_order_lines', function (Blueprint $table) {
            $table->dropColumn('take_stock_now');
        });
    }
};
