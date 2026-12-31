<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The guest page behind the QR code in a room: its address, and the code of the guest who stays there now. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_rooms', function (Blueprint $table): void {
            $table->string('qr_token', 40)->nullable()->unique(); // made when the QR code is first printed
        });
        Schema::table('hotel_stays', function (Blueprint $table): void {
            $table->string('guest_code', 4)->nullable();
        });
        // Guests who are in the hotel already get a code too
        foreach (DB::table('hotel_stays')->whereNull('left_on')->pluck('id') as $id) {
            DB::table('hotel_stays')->where('id', $id)->update(['guest_code' => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT)]);
        }
    }

    public function down(): void
    {
        Schema::table('hotel_stays', fn (Blueprint $table) => $table->dropColumn('guest_code'));
        Schema::table('hotel_rooms', function (Blueprint $table): void {
            $table->dropUnique(['qr_token']);
            $table->dropColumn('qr_token');
        });
    }
};
