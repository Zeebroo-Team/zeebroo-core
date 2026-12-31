<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Something is broken in a room. Open while fixed_at is empty. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_room_problems', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('hotel_rooms')->nullOnDelete();
            $table->string('room_name', 60);
            $table->string('note', 500);
            $table->string('reported_by', 120)->nullable();
            $table->timestamp('fixed_at')->nullable();
            $table->string('fixed_by', 120)->nullable();
            $table->string('fix_note', 500)->nullable(); // what was done
            $table->timestamps();
            $table->index(['business_id', 'fixed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_room_problems');
    }
};
