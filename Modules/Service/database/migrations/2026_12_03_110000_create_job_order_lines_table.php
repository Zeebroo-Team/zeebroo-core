<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a job is billed for, like invoice lines: the job types done
 * (board repair, OS install), parts taken from stock (a new hard disk) and
 * anything typed by hand (board cleaning). Any line can be given free.
 *
 * A part's stock is taken when the line is saved (it is in the customer's
 * device from then on) and put back when the line is removed; the batches
 * it came from are kept in stock_allocations for that.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('job_order_id')->constrained('job_orders')->cascadeOnDelete();
            // Made by the client, so a save replayed from the offline queue changes nothing twice
            $table->string('uid', 64);
            $table->string('line_type', 20);   // job_type | product | manual
            $table->foreignId('job_template_id')->nullable()->constrained('job_templates')->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('description', 255);
            $table->decimal('quantity', 12, 3)->default(1);
            $table->decimal('unit_price', 14, 2)->default(0);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->boolean('is_free')->default(false);
            $table->decimal('line_total', 14, 2)->default(0);
            $table->decimal('unit_cost', 14, 2)->nullable();
            // "1 year", "6 months", "30 days", "Lifetime" (same text as a product's warranty)
            $table->string('warranty', 120)->nullable();
            // [{product_stock_layer_id, quantity, unit_cost}] taken from stock for a part
            $table->json('stock_allocations')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['job_order_id', 'uid']);
            $table->index(['business_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_order_lines');
    }
};
