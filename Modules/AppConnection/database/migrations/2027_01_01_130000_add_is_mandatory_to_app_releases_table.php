<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_releases', function (Blueprint $table): void {
            // Installed apps older than this version are stopped until they update
            $table->boolean('is_mandatory')->default(false)->after('is_latest');
        });
    }

    public function down(): void
    {
        Schema::table('app_releases', function (Blueprint $table): void {
            $table->dropColumn('is_mandatory');
        });
    }
};
