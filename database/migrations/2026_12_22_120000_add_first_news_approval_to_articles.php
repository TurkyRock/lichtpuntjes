<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->timestamp('news_first_approved_at')->nullable()->index();
            $table->string('news_first_approved_category', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->dropIndex(['news_first_approved_at']);
            $table->dropColumn(['news_first_approved_at', 'news_first_approved_category']);
        });
    }
};
