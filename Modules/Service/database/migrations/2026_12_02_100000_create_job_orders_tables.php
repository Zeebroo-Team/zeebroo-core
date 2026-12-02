<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Repair / job orders (laptop repair, phone repair, …): a device is taken in
 * at the POS with an advance, moves through the business's own statuses, and
 * is handed back through a normal POS sale that uses up the advance.
 *
 * Deliberately not named `jobs` / `job_*` batches: those are Laravel's queue tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The business's own workflow. Names and colours are free; behaviour
        // comes from the flags so renaming a status never breaks anything.
        Schema::create('job_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('color', 20)->default('#64748b');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_initial')->default(false);   // a new job starts here (unless its template says otherwise)
            $table->boolean('can_issue')->default(false);    // the POS may hand the job back in this status
            $table->boolean('is_closed')->default(false);    // finished: hidden from the "open jobs" lists
            $table->boolean('is_cancelled')->default(false); // never charged; its advance can be refunded
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['business_id', 'sort_order']);
        });

        Schema::create('job_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name', 150);
            $table->text('description')->nullable();
            // Same shape as service_items.custom_requirement_fields: [{key,label,type,options[],required}]
            $table->json('fields')->nullable();
            $table->decimal('estimate_min', 14, 2)->nullable();
            $table->decimal('estimate_max', 14, 2)->nullable();
            $table->string('advance_type', 10)->default('none'); // none | fixed | percent (of estimate_max)
            $table->decimal('advance_value', 14, 2)->default(0);
            $table->decimal('default_cost', 14, 2)->nullable();
            $table->decimal('default_price', 14, 2)->nullable();
            $table->foreignId('initial_status_id')->nullable()->constrained('job_statuses')->nullOnDelete();
            $table->foreignId('issue_status_id')->nullable()->constrained('job_statuses')->nullOnDelete();
            $table->unsignedInteger('warranty_days')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['business_id', 'is_active']);
        });

        Schema::create('job_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('job_template_id')->nullable()->constrained('job_templates')->nullOnDelete();
            $table->foreignId('job_status_id')->nullable()->constrained('job_statuses')->nullOnDelete();
            $table->foreignId('pos_customer_id')->nullable()->constrained('pos_customers')->nullOnDelete();
            $table->unsignedInteger('sequence');
            $table->string('job_number', 40);
            // Number printed on the ticket when the job was taken in offline (OFF-JOB-…)
            $table->string('offline_ref', 40)->nullable();
            // Copies kept on the job so search works for walk-in customers too
            $table->string('customer_name', 150)->nullable();
            $table->string('customer_phone', 40)->nullable();
            $table->string('title', 191);
            $table->json('field_values')->nullable();
            $table->text('problem')->nullable();
            $table->text('notes')->nullable();
            $table->decimal('estimate_min', 14, 2)->nullable();
            $table->decimal('estimate_max', 14, 2)->nullable();
            // Advance still held for this job (advances taken - refunds), kept in step with job_order_payments
            $table->decimal('advance_amount', 14, 2)->default(0);
            $table->decimal('cost_amount', 14, 2)->nullable();
            $table->decimal('selling_price', 14, 2)->nullable();
            $table->unsignedInteger('warranty_days')->nullable();
            $table->dateTime('received_at');
            $table->dateTime('promised_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('issued_at')->nullable();
            $table->foreignId('pos_sale_id')->nullable()->constrained('pos_sales')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'sequence']);
            $table->unique(['business_id', 'job_number']);
            $table->index(['business_id', 'job_status_id']);
            $table->index(['business_id', 'customer_phone']);
            $table->index(['business_id', 'received_at']);
            $table->index(['business_id', 'offline_ref']);
        });

        // Money taken or given back for a job before it is handed over.
        Schema::create('job_order_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('job_order_id')->constrained('job_orders')->cascadeOnDelete();
            $table->string('type', 10);                    // advance | refund
            $table->decimal('amount', 14, 2);              // always positive
            $table->string('payment_method', 20)->default('cash'); // cash | card
            $table->foreignId('credit_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->foreignId('pos_sale_id')->nullable()->constrained('pos_sales')->nullOnDelete(); // refund of an over-paid advance at hand-over
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->dateTime('paid_at');
            $table->timestamps();

            $table->index(['business_id', 'paid_at']);
        });

        Schema::create('job_status_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_order_id')->constrained('job_orders')->cascadeOnDelete();
            $table->foreignId('from_status_id')->nullable()->constrained('job_statuses')->nullOnDelete();
            $table->foreignId('to_status_id')->nullable()->constrained('job_statuses')->nullOnDelete();
            // Names kept as they were, so history reads right after a status is renamed or removed
            $table->string('from_name', 60)->nullable();
            $table->string('to_name', 60)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('job_order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_status_logs');
        Schema::dropIfExists('job_order_payments');
        Schema::dropIfExists('job_orders');
        Schema::dropIfExists('job_templates');
        Schema::dropIfExists('job_statuses');
    }
};
