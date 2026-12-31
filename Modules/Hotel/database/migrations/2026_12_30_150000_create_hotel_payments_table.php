<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Real payments for a hotel bill, as many as needed, and the sale that check-out
 * makes. The advance and check-out amounts noted on bookings until now move here
 * as old payments: they count on the bill, but not in the cash drawer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained('hotel_bookings')->cascadeOnDelete();
            $table->decimal('amount', 14, 2); // below zero: given back to the guest
            $table->string('method', 20); // cash | card | bank | other
            $table->string('note', 200)->nullable();
            $table->string('user_name', 120)->nullable();
            $table->boolean('is_old')->default(false);
            $table->timestamp('paid_at')->nullable()->index();
        });

        Schema::table('hotel_bookings', function (Blueprint $table): void {
            // The sale made at check-out, or for an advance that was kept
            $table->foreignId('pos_sale_id')->nullable()->constrained('pos_sales')->nullOnDelete();
            $table->boolean('bill_reopened')->default(false);
        });

        DB::table('hotel_bookings')->where('advance_amount', '>', 0)->orWhere('paid_amount', '>', 0)->orderBy('id')
            ->each(function (object $b): void {
                foreach ([['advance', $b->created_at, 'Advance'], ['paid', $b->updated_at, 'Paid at check-out']] as [$what, $at, $note]) {
                    if ($b->{$what.'_amount'} > 0) {
                        DB::table('hotel_payments')->insert(['booking_id' => $b->id, 'amount' => $b->{$what.'_amount'},
                            'method' => $b->{$what.'_method'} ?: 'other', 'note' => $note, 'is_old' => true, 'paid_at' => $at]);
                    }
                }
            });

        Schema::table('hotel_bookings', function (Blueprint $table): void {
            $table->dropColumn(['advance_amount', 'advance_method', 'paid_amount', 'paid_method']);
        });
    }

    /** All that was paid for a booking goes back as its advance. */
    public function down(): void
    {
        Schema::table('hotel_bookings', function (Blueprint $table): void {
            $table->decimal('advance_amount', 14, 2)->default(0);
            $table->string('advance_method', 20)->nullable();
            $table->decimal('paid_amount', 14, 2)->default(0);
            $table->string('paid_method', 20)->nullable();
        });
        foreach (DB::table('hotel_payments')->groupBy('booking_id')->selectRaw('booking_id, SUM(amount) as total, MAX(method) as method')->get() as $p) {
            DB::table('hotel_bookings')->where('id', $p->booking_id)->update(['advance_amount' => max(0, $p->total), 'advance_method' => $p->method]);
        }
        Schema::table('hotel_bookings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('pos_sale_id');
            $table->dropColumn('bill_reopened');
        });
        Schema::dropIfExists('hotel_payments');
    }
};
