<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('articles',fn(Blueprint $t)=>$t->string('news_quality_hash',64)->nullable());
        Schema::create('news_publication_slots',function(Blueprint $t){
            $t->id();$t->date('publication_date');$t->unsignedTinyInteger('publication_hour');
            $t->string('category',20);$t->foreignId('article_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at');
            $t->unique(['publication_date','publication_hour','category'],'news_slot_unique');
            $t->unique('article_id');
        });
    }
    public function down(): void {Schema::dropIfExists('news_publication_slots');Schema::table('articles',fn(Blueprint $t)=>$t->dropColumn('news_quality_hash'));}
};
