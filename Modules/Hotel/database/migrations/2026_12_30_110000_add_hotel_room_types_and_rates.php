<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Room types own the price and guest limit; rooms point to one. The old room
 * status is split into occupied (guest in the room) and condition (housekeeping).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_room_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->unsignedSmallInteger('max_guests')->default(2);
            $table->decimal('price_per_night', 12, 2)->default(0);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'name']);
        });

        Schema::create('hotel_seasons', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->date('start_date'); // first night
            $table->date('end_date');   // last night, included
            $table->timestamps();

            $table->index(['business_id', 'start_date']);
        });

        // A type without a row here keeps its normal price in that season
        Schema::create('hotel_season_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('season_id')->constrained('hotel_seasons')->cascadeOnDelete();
            $table->foreignId('room_type_id')->constrained('hotel_room_types')->cascadeOnDelete();
            $table->decimal('price_per_night', 12, 2);

            $table->unique(['season_id', 'room_type_id']);
        });

        Schema::create('hotel_packages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->decimal('price', 12, 2)->default(0); // added to each night
            $table->string('charge_per', 10)->default('person'); // person | room
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'name']);
        });

        Schema::table('hotel_rooms', function (Blueprint $table): void {
            // Null on delete only so a deleted business can cascade in any order;
            // the API refuses to delete a type that still has rooms.
            $table->foreignId('room_type_id')->nullable()->constrained('hotel_room_types')->nullOnDelete();
            $table->boolean('is_occupied')->default(false);
            $table->string('condition', 20)->default('clean'); // clean | dirty | out_of_order
        });

        $this->moveRooms();

        Schema::table('hotel_rooms', function (Blueprint $table): void {
            $table->dropColumn(['type', 'max_guests', 'price_per_night', 'status']);
        });
    }

    /** Rooms of one old type with a different price or guest limit get their own type ("Double 2"), so no price is lost. */
    private function moveRooms(): void
    {
        $now = now();
        foreach (DB::table('hotel_rooms')->orderBy('id')->get()->groupBy(['business_id', 'type']) as $businessId => $types) {
            foreach ($types as $type => $rooms) {
                $groups = $rooms->groupBy(fn ($r) => $r->max_guests.'|'.$r->price_per_night)->sortByDesc(fn ($g) => $g->count())->values();
                foreach ($groups as $i => $group) {
                    $typeId = DB::table('hotel_room_types')->insertGetId([
                        'business_id'     => $businessId,
                        'name'            => ucfirst($type).($i ? ' '.($i + 1) : ''),
                        'max_guests'      => $group[0]->max_guests,
                        'price_per_night' => $group[0]->price_per_night,
                        'created_at'      => $now,
                        'updated_at'      => $now,
                    ]);
                    DB::table('hotel_rooms')->whereIn('id', $group->pluck('id'))->update(['room_type_id' => $typeId]);
                }
            }
        }

        DB::table('hotel_rooms')->where('status', 'occupied')->update(['is_occupied' => true]);
        DB::table('hotel_rooms')->where('status', 'cleaning')->update(['condition' => 'dirty']);
        DB::table('hotel_rooms')->where('status', 'maintenance')->update(['condition' => 'out_of_order']);
    }

    public function down(): void
    {
        Schema::table('hotel_rooms', function (Blueprint $table): void {
            $table->string('type', 20)->default('double');
            $table->unsignedSmallInteger('max_guests')->default(2);
            $table->decimal('price_per_night', 12, 2)->default(0);
            $table->string('status', 20)->default('available');
        });

        foreach (DB::table('hotel_room_types')->get() as $t) {
            $old = strtolower(explode(' ', $t->name)[0]);
            DB::table('hotel_rooms')->where('room_type_id', $t->id)->update([
                'type'            => in_array($old, ['single', 'double', 'twin', 'family', 'suite'], true) ? $old : 'double',
                'max_guests'      => $t->max_guests,
                'price_per_night' => $t->price_per_night,
            ]);
        }
        DB::table('hotel_rooms')->where('condition', 'dirty')->update(['status' => 'cleaning']);
        DB::table('hotel_rooms')->where('condition', 'out_of_order')->update(['status' => 'maintenance']);
        DB::table('hotel_rooms')->where('is_occupied', true)->update(['status' => 'occupied']);

        Schema::table('hotel_rooms', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('room_type_id');
            $table->dropColumn(['is_occupied', 'condition']);
        });
        Schema::dropIfExists('hotel_packages');
        Schema::dropIfExists('hotel_season_prices');
        Schema::dropIfExists('hotel_seasons');
        Schema::dropIfExists('hotel_room_types');
    }
};
