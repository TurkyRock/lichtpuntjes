<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('news_publication_slots', function (Blueprint $table) {
            // Older publication records can share an hour and retain a null marker.
            $table->boolean('scheduled_hour')->nullable();
            $table->unique(['publication_date', 'publication_hour', 'category', 'scheduled_hour'], 'news_scheduled_hour_unique');
        });
    }

    public function down(): void
    {
        Schema::table('news_publication_slots', function (Blueprint $table) {
            $table->dropUnique('news_scheduled_hour_unique');
            $table->dropColumn('scheduled_hour');
        });
    }
};
