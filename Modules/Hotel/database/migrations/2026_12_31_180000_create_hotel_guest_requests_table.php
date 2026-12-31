<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What a guest in a room asked for. One row per item, so each item has its own status. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_guest_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->constrained('hotel_bookings')->cascadeOnDelete();
            $table->foreignId('stay_id')->nullable()->constrained('hotel_stays')->nullOnDelete(); // follows a guest who changes room
            $table->string('room_name', 60);
            // Copied from the price list, so a later change there never touches a request
            $table->string('name', 80);
            $table->string('kind', 10); // paid | free | lend
            $table->decimal('price', 12, 2)->default(0);
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->string('note', 300)->nullable();
            $table->string('status', 10)->default('waiting'); // waiting | given (lend only) | done | cancelled
            $table->decimal('charged', 14, 2)->nullable(); // what went on the bill
            $table->string('asked_by', 120)->nullable(); // the staff member who took the request
            $table->timestamp('given_at')->nullable();
            $table->string('given_by', 120)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('closed_by', 120)->nullable();
            $table->timestamps();
            $table->index(['business_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_guest_requests');
    }
};
