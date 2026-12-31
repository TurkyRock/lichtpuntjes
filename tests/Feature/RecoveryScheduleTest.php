<?php
namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Console\Scheduling\Schedule;
use App\Models\Article;
use App\Services\{AiAvailability,AiWaitException,DailyStoryScore,GeminiJson,LocalAiPending};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

class RecoveryScheduleTest extends TestCase {
 use RefreshDatabase;
 private function article():Article {
  config(['news-feeds.strict_publisher_rights'=>false,'local-ai.enabled'=>false]);
  $this->mock(\App\Services\NewsFeeds\Rights::class)->shouldReceive('permitted')->andReturn(true);
  return Article::create(['fingerprint'=>bin2hex(random_bytes(16)),'origin'=>'news','status'=>'published','source_title'=>'Goed nieuws','source_name'=>'Testbron','source_url'=>'https://example.com/news','category'=>'nature','published_at'=>now(),'nl'=>['title'=>'Goed nieuws','body'=>['Een positief verhaal.']],'en'=>['body'=>['Good news.']]]);
 }
 public function test_legacy_config_cache_keeps_new_news_cutoff():void {
  $this->travelTo(now()->parse('2026-12-31 13:39:59','UTC'));
  $old=$this->article();
  $this->travel(1)->second();
  $new=$this->article();
  $settings=config('local-ai');
  unset($settings['news_from']);
  config(['local-ai'=>$settings]);
  $this->assertFalse(\App\Services\LocalAi::modernNews($old->id));
  $this->assertTrue(\App\Services\LocalAi::modernNews($new->id));
  config(['local-ai.news_from'=>null]);
  $this->assertFalse(\App\Services\LocalAi::modernNews($new->id));
 }
 public function test_new_news_uses_local_qwen35_only_on_capable_workers():void {
  $old=$this->article();
  $this->travel(2)->seconds();
  $new=$this->article();
  config(['local-ai.news_from'=>now()->toDateTimeString(),'local-ai.model'=>'qwen3:8b',
   'news.gemini_enabled'=>false,'openai.enabled'=>false,'local-ai.enabled'=>true]);
  $ai=app(\App\Services\LocalAi::class);
  $schema=['type'=>'OBJECT','properties'=>['answer'=>['type'=>'STRING']]];
  foreach ([[$new,'news'],[$old,'news'],[$new,'news_repair'],[$new,'story']] as [$article,$kind]) {
   try {
    $ai->askOnLaptop('test',['id'=>$article->id,'kind'=>$kind],$schema,null,$kind,$article->id);
    $this->fail('Expected queue');
   } catch (LocalAiPending) {}
  }
  $this->assertSame($old->id,$ai->claim()['article_id']);
  $this->assertSame('story',$ai->claim()['kind']);
  $this->assertNull($ai->claim());
  $job=$ai->claim(false,true,true);
  $this->assertSame('qwen3.5:9b',$job['model']);
  $this->assertSame($new->id,$job['article_id']);
  $this->assertTrue($ai->complete($job['id'],$job['lease'],['answer'=>'ok'],100)['saved']);
  $repair=$ai->claim(false,true,true);
  $this->assertTrue($repair['news_repair']);
  $this->assertSame('qwen3.5:9b',$repair['model']);
 }
 public function test_known_ai_pause_does_not_spend_a_score_attempt():void {
  $a=$this->article();app(AiAvailability::class)->pause(429,[]);
  $this->mock(GeminiJson::class,fn($m)=>$m->shouldNotReceive('ask'));
  try {app(DailyStoryScore::class)->assess($a);$this->fail('Expected pause');}catch(AiWaitException $e){}
  $this->assertSame(0,(int)$a->fresh()->daily_score_attempts);
 }
 public function test_new_ai_pause_restores_the_attempt_and_retains_missing_score():void {
  $a=$this->article();
  $this->mock(GeminiJson::class,fn($m)=>$m->shouldReceive('ask')->once()->andThrow(new AiWaitException(CarbonImmutable::now()->addMinutes(2),'rate_limit')));
  try {app(DailyStoryScore::class)->assess($a);$this->fail('Expected pause');}catch(AiWaitException $e){}
  $this->assertSame(0,(int)$a->fresh()->daily_score_attempts);
  $this->assertNull($a->fresh()->daily_scored_at);
 }
 public function test_gemini_daily_quota_uses_ollama_only_until_the_pause_expires():void {
  $token=str_repeat('t',40);
  config(['openai.enabled'=>false,'news.gemini_enabled'=>true,'news.gemini_model'=>'gemini-test',
   'news.gemini_key'=>'test-key','local-ai.enabled'=>true,'local-ai.token_hash'=>hash('sha256',$token),
   'local-ai.model'=>'qwen3:8b']);
  $availability=app(AiAvailability::class);
  Http::preventStrayRequests();
  Http::fake(['https://generativelanguage.googleapis.com/*'=>Http::sequence()
   ->push(['error'=>['details'=>[['violations'=>[['quotaId'=>'RequestsPerDay']]]]]],429)
   ->push(['candidates'=>[['finishReason'=>'STOP','content'=>['parts'=>[['text'=>'{"provider":"gemini"}']]]]]])]);

  $gemini=app(GeminiJson::class);
  $schema=['type'=>'OBJECT','properties'=>['provider'=>['type'=>'STRING']]];
  $this->withToken($token)->postJson('/api/local-ai/claim')->assertOk()->assertJsonPath('job',null);
  try {
   $gemini->ask('Review',['title'=>'News'],$schema,null,['kind'=>'news','article_id'=>42]);
   $this->fail('Expected a pending Ollama job.');
  } catch (LocalAiPending) {}
  $this->assertSame('daily_quota',$availability->activePause()?->reason);
  $availability->check();
  $job=$this->postJson('/api/local-ai/claim')->assertOk()
   ->assertJsonPath('job.model','qwen3:8b')->assertJsonPath('job.article_id',42)->json('job');
  $this->postJson('/api/local-ai/'.$job['id'].'/complete',['lease'=>$job['lease'],'result'=>['provider'=>'ollama']])
   ->assertOk()->assertJsonPath('saved',true);
  $this->assertSame(['provider'=>'ollama'],$gemini->ask('Review',['title'=>'News'],$schema,null,['kind'=>'news','article_id'=>42]));
  Http::assertSentCount(1);
  $this->travelTo($availability->activePause()->retryAt->addSecond());
  $this->assertSame(['provider'=>'gemini'],$gemini->ask('Review',['title'=>'News'],$schema));
  $this->postJson('/api/local-ai/claim')->assertOk()->assertJsonPath('job',null);
  Http::assertSentCount(2);
 }
 public function test_successful_score_is_saved():void {
  $a=$this->article();
  $this->mock(GeminiJson::class,fn($m)=>$m->shouldReceive('ask')->once()->andReturn(['daily_score'=>85,'daily_reason_nl'=>'Hoopvol','daily_reason_en'=>'Hopeful']));
  app(DailyStoryScore::class)->assess($a);
  $this->assertSame(85,$a->fresh()->daily_score);
  $this->assertNotNull($a->fresh()->daily_scored_at);
 }
 public function test_recovery_tasks_are_registered_with_overlap_protection():void {
  $events=collect(app(Schedule::class)->events());
  foreach(['news:spotlight-score --limit=5'=>'40 * * * *','comments:review --limit=10 --retry-errors'=>'*/10 * * * *','support:sync --limit=25'=>'*/15 * * * *'] as $command=>$expression){
   $event=$events->first(fn($e)=>str_contains($e->command??'',$command));
   $this->assertNotNull($event,$command);$this->assertSame($expression,$event->expression);
   $this->assertTrue($event->withoutOverlapping);$this->assertTrue($event->runInBackground);
  }
  $payment=$events->first(fn($e)=>str_contains($e->command??'','support:sync'));
  config(['support.enabled'=>false]);$this->assertFalse($payment->filtersPass($this->app));
 }
}
