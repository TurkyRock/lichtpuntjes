<?php
namespace Tests\Feature;
use Tests\TestCase;
use App\Models\{Article,User};
use App\Services\{DailySpotlight,ArticlePhotoFinder,DailyStoryScore,GeminiJson,NewsImporter};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Sleep;
class DailySpotlightTest extends TestCase {
 use RefreshDatabase;
 protected function setUp():void {parent::setUp();config(['news-feeds.sources.fixture'=>['hosts'=>['example.com','example.test'],'paths'=>['/'],'automatic'=>true,'commercial_reuse'=>true,'adaptations'=>true,'license'=>'CC BY','policy'=>'https://example.test/policy','reviewed'=>'2026-10-01']]);config(['cache.default'=>'array']);$this->travelTo(\Carbon\Carbon::parse('2026-10-14 10:00:00','Europe/Amsterdam'));$this->mock(ArticlePhotoFinder::class,fn($m)=>$m->shouldReceive('available')->andReturn(true));Http::preventStrayRequests();Sleep::fake();}
 protected function tearDown():void {$this->travelBack();parent::tearDown();}
 private function user(bool $admin=true):User{return User::forceCreate(['name'=>'Sunny','email'=>bin2hex(random_bytes(6)).'@example.com','password'=>'TestPassword123','email_verified_at'=>now(),'community_accepted_at'=>now(),'is_admin'=>$admin]);}
 private function story(array $extra=[]):Article {$suffix=" ".bin2hex(random_bytes(5));return Article::create($extra+['fingerprint'=>bin2hex(random_bytes(16)),'origin'=>'news','status'=>'published','source_title'=>'Happy news'.$suffix,'source_name'=>'Source','source_attribution'=>['source_key'=>'fixture','verified_item'=>true,'author'=>'Test','text_hash'=>hash('sha256',$extra['source_description']??''),'original_url'=>'https://example.com/news'],'source_url'=>'https://example.com/news','category'=>'nature','published_at'=>now()->subHours(2),'daily_score'=>85,'daily_reason'=>['nl'=>'Breed en hoopvol','en'=>'Broad and hopeful'],'daily_scored_at'=>now(),'photo'=>['url'=>'/news-images/'.str_repeat('a',64).'.png','generated'=>true],'nl'=>['title'=>'Een zonnig verhaal'.$suffix,'teaser'=>'Een mooie ontwikkeling','body'=>['Een betrouwbaar positief verhaal.']],'en'=>['title'=>'A sunny story'.$suffix,'teaser'=>'A lovely development','body'=>['A reliable uplifting story.']]]);}
 private function edition(Article $a,string $day='2026-10-13'):void {DB::table('daily_spotlights')->insert(['edition_date'=>$day,'article_id'=>$a->id,'category'=>$a->origin==='community'?'community':$a->category,'is_daily'=>true,'manual'=>false,'created_at'=>now(),'updated_at'=>now()]);}
 public function test_choice_is_stable_and_prefers_recent_broad_quality_without_ai_calls():void {
  $fresh=$this->story(['daily_score'=>85]);$old=$this->story(['daily_score'=>99,'published_at'=>now()->subDays(3)]);$this->story(['daily_score'=>100,'status'=>'pending']);
  $service=app(DailySpotlight::class);$this->assertSame($fresh->id,$service->choose()->article_id);
  $this->story(['daily_score'=>100]);$this->assertSame($fresh->id,$service->choose()->article_id);$this->assertSame(1,DB::table('daily_spotlights')->count());Http::assertNothingSent();
 }
 public function test_funny_story_wins_among_recent_eligible_features_without_overriding_manual_choice():void {
  $study=$this->story(['daily_score'=>98,'source_title'=>'Systematic review of friendship']);
  $this->story(['daily_score'=>74,'source_title'=>'An unlikely friendship']);
  $this->story(['daily_score'=>99,'source_title'=>'An unlikely friendship','hidden_at'=>now()]);
  $light=$this->story(['daily_score'=>83,'source_title'=>'Een geit krijgt de hele straat aan het lachen',
   'nl'=>['title'=>'Een geit op visite','teaser'=>'Ze kwam onverwacht op bezoek.','body'=>['Een geit liep de winkel binnen.']],
   'en'=>['title'=>'A visiting goat','teaser'=>'An unexpected guest.','body'=>['A goat walked into the shop.']]]);
  $service=app(DailySpotlight::class);
  $this->assertSame($light->id,$service->choose()->article_id);
  $this->assertSame($study->id,$service->choose(true,$study)->article_id);
  $this->assertSame($study->id,$service->choose()->article_id);
  Http::assertNothingSent();
 }
 public function test_rotation_excludes_recent_repeats_and_yesterdays_category():void {
  $yesterday=$this->story(['daily_score'=>100]);$this->edition($yesterday);$this->story(['daily_score'=>99,'category'=>'nature']);$other=$this->story(['daily_score'=>80,'category'=>'people']);
  $this->assertSame($other->id,app(DailySpotlight::class)->choose()->article_id);
 }
 public function test_fallback_is_labelled_featured_and_hidden_or_incomplete_stories_never_qualify():void {
  $old=$this->story(['published_at'=>now()->subDays(10)]);$this->edition($old);
  $this->story(['daily_score'=>100,'category'=>'people','hidden_at'=>now()]);$this->story(['daily_score'=>100,'category'=>'people','en'=>['title'=>'Incomplete','body'=>[]]]);
  $chosen=app(DailySpotlight::class)->choose();$this->assertSame($old->id,$chosen->article_id);$this->assertFalse((bool)$chosen->is_daily);
  $old->update(['hidden_at'=>now()]);$this->assertNull(app(DailySpotlight::class)->choose());
 }
 public function test_community_stories_qualify_only_with_active_author():void {
  $author=$this->user(false);$a=$this->story(['origin'=>'community','category'=>'community','author_id'=>$author->id]);
  $this->assertSame($a->id,app(DailySpotlight::class)->choose()->article_id);
  $author->forceFill(['is_suspended'=>true])->save();$this->assertNull(app(DailySpotlight::class)->choose());
 }
 public function test_edition_changes_at_seven_am_amsterdam_including_winter():void {
  $service=app(DailySpotlight::class);
  $this->travelTo(\Carbon\Carbon::parse('2026-10-15 06:59:00','Europe/Amsterdam'));$this->assertSame('2026-10-14',$service->edition());
  $this->travelTo(\Carbon\Carbon::parse('2026-10-15 07:00:00','Europe/Amsterdam'));$this->assertSame('2026-10-15',$service->edition());
  $this->travelTo(\Carbon\Carbon::parse('2026-12-15 07:00:00','Europe/Amsterdam'));$this->assertSame('2026-12-15',$service->edition());
 }
 public function test_weekly_rankings_ignore_old_activity_and_feature_three_different_stories():void {
  $daily=$this->story(['daily_score'=>100]);$popular=$this->story(['daily_score'=>80,'category'=>'people']);$liked=$this->story(['daily_score'=>80,'category'=>'energy']);$old=$this->story(['daily_score'=>80,'category'=>'sport','views_count'=>999,'likes_count'=>999]);$u=$this->user(false);
  foreach([$daily,$popular] as $a)DB::table('article_reads')->insert(['article_id'=>$a->id,'visitor_hash'=>str_repeat((string)$a->id,64),'read_date'=>'2026-10-14']);
  DB::table('article_reads')->insert(['article_id'=>$old->id,'visitor_hash'=>str_repeat('f',64),'read_date'=>'2026-10-01']);
  DB::table('user_article_likes')->insert(['article_id'=>$liked->id,'user_id'=>$u->id,'created_at'=>now()]);
  $cards=app(DailySpotlight::class)->highlights();$this->assertSame(['daily','reads','likes'],array_column($cards,'kind'));$this->assertSame([$daily->id,$popular->id,$liked->id],array_map(fn($c)=>$c['article']->id,$cards));
 }
 public function test_likes_fallback_uses_actual_total_instead_of_newest_story():void {
  $daily=$this->story(['daily_score'=>100]);$read=$this->story(['daily_score'=>80]);
  $liked=$this->story(['daily_score'=>80,'likes_count'=>20,'published_at'=>now()->subDays(2)]);
  $this->story(['daily_score'=>80,'likes_count'=>0,'published_at'=>now()->subHour()]);
  DB::table('article_reads')->insert(['article_id'=>$read->id,'visitor_hash'=>str_repeat('f',64),'read_date'=>'2026-10-14']);
  $cards=app(DailySpotlight::class)->highlights();
  $this->assertSame(['daily','reads','likes_total'],array_column($cards,'kind'));
  $this->assertSame($liked->id,$cards[2]['article']->id);
  $this->get('/')->assertOk()->assertSee('Meeste lichtpuntjes')->assertSee('data-feature-card="'.$liked->id.'"',false);
 }
 public function test_manual_override_is_admin_only_and_cannot_feature_hidden_story():void {
  $first=$this->story();$next=$this->story(['category'=>'people','daily_score'=>90]);
  $this->actingAs($this->user(false))->post('/beheer/dagverhaal/'.$first->id)->assertForbidden();
  $this->actingAs($this->user())->post('/beheer/dagverhaal/'.$first->id)->assertRedirect();$this->assertTrue((bool)app(DailySpotlight::class)->choose()->manual);
  $first->update(['hidden_at'=>now()]);$this->post('/beheer/dagverhaal/'.$first->id)->assertUnprocessable();
  $this->post('/beheer/dagverhaal/anders')->assertRedirect();
 }
 public function test_score_backfill_uses_bounded_ai_calls_and_homepage_uses_existing_images():void {
  $a=$this->story(['daily_score'=>null,'daily_scored_at'=>null]);
  $this->mock(GeminiJson::class,fn($m)=>$m->shouldReceive('ask')->once()->andReturn(['daily_score'=>92,'daily_reason_nl'=>'Hoop voor iedereen','daily_reason_en'=>'Hope for everyone']));
  $this->artisan('news:spotlight-score',['--limit'=>1])->assertExitCode(0);$this->assertSame(92,$a->fresh()->daily_score);
  $this->get('/')->assertOk()->assertSee('Lichtpuntje van de dag')->assertSee('data-feature-story="'.$a->id.'"',false)->assertSee('Jouw Lichtpuntje')->assertDontSee('id="earnTitle"',false);
  $this->get('/en')->assertOk()->assertSee('Bright spot of the day')->assertSee('A sunny story');
  $this->get('/nl/onderwerp/nature')->assertOk()->assertSee('data-feature-card="'.$a->id.'"',false)->assertDontSee('class="card" data-read="'.$a->id.'"',false);
 }
 public function test_scoring_invalid_result_does_not_modify_publication_or_translations():void {
  $a=$this->story(['daily_score'=>null,'daily_scored_at'=>null]);$before=$a->nl;
  $this->mock(GeminiJson::class,fn($m)=>$m->shouldReceive('ask')->once()->andReturn(['daily_score'=>120]));
  $this->artisan('news:spotlight-score',['--limit'=>1])->assertExitCode(1);$a->refresh();$this->assertSame('published',$a->status);$this->assertSame($before,$a->nl);$this->assertNull($a->daily_score);
 }
 public function test_new_news_gets_its_score_in_the_same_ai_request_without_extra_calls():void {
  config(['news.use_local_text_ai'=>true,'local-ai.enabled'=>true,'news.gemini_enabled'=>false,'openai.enabled'=>false]);
  $a=$this->story(['status'=>'pending','daily_score'=>null,'daily_scored_at'=>null,'source_description'=>str_repeat('A reliable positive development. ',10)]);
  $text=['title'=>'Goed nieuws','teaser'=>'Een mooie ontwikkeling','body'=>['Een betrouwbare samenvatting.']];
  $en=['title'=>'Good news','teaser'=>'A welcome change','body'=>['A reliable summary.']];
  $this->mock(\App\Services\LocalAi::class,function($m)use($text,$en){
   $m->shouldReceive('ask')->once()->ordered()->withArgs(fn($prompt,$data,$schema)=>isset($schema['properties']['daily_score']))
     ->andReturn(['decision'=>'suitable','reason'=>'Positief','category'=>'nature','nl'=>$text,'en'=>$en,'daily_score'=>93,'daily_focus'=>'nature_animals','daily_reason_nl'=>'Breed en hoopvol','daily_reason_en'=>'Broad and hopeful']);
   $m->shouldReceive('ask')->once()->ordered()->andReturn(['verdict'=>'ready','review_note'=>'','nl'=>$text,'en'=>$en]);
   $m->shouldReceive('ask')->once()->ordered()->andReturn(['facts_supported'=>true,'same_facts_in_both_languages'=>true,'natural_language'=>true,'reason'=>'']);
  });
  app(NewsImporter::class)->assess($a);$a->refresh();$this->assertSame('published',$a->status);$this->assertSame(93,$a->daily_score);Http::assertNothingSent();
 }
 public function test_invalid_optional_score_does_not_turn_approved_news_into_a_moderation_failure():void {
  $fields=DailyStoryScore::optionalFields(['daily_score'=>120]);$this->assertNull($fields['daily_score']);$this->assertNull($fields['daily_scored_at']);
 }

