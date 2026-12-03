<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One public single-page profile per business (/{slug}), managed from the
        // desktop app's account menu → Business Profile.
        Schema::create('business_public_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->unique()->constrained('businesses')->cascadeOnDelete();
            $table->string('slug', 80)->unique();
            $table->string('title', 150);
            $table->string('tagline', 200)->nullable();
            $table->text('about')->nullable();
            $table->string('logo_url', 500)->nullable();
            $table->string('background_url', 500)->nullable();
            $table->string('template', 30)->default('modern');
            $table->string('primary_color', 20)->default('#2563eb');
            $table->string('accent_color', 20)->default('#f59e0b');
            // Ordered [{key, visible}] - which blocks show on the page and in what order.
            $table->json('sections')->nullable();
            // Ordered product ids shown in "Our products".
            $table->json('product_ids')->nullable();
            // null = every active discount / campaign; array = only these ids.
            $table->json('discount_ids')->nullable();
            $table->json('campaign_ids')->nullable();
            // Promotional banners (season sales etc.), stored inline - at most 10.
            $table->json('banners')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('whatsapp', 40)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('website', 300)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('opening_hours', 1000)->nullable();
            $table->string('map_url', 1000)->nullable();
            $table->json('social_links')->nullable();
            $table->string('seo_title', 160)->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->unsignedBigInteger('view_count')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_public_pages');
    }
};
