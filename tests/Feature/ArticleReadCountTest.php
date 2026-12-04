<?php
namespace Tests\Feature;
use App\Models\Article;
use App\Support\CookieChoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;
class ArticleReadCountTest extends TestCase {
 use RefreshDatabase;
 private function article(): Article {
  config(['news-feeds.strict_publisher_rights'=>false]);
  return Article::withoutEvents(fn()=>Article::create(['origin'=>'news','status'=>'published','category'=>'games','fingerprint'=>hash('sha256','read-test'),'source_title'=>'Game club','source_name'=>'Test','source_url'=>'https://example.test/games','published_at'=>now(),'nl'=>['title'=>'Spelclub','body'=>['Samen spelen.']],'en'=>['title'=>'Game club','body'=>['Play together.']]]));
 }
 public function test_reading_counts_once_per_browser_per_day_after_current_consent(): void {
  $a=$this->article();$this->withCredentials()->withCookie('lichtpunt_consent',CookieChoice::VERSION.'|yes|'.now()->timestamp)->withCookie('lichtpunt_visitor',(string)Str::uuid());
  $this->postJson('/news/'.$a->id.'/read')->assertOk()->assertJsonPath('views_count',1)->assertJsonPath('reason','counted');
  $this->postJson('/news/'.$a->id.'/read')->assertOk()->assertJsonPath('views_count',1)->assertJsonPath('reason','already_counted_today');
  $this->assertSame(1,$a->fresh()->views_count);
 }
 public function test_refused_or_missing_consent_explains_why_read_does_not_count(): void {
  $a=$this->article();
  $this->postJson('/news/'.$a->id.'/read')->assertOk()->assertJsonPath('views_count',0)->assertJsonPath('reason','statistics_consent_required');
  $this->withCredentials()->withCookie('lichtpunt_consent',CookieChoice::VERSION.'|no|'.now()->timestamp)
   ->postJson('/news/'.$a->id.'/read')->assertOk()->assertJsonPath('counted',false);
  $this->assertDatabaseCount('article_reads',0);
 }
}
