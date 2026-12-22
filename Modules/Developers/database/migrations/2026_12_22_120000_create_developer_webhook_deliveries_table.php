<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('developer_webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('webhook_id');
            $table->unsignedBigInteger('business_id');
            $table->uuid('delivery_uuid');                 // envelope id, sent as X-Zeebroo-Delivery
            $table->string('event', 80);
            $table->string('status', 12)->default('pending'); // pending | success | failed
            $table->boolean('is_test')->default(false);
            $table->unsignedBigInteger('redelivery_of')->nullable(); // delivery this one re-sends
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedInteger('duration_ms')->nullable();
            $table->json('payload');                        // the JSON body that was sent
            $table->json('request_headers')->nullable();    // headers of the last attempt
            $table->text('response_body')->nullable();      // first 2 KB of the reply
            $table->string('error', 500)->nullable();
            $table->timestamp('delivered_at')->nullable();  // last attempt
            $table->timestamps();

            $table->index(['webhook_id', 'created_at']);
            $table->index(['webhook_id', 'status']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('developer_webhook_deliveries');
    }
};