 public function test_drawn_illustrations_have_no_repeated_caption_but_other_generated_images_keep_theirs():void {
  $a=$this->story(['photo'=>['url'=>'/news-images/'.str_repeat('a',64).'.png','generated'=>true,'style'=>'lichtpunt-paper-v1']]);
  $html=$this->get('/')->assertOk()->getContent();$body=preg_replace('/<script\b[^>]*>.*?<\/script>/is','',substr($html,strpos($html,'<body')));
  $this->assertStringNotContainsString('AI-gegenereerde illustratie',$body);$this->assertStringContainsString('Ik maak de afbeeldingen met AI',$body);
  $html=$this->get(\App\Support\StorySeo::path($a))->assertOk()->getContent();$body=preg_replace('/<script\b[^>]*>.*?<\/script>/is','',substr($html,strpos($html,'<body')));$this->assertStringNotContainsString('AI-gegenereerde illustratie',$body);$this->assertStringNotContainsString('Met AI gemaakte samenvatting',$body);
  $a->update(['photo'=>['url'=>'/news-images/'.str_repeat('a',64).'.png','generated'=>true,'style'=>'older-realistic-style']]);
  $html=$this->get(\App\Support\StorySeo::path($a))->assertOk()->getContent();$body=preg_replace('/<script\b[^>]*>.*?<\/script>/is','',substr($html,strpos($html,'<body')));$this->assertStringContainsString('AI-beeld: lees hoe we AI gebruiken',$body);
 }

