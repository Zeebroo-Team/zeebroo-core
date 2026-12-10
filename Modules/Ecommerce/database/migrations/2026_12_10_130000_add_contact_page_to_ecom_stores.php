<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Contact page builder (Website Design → Contact page): texts, map, branches and the
        // contact form fields. Cleaned by Store::normalizeContactPage.
        Schema::table('ecom_stores', function (Blueprint $table) {
            $table->json('contact_page')->nullable()->after('chatbot');
        });

        // Messages customers send from the website's contact form.
        Schema::create('ecom_contact_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('name', 150)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('subject', 200)->nullable();
            $table->text('message')->nullable();
            $table->json('fields')->nullable();       // every answer: [{key, label, value}]
            $table->string('branch', 120)->nullable(); // branch picked on the form, if any
            $table->timestamp('read_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();

            $table->index(['business_id', 'read_at']);
            $table->index(['business_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ecom_contact_messages');
        Schema::table('ecom_stores', function (Blueprint $table) {
            $table->dropColumn('contact_page');
        });
    }
};
