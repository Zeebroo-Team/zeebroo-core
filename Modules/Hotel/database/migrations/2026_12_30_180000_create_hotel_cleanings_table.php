<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Housekeeping: who cleans a room, and when it was done. A room has one open line at most; finished lines are the history. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_cleanings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('hotel_rooms')->nullOnDelete();
            $table->string('room_name', 60);
            $table->string('kind', 10); // dirty | daily (the guest stays another night)
            $table->date('day'); // the hotel's own date: the day it was given out, then the day it was done
            $table->string('staff_name', 120)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->string('done_by', 120)->nullable(); // who clicked Clean
            $table->timestamps();
            $table->index(['business_id', 'done_at', 'day']);
            $table->index(['room_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_cleanings');
    }
};
