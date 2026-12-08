<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Forms a business designs in the desktop Custom Form Manager (account menu):
        // installment applications, guarantor details, repair job intake and so on.
        // `sections` holds the layout (sections -> fields), cleaned by PosCustomFormService.
        Schema::create('pos_custom_forms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('description', 255)->nullable();
            $table->string('purpose', 20)->default('general');
            $table->string('preset_key', 40)->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->json('settings')->nullable();
            $table->json('sections')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'purpose']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_custom_forms');
    }
};
