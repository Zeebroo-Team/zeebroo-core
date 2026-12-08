<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Pay as Installment" products. Additive only: existing products default to
 * not installment, and the settings JSON stays null until one is set up.
 * Shape of installment_settings: see ProductInstallmentService.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_installment')->default(false)->after('is_changeable_price');
            $table->json('installment_settings')->nullable()->after('is_installment');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['is_installment', 'installment_settings']);
        });
    }
};
