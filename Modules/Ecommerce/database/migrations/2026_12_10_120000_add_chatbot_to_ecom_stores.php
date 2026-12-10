<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecom_stores', function (Blueprint $table) {
            // Floating chat box settings (bot name, greeting, suggested questions...). The chat box
            // design itself is layout.chat (Website Design → Chat box); null = defaults.
            $table->json('chatbot')->nullable()->after('pages');
        });
    }

    public function down(): void
    {
        Schema::table('ecom_stores', function (Blueprint $table) {
            $table->dropColumn('chatbot');
        });
    }
};
