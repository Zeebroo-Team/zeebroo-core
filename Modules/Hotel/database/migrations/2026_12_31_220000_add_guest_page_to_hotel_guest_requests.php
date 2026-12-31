<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Requests and problems that a guest sends from the page behind the QR code. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_guest_requests', function (Blueprint $table): void {
            $table->boolean('from_guest')->default(false);
            $table->timestamp('accepted_at')->nullable(); // only for requests from the guest page
            $table->string('accepted_by', 120)->nullable();
        });
        Schema::table('hotel_room_problems', function (Blueprint $table): void {
            $table->foreignId('stay_id')->nullable()->constrained('hotel_stays')->nullOnDelete(); // the guest who reported it
        });
    }

    public function down(): void
    {
        Schema::table('hotel_room_problems', fn (Blueprint $table) => $table->dropConstrainedForeignId('stay_id'));
        Schema::table('hotel_guest_requests', fn (Blueprint $table) => $table->dropColumn(['from_guest', 'accepted_at', 'accepted_by']));
    }
};
