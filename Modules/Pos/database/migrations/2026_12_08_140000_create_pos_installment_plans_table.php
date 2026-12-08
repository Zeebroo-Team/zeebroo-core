<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A product sold on an installment plan at the POS. The sale itself is a
        // normal pos_sales row (payment_method "installment", total = price +
        // interest); this row keeps the plan, the customer's answers and how much
        // is paid. Money taken later is booked on the same sale.
        Schema::create('pos_installment_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->foreignId('pos_sale_id')->constrained('pos_sales')->cascadeOnDelete();
            $table->unsignedBigInteger('pos_customer_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('plan_number', 30);
            $table->uuid('client_uuid')->nullable();
            $table->string('product_name', 255);
            $table->string('product_sku', 100)->nullable();
            $table->string('frequency', 20)->default('monthly');
            $table->unsignedInteger('installments');
            $table->decimal('price', 14, 2);
            $table->decimal('down_payment', 14, 2)->default(0);
            $table->decimal('financed', 14, 2)->default(0);
            $table->decimal('interest_total', 14, 2)->default(0);
            $table->decimal('total_payable', 14, 2);
            $table->decimal('per_installment', 14, 2);
            $table->decimal('amount_paid', 14, 2)->default(0);
            $table->date('first_due_date');
            $table->string('status', 20)->default('active');
            $table->json('settings')->nullable();
            $table->json('customer_details')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'plan_number']);
            $table->unique(['business_id', 'client_uuid']);
            $table->index(['business_id', 'status']);
            $table->index(['business_id', 'pos_customer_id']);
        });

        // One row per installment: what is due and when, and how much of it is paid.
        Schema::create('pos_installment_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pos_installment_plan_id')->constrained('pos_installment_plans')->cascadeOnDelete();
            $table->unsignedInteger('no');
            $table->date('due_date');
            $table->decimal('principal', 14, 2);
            $table->decimal('interest', 14, 2)->default(0);
            $table->decimal('amount', 14, 2);
            $table->decimal('paid_amount', 14, 2)->default(0);
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['pos_installment_plan_id', 'no']);
            $table->index('due_date');
        });

        // Money taken for a plan: the down payment at the sale, then each payment.
        // `allocations` lists the installments a payment covered, oldest first.
        Schema::create('pos_installment_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('pos_installment_plan_id')->constrained('pos_installment_plans')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('receipt_number', 30);
            $table->uuid('client_uuid')->nullable();
            $table->string('kind', 20)->default('installment');
            $table->decimal('amount', 14, 2);
            $table->string('payment_method', 20)->default('cash');
            $table->decimal('amount_tendered', 14, 2)->nullable();
            $table->decimal('change_amount', 14, 2)->nullable();
            $table->decimal('balance_after', 14, 2)->default(0);
            $table->json('allocations')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamp('paid_at');
            $table->timestamps();

            $table->unique(['business_id', 'receipt_number']);
            $table->unique(['business_id', 'client_uuid']);
            $table->index(['pos_installment_plan_id', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_installment_payments');
        Schema::dropIfExists('pos_installment_schedules');
        Schema::dropIfExists('pos_installment_plans');
    }
};
