<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('news_publication_slots', function (Blueprint $table) {
            $table->index(['publication_date', 'category'], 'news_publication_day_category');
            $table->dropUnique('news_slot_unique');
        });
    }

    public function down(): void
    {
        Schema::table('news_publication_slots', function (Blueprint $table) {
            $table->unique(['publication_date', 'publication_hour', 'category'], 'news_slot_unique');
            $table->dropIndex('news_publication_day_category');
        });
    }
};
