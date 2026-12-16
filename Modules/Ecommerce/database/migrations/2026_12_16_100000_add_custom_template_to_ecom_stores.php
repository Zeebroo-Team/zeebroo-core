<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Custom website template: an HTML/CSS/JS site built by a developer on the public Shop API,
// uploaded as a .zip from Website Design. custom_template holds its details and check report,
// custom_template_active says whether the live website shows it instead of the built-in design.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecom_stores', function (Blueprint $table) {
            if (! Schema::hasColumn('ecom_stores', 'custom_template')) {
                $table->json('custom_template')->nullable()->after('checkout_fields');
            }
            if (! Schema::hasColumn('ecom_stores', 'custom_template_active')) {
                $table->boolean('custom_template_active')->default(false)->after('custom_template');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ecom_stores', function (Blueprint $table) {
            $table->dropColumn(['custom_template', 'custom_template_active']);
        });
    }
};
