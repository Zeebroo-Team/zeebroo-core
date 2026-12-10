<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Order history: placed, every order status / payment status / tracking change,
        // with who made it (staff name, or null for the customer / an online payment).
        Schema::create('ecom_order_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->index();
            $table->string('type', 20);              // placed | status | payment | tracking
            $table->string('from_value', 120)->nullable();
            $table->string('to_value', 120)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('by_name', 150)->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ecom_order_events');
    }
};
