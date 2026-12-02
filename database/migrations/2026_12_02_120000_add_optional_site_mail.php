<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', fn(Blueprint $table)=>$table->json('site_mail_preferences')->nullable());
        Schema::create('site_mail_deliveries', function(Blueprint $table){
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('edition',80);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_id','edition']);
        });
        Schema::create('moment_replies', function(Blueprint $table){
            $table->id();
            $table->foreignId('moment_id')->constrained('positive_moments')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->string('status',20)->default('pending')->index();
            $table->timestamp('approved_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moment_replies');
        Schema::dropIfExists('site_mail_deliveries');
        Schema::table('users', fn(Blueprint $table)=>$table->dropColumn('site_mail_preferences'));
    }
};
