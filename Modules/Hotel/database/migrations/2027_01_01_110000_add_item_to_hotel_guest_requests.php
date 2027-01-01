<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Which item a guest asked for, so giving it, getting it back or losing it changes the stock. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_guest_requests', function (Blueprint $table): void {
            $table->unsignedBigInteger('item_id')->nullable()->index();
        });

        // Requests that are still open: an iron that is with a guest now must come back into the stock
        DB::table('hotel_guest_requests')->whereIn('status', ['waiting', 'given'])->whereIn('kind', ['paid', 'free', 'lend'])->orderBy('id')
            ->each(function (object $r): void {
                $item = DB::table('hotel_charge_items')->where('business_id', $r->business_id)->where('name', $r->name)->value('id');
                if ($item) {
                    DB::table('hotel_guest_requests')->where('id', $r->id)->update(['item_id' => $item]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('hotel_guest_requests', function (Blueprint $table): void {
            $table->dropIndex(['item_id']);
            $table->dropColumn('item_id');
        });
    }
};
