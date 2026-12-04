<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Complaints customers send from the public business page (/{slug}) after they
 * sign in. The owner works through them in the desktop Business Profile window:
 * new -> in progress -> resolved (or closed), with a reply the customer sees.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_page_complaints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pos_customer_id')->nullable()->constrained('pos_customers')->nullOnDelete();
            // Snapshot of who sent it, so the complaint still reads well if the customer is deleted
            $table->string('customer_name', 120);
            $table->string('customer_phone', 40)->nullable();
            $table->string('subject', 150);
            $table->text('message');
            $table->string('status', 20)->default('new');
            $table->text('reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'status']);
            $table->index(['pos_customer_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_page_complaints');
    }
};
