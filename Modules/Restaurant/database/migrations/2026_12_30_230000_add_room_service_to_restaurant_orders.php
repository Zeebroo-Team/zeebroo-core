<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Was a fixed list; "room_service" is new, and the code checks the values.
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->string('order_type', 20)->default('dine_in')->change();
        });
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            // No foreign key: undoing a check-in deletes the stay, and the order stays readable
            $table->unsignedBigInteger('hotel_stay_id')->nullable()->index();
            $table->string('room_name', 100)->nullable();
        });

        // Guests in a room order from what is served at the tables
        $this->changeTypes('restaurant_menus', 'order_types', fn (array $types) => in_array('dine_in', $types, true) ? [...$types, 'room_service'] : $types);
        // A kitchen display that was set up before would hide the new orders
        $this->changeKitchenTypes(fn (array $types) => [...$types, 'room_service']);
    }

    public function down(): void
    {
        $without = fn (array $types) => array_values(array_diff($types, ['room_service'])) ?: ['dine_in'];
        $this->changeTypes('restaurant_menus', 'order_types', $without);
        $this->changeKitchenTypes($without);

        DB::table('restaurant_orders')->where('order_type', 'room_service')->update(['order_type' => 'takeaway']);
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->dropIndex(['hotel_stay_id']);
        });
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->dropColumn(['hotel_stay_id', 'room_name']);
        });
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->enum('order_type', ['dine_in', 'takeaway', 'delivery'])->default('dine_in')->change();
        });
    }

    private function changeTypes(string $table, string $column, \Closure $change): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }
        foreach (DB::table($table)->get(['id', $column]) as $row) {
            $types = json_decode((string) $row->{$column}, true) ?: [];
            DB::table($table)->where('id', $row->id)->update([$column => json_encode(array_values(array_unique($change($types))))]);
        }
    }

    private function changeKitchenTypes(\Closure $change): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }
        foreach (DB::table('settings')->where('key', 'restaurant.kitchen_display')->get(['id', 'value']) as $row) {
            $value = json_decode((string) $row->value, true);
            if (! is_array($value['orders']['types'] ?? null)) {
                continue;
            }
            $value['orders']['types'] = array_values(array_unique($change($value['orders']['types'])));
            DB::table('settings')->where('id', $row->id)->update(['value' => json_encode($value)]);
        }
    }
};
