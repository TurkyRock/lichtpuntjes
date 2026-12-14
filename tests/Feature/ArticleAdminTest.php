<?php
namespace Tests\Feature;
use Tests\TestCase;
use App\Models\{Article,User};
use App\Support\StorySeo;
use Illuminate\Foundation\Testing\RefreshDatabase;
class ArticleAdminTest extends TestCase {
 use RefreshDatabase;
 private function user(bool $admin=true):User{return User::forceCreate(['name'=>'Owner','email'=>bin2hex(random_bytes(6)).'@example.com','password'=>'TestPassword123','email_verified_at'=>now(),'community_accepted_at'=>now(),'is_admin'=>$admin]);}
 private function article(array $data=[]):Article{return Article::create(array_merge(['fingerprint'=>bin2hex(random_bytes(16)),'origin'=>'news','status'=>'published','category'=>'nature','source_title'=>'News story','source_name'=>'Source','source_url'=>'https://example.com/story','published_at'=>now(),'nl'=>['title'=>'Een zonnig verhaal','teaser'=>'Intro','body'=>['Een positief bericht']],'en'=>['title'=>'A sunny story','teaser'=>'Intro','body'=>['An uplifting story']]],$data));}
 public function test_editorial_review_requeues_only_for_admin_and_preserves_original_reason():void {
  $article=$this->article(['status'=>'rejected','reason'=>'Voorstel nog niet uitgevoerd','attempts'=>3]);
  $path='/beheer/nieuwsbeoordeling';
  $feedback=['decision'=>'suitable','note'=>'Een concreet plan voor een buurtmoestuin past bij Lichtpuntjes.'];
  $this->actingAs($this->user(false))->get($path)->assertForbidden();
  $this->post($path.'/'.$article->id,$feedback)->assertForbidden();
  $this->actingAs($this->user())->get($path)->assertOk();
  $this->post($path.'/'.$article->id,$feedback)->assertRedirect();
  $article->refresh();
  $this->assertSame('pending',$article->status);
  $this->assertSame(0,$article->attempts);
  $this->assertSame('Voorstel nog niet uitgevoerd',$article->editorial_review['reason']);
  $this->assertSame($feedback['note'],$article->editorial_review['note']);
  $this->get($path)->assertOk()->assertDontSee('#'.$article->id.' ');
 }
 public function test_guest_member_and_unverified_admin_cannot_manage_articles():void {
  $a=$this->article();$this->get('/beheer/artikelen')->assertRedirect('/inloggen');$this->actingAs($this->user(false))->get('/beheer/artikelen')->assertForbidden();$this->post('/beheer/artikelen/'.$a->id.'/zichtbaarheid',['hidden'=>true])->assertForbidden();
  $u=$this->user();$u->forceFill(['email_verified_at'=>null])->save();$this->actingAs($u)->get('/beheer/artikelen')->assertRedirect('/email/verify');
 }
 public function test_editorial_agreement_only_requeues_when_the_reviewer_disagrees():void {
  $path='/beheer/nieuwsbeoordeling';
  $agree=$this->article(['status'=>'rejected','reason'=>'Reden van AI']);
  $disagree=$this->article(['status'=>'insufficient','reason'=>'Te weinig informatie']);
  $this->actingAs($this->user())->post($path.'/'.$agree->id,['decision'=>'agree'])->assertRedirect();
  $this->post($path.'/'.$disagree->id,['decision'=>'disagree'])->assertRedirect();
  $this->assertSame('rejected',$agree->fresh()->status);
  $this->assertSame('',$agree->fresh()->editorial_review['note']);
  $this->assertSame('pending',$disagree->fresh()->status);
 }
 public function test_editorial_review_shows_a_dutch_preview_for_a_foreign_source():void {
  $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-14 08:00:00','Europe/Amsterdam'));
  $yesterday=$this->article(['status'=>'rejected','source_title'=>'Yesterday']);
  $yesterday->forceFill(['updated_at'=>now()->subHours(9)])->saveQuietly();
  $this->article(['status'=>'rejected','source_language'=>'es','source_title'=>'Título original','source_description'=>'Texto original','reason'=>'Reason in English']);
  $path='/beheer/nieuwsbeoordeling';
  $this->mock(\App\Services\LocalAi::class)->shouldReceive('askOnLaptop')->once()
   ->andReturn(['title'=>'Nederlandse titel','description'=>'Nederlandse bronbeschrijving','reason'=>'Nederlandse afkeurreden']);
  $this->actingAs($this->user())->get($path.'?period=all')->assertOk()
   ->assertSee('Nederlandse titel')->assertSee('Nederlandse bronbeschrijving')->assertSee('Nederlandse afkeurreden')
   ->assertDontSee('Título original')->assertDontSee('Reason in English')->assertDontSee('#'.$yesterday->id.' ');
 }
 public function test_all_articles_list_has_exactly_30_rows_per_page_and_filters():void {
  $admin=$this->user();for($i=0;$i<31;$i++)$this->article();$this->article(['status'=>'rejected','source_title'=>'Unique candidate','nl'=>['title'=>'Unieke kandidaat']]);
  $r=$this->actingAs($admin)->get('/beheer/artikelen')->assertOk()->assertDontSee('Unieke kandidaat');$this->assertSame(30,substr_count($r->getContent(),'data-article-id='));
  $r=$this->get('/beheer/artikelen?page=2')->assertOk();$this->assertSame(1,substr_count($r->getContent(),'data-article-id='));
  $this->get('/beheer/artikelen?q=Unieke')->assertOk()->assertDontSee('Unieke kandidaat');
 }
 public function test_hiding_removes_story_from_feed_page_and_sitemap_and_restore_is_safe():void {
  $a=$this->article();$this->actingAs($this->user())->post('/beheer/artikelen/'.$a->id.'/zichtbaarheid',['hidden'=>true])->assertRedirect();$this->assertNotNull($a->fresh()->hidden_at);
  $this->getJson('/news/feed')->assertJsonCount(0,'articles');$this->get(StorySeo::path($a))->assertNotFound();$xml=$this->get('/sitemap.xml')->streamedContent();$this->assertStringNotContainsString(StorySeo::path($a),$xml);
  $this->get('/beheer/artikelen?status=hidden')->assertSee('Een zonnig verhaal');$this->post('/beheer/artikelen/'.$a->id.'/zichtbaarheid',['hidden'=>false])->assertRedirect();$this->assertNull($a->fresh()->hidden_at);$this->getJson('/news/feed')->assertJsonCount(1,'articles');
 }
 public function test_controls_do_not_publish_rejected_news_or_restore_suspended_author():void {
  $a=$this->article(['status'=>'rejected']);$this->actingAs($this->user())->post('/beheer/artikelen/'.$a->id.'/zichtbaarheid',['hidden'=>false])->assertUnprocessable();$this->assertSame('rejected',$a->fresh()->status);
  $u=$this->user(false);$u->forceFill(['is_suspended'=>true])->save();$a=$this->article(['origin'=>'community','author_id'=>$u->id,'hidden_at'=>now()]);$this->post('/beheer/artikelen/'.$a->id.'/zichtbaarheid',['hidden'=>false])->assertUnprocessable();$this->assertNotNull($a->fresh()->hidden_at);
 }
 public function test_admin_entry_is_hidden_from_all_account_menus_and_titles_are_escaped():void {
  $this->actingAs($this->user());$r=$this->get('/')->assertOk();$header=explode('</header>',$r->getContent())[0];$this->assertStringNotContainsString('href="/beheer?',$header);$this->get('/profiel')->assertDontSee('href="/beheer',false);
  $this->article(['nl'=>['title'=>'<script>alert(1)</script>']]);$r=$this->get('/beheer/artikelen')->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;',false);$this->assertStringNotContainsString('<script>alert(1)</script>',$r->getContent());
 }
}