 public function test_paper_moment_strip_follows_nine_articles_and_highlights_and_contains_only_shared_approved_moments():void {
  for($i=0;$i<14;$i++)$this->story(['published_at'=>now()->subMinutes($i),'category'=>$i<12?'nature':'sport']);
  $u=$this->user(false);
  $featuredStory=$this->story(['category'=>'sport']);
  $this->mock(DailySpotlight::class,fn($mock)=>$mock->shouldReceive('highlights')->andReturn([['kind'=>'daily','article'=>$featuredStory]]));
  $community=$this->story(['origin'=>'community','author_id'=>$u->id,'published_at'=>now()->addMinute(),'daily_score'=>0]);
  foreach([
   ['body'=>'PUBLIC_PAPER_MOMENT','visibility'=>'public','status'=>'approved'],
   ['body'=>'PRIVATE_MUST_STAY_PRIVATE','visibility'=>'private','status'=>'approved'],
   ['body'=>'PENDING_MUST_STAY_PRIVATE','visibility'=>'public','status'=>'pending']
  ] as $v)\App\Models\PositiveMoment::create($v+['user_id'=>$u->id,'moment_date'=>now()->toDateString(),'ai_accepted_at'=>now()]);
  foreach(range(1,4) as $i)\App\Models\PositiveMoment::create(['body'=>"PUBLIC_PAPER_MOMENT_$i",'visibility'=>'public','status'=>'approved','user_id'=>$u->id,'moment_date'=>now()->toDateString(),'ai_accepted_at'=>now()]);
  $response=$this->get('/')->assertOk()->assertSee('PUBLIC_PAPER_MOMENT')->assertDontSee('PRIVATE_MUST_STAY_PRIVATE')->assertDontSee('PENDING_MUST_STAY_PRIVATE')->assertSee('moment-paper-strip')->assertSee('data-article-photo')->assertSee('href="#about-ai"',false)->assertDontSee('<details class="ai-image-label"',false);
  $html=$response->getContent();
  $this->assertSame(['PUBLIC_PAPER_MOMENT_4','PUBLIC_PAPER_MOMENT_3','PUBLIC_PAPER_MOMENT_2','PUBLIC_PAPER_MOMENT_1'],$response->viewData('momentHighlights')->pluck('body')->all());
  $this->assertSame(4,substr_count($html,'<article class="moment-paper-note '));
  $response->assertSeeInOrder(['id="dailyHighlights"','class="moment-home-grid','class="homepage-prompt-grid"','class="daily-return-cards"'],false);
  $cards=$response->viewData('feed')['articles'];
  $bar=strpos($html,'moment-home-grid moment-paper-strip');
  $this->assertNotFalse($bar);
  $this->assertCount(9,$cards);
  $this->assertSame(['nature'],array_unique(array_column($cards,'cat')));
  $this->assertSame(['news'],array_unique(array_column($cards,'origin')));
  $ids=array_column($cards,'id');
  $sorted=$ids;sort($sorted,SORT_NUMERIC);
  $this->assertSame($sorted,$ids);
  $featured=strpos($html,'id="dailyHighlights"');
  $this->assertNotFalse($featured);
  $this->assertSame(9,substr_count(substr($html,0,$featured),'class="card" data-read="'));
  $this->assertGreaterThan($featured,$bar);
  $this->assertSame(1,substr_count($html,'moment-home-grid moment-paper-strip'));
  $second=$this->get('/?page=2')->assertOk();
  $second->assertSeeInOrder(['class="moment-home-grid','class="homepage-prompt-grid"'],false);
  $this->assertContains((string)$community->id,array_column($second->viewData('feed')['articles'],'id'));
  $this->assertEmpty(array_intersect(array_column($cards,'id'),array_column($second->viewData('feed')['articles'],'id')));
  $this->get('/en')->assertOk()->assertSee('Small joys, shared with you.');
 }
}
