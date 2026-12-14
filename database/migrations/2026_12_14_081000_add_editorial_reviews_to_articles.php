<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->json('editorial_review')->nullable();
            $table->timestamp('editorial_reviewed_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->dropIndex(['editorial_reviewed_at']);
            $table->dropColumn(['editorial_review', 'editorial_reviewed_at']);
        });
    }
};
