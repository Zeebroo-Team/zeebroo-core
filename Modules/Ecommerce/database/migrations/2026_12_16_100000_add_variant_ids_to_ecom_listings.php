<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecom_listings', function (Blueprint $table) {
            // A listing of a main product (has_variants) sells its variants on one product page.
            // null = every active variant, also ones added later; a list = only those variant ids.
            $table->json('variant_ids')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('ecom_listings', function (Blueprint $table) {
            $table->dropColumn('variant_ids');
        });
    }
};
