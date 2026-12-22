<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The name as it was then: staff can leave or be renamed.
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->string('waiter_name', 100)->nullable();
        });

        // Was a fixed list; "no_show" is new, and the code checks the values.
        Schema::table('restaurant_reservations', function (Blueprint $table): void {
            $table->string('status', 20)->default('pending')->change();
        });
    }

    public function down(): void
    {
        DB::table('restaurant_reservations')->where('status', 'no_show')->update(['status' => 'cancelled']);

        Schema::table('restaurant_reservations', function (Blueprint $table): void {
            $table->enum('status', ['pending', 'confirmed', 'seated', 'completed', 'cancelled'])->default('pending')->change();
        });
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->dropColumn('waiter_name');
        });
    }
};
