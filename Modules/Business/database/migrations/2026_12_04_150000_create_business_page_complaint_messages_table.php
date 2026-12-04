<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Complaints become a conversation: the customer and the business write back and
 * forth (like a chat) instead of one reply. The complaint's own `message` stays the
 * first message; everything after it lives here. Each side's read mark is the id of
 * the last message it has seen (null = the business never opened the complaint), so
 * unread counts are exact even for messages sent in the same second.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_page_complaint_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complaint_id')->constrained('business_page_complaints')->cascadeOnDelete();
            $table->string('sender', 10); // customer | business
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // staff member who wrote it
            $table->text('body');
            $table->timestamps();

            $table->index(['complaint_id', 'id']);
        });

        Schema::table('business_page_complaints', function (Blueprint $table) {
            $table->timestamp('last_message_at')->nullable()->after('resolved_at');
            $table->unsignedBigInteger('business_read_id')->nullable()->after('last_message_at');
            $table->unsignedBigInteger('customer_read_id')->nullable()->after('business_read_id');
        });

        // The single reply each complaint had becomes the first message from the business
        DB::table('business_page_complaints')->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $c) {
                $msgId = null;
                if ($c->reply !== null && $c->reply !== '') {
                    $at    = $c->replied_at ?? $c->updated_at ?? $c->created_at;
                    $msgId = DB::table('business_page_complaint_messages')->insertGetId([
                        'complaint_id' => $c->id, 'sender' => 'business', 'body' => $c->reply,
                        'created_at' => $at, 'updated_at' => $at,
                    ]);
                }
                DB::table('business_page_complaints')->where('id', $c->id)->update([
                    'last_message_at'  => $c->replied_at ?? $c->created_at,
                    // A business that already replied has read the complaint
                    'business_read_id' => $msgId,
                    'customer_read_id' => 0,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('business_page_complaints', function (Blueprint $table) {
            $table->dropColumn(['last_message_at', 'business_read_id', 'customer_read_id']);
        });
        Schema::dropIfExists('business_page_complaint_messages');
    }
};
