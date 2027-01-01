<?php
namespace Tests\Feature;
use Tests\TestCase;
use App\Models\Article;
use App\Services\{ArticlePhotoFinder,GeminiTemporaryException,ImageBudgetException,NewsCategoryBalance,NewsDuplicates,NewsImporter};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache,File,Http};
use Illuminate\Support\Sleep;

class HourlyNewsCollectionTest extends TestCase
{
    use RefreshDatabase;
    private string $folder;
    protected function setUp():void {
        parent::setUp();$this->travelTo(\Carbon\Carbon::parse('2026-12-01 12:00:00','UTC'));
        $this->folder=storage_path('framework/testing/hourly-'.bin2hex(random_bytes(6)));
        config(['news_stock.enabled'=>false,'news_hourly.state_file'=>$this->folder.'/state.json','news_hourly.assessment_delay'=>0,'news_hourly.per_category'=>3,'cache.default'=>'array','news.use_local_text_ai'=>false]);
        $this->mock(\App\Services\Maintenance\StorageUsage::class,fn($m)=>$m->shouldReceive('importsAllowed')->andReturn(true));
        Sleep::fake();Http::preventStrayRequests();
        $this->mock(NewsDuplicates::class,fn($m)=>$m->shouldReceive('hideIfDuplicate')->andReturn(false));
    }
    protected function tearDown():void {File::deleteDirectory($this->folder);$this->travelBack();parent::tearDown();}
    private function story(string $cat,string $status='news_ready'):Article {
        $tag=bin2hex(random_bytes(8));
        $url='https://www.utrecht.nl/nieuws/nieuwsbericht-gemeente-utrecht/'.$tag;
        $body=str_repeat('Veel positief nieuws. ',20);
        $attribution=['source_key'=>'utrecht','author'=>'Gemeente Utrecht','verified_item'=>true,'original_url'=>$url,'text_hash'=>hash('sha256',$body)];
        return Article::create(['fingerprint'=>hash('sha256',$tag),'origin'=>'news','status'=>$status,'source_title'=>'Hoopvol '.$tag,'source_description'=>$body,'source_attribution'=>$attribution,'source_name'=>'Bron','source_url'=>$url,'category'=>$cat,'published_at'=>now(),'nl'=>['title'=>'Hoopvol '.$tag,'teaser'=>'Een mooie ontwikkeling.','body'=>['Een volledig positief verhaal.']],'en'=>['title'=>'Hopeful '.$tag,'teaser'=>'A lovely development.','body'=>['An uplifting story.']]]);
    }
    private function ready(int $per=3):void {foreach(NewsCategoryBalance::CATEGORIES as $cat)for($i=0;$i<$per;$i++)$this->story($cat);}

    public function test_approved_text_can_be_repaired_when_its_geographic_quota_is_full(): void
    {
        config(['news_stock.enabled'=>true,'news_stock.publication_hours'=>[13],
            'news_stock.per_category'=>2,'news_stock.national'=>1]);
        $published = $this->story('nature', 'published');
        $published->update(['story_country'=>'GB']);
        \Illuminate\Support\Facades\DB::table('news_publication_slots')->insert([
            'publication_date'=>'2026-12-01','publication_hour'=>12,'category'=>'nature',
            'article_id'=>$published->id,'created_at'=>now(),
        ]);
        $approved = $this->story('nature', 'error');
        $approved->update(['story_country'=>'GB','news_first_approved_at'=>now()->utc()]);

        $this->mock(NewsImporter::class, function ($importer) use ($approved) {
            $importer->shouldReceive('assess')->once()->withArgs(
                fn (Article $article, bool $reserve, string $status) => $article->is($approved) && $reserve && $status==='news_ready'
            );
        });

        $this->artisan('news:reserve', ['--category'=>'nature','--refill'=>true])->assertSuccessful();
    }

    public function test_repair_turn_rotates_and_records_unexpected_errors(): void
    {
        config(['news_stock.enabled'=>true]);
        $first=$this->story('nature','pending');
        $first->update(['news_first_approved_at'=>now()->subDays(3)]);
        $next=$this->story('nature','pending');
        $next->update(['news_first_approved_at'=>now()->subDay()]);
        $this->travel(1)->minute();
        $this->mock(NewsImporter::class,function($m)use($first,$next){
            $m->shouldReceive('assess')->once()->ordered()->withArgs(fn($a)=>$first->is($a))->andThrow(new \TypeError('private debug info'));
            $m->shouldReceive('assess')->once()->ordered()->withArgs(fn($a)=>$next->is($a));
        });
        $this->artisan('news:reserve',['--category'=>'nature','--repair-approved'=>true])->assertSuccessful();
        $this->assertStringContainsString('Technische fout',$first->fresh()->reason);
        $this->assertStringNotContainsString('private debug info',$first->fresh()->reason);
        $this->travel(16)->minutes();
        $this->artisan('news:reserve',['--category'=>'nature','--repair-approved'=>true])->assertSuccessful();
    }

    public function test_old_approved_errors_remain_in_monitor_after_thirty_newer_articles(): void
    {
        $old=$this->story('nature','error');
        $old->update(['news_first_approved_at'=>now()]);
        $this->travel(1)->hour();
        for($i=0;$i<30;$i++) $this->story('nature','pending');
        $monitor=app(\App\Services\PipelineStatus::class);
        $rows=$monitor->snapshot(true)['news_articles'];
        $this->assertCount(31,$rows);
        $this->assertContains($old->id,array_column($rows,'id'));
        $this->assertCount(1,$monitor->snapshot(true,$old->id)['news_articles']);
    }

    public function test_repair_round_resumes_only_approved_text_even_outside_normal_hours(): void
    {
        config(['news_stock.enabled'=>true,'news_stock.preparation_hours'=>[22]]);
        $approved = $this->story('nature', 'pending');
        $approved->update(['news_first_approved_at'=>now()->utc()]);
        $this->story('nature', 'pending');

        $this->mock(NewsImporter::class, function ($importer) use ($approved) {
            $importer->shouldReceive('assess')->once()->withArgs(
                fn (Article $article, bool $reserve, string $status) =>
                    $article->is($approved) && $reserve && $status==='news_ready'
            );
        });

        $this->artisan('news:reserve', ['--category'=>'nature','--repair-approved'=>true])->assertSuccessful();
    }

    public function test_approved_text_can_be_repaired_after_both_category_targets_are_met(): void
    {
        config(['news_stock.enabled'=>true,'news_stock.publication_hours'=>[13],
            'news_stock.per_category'=>1,'news_stock.suitable_per_category'=>1]);
        $published = $this->story('nature', 'published');
        \Illuminate\Support\Facades\DB::table('news_publication_slots')->insert([
            'publication_date'=>'2026-12-01','publication_hour'=>12,'category'=>'nature',
            'article_id'=>$published->id,'created_at'=>now(),
        ]);
        $approved = $this->story('nature', 'error');
        $approved->update(['news_first_approved_at'=>now()->utc(),'news_first_approved_category'=>'nature']);
        $this->story('nature', 'pending');

        $this->mock(NewsImporter::class, function ($importer) use ($approved) {
            $importer->shouldReceive('assess')->once()->withArgs(
                fn (Article $article, bool $reserve, string $status) => $article->is($approved) && $reserve && $status==='news_ready'
            );
        });

        $this->artisan('news:reserve', ['--category'=>'nature','--refill'=>true])->assertSuccessful();
    }
    private function photos(int $count):void {$this->mock(ArticlePhotoFinder::class,function($m)use($count){$m->shouldReceive('attach')->times($count)->andReturn(true);$m->shouldReceive('current')->times($count)->andReturn(true);});}
    private function assertThreeNew(array $old=[]):void {
        foreach(NewsCategoryBalance::CATEGORIES as $cat)$this->assertSame(3,Article::where('status','published')->where('category',$cat)->whereNotIn('id',$old)->count());
        Http::assertNothingSent();
    }
    public function test_adds_three_per_category_despite_an_unbalanced_existing_collection_and_is_idempotent():void {
        $old=[];for($i=0;$i<20;$i++)$old[]=$this->story('sport','published')->id;
        $this->ready();$this->photos(21);$this->mock(NewsImporter::class,fn($m)=>$m->shouldNotReceive('fetchPage'));
        $this->artisan('news:hourly',['--per-category'=>3])->assertSuccessful();$this->assertThreeNew($old);
        $this->artisan('news:hourly',['--per-category'=>3])->expectsOutput('Deze uurronde is al afgerond. Er worden geen extra artikelen geplaatst.')->assertSuccessful();
        $this->assertDatabaseCount('articles',41);
    }
    public function test_next_hour_creates_a_new_batch_and_keeps_the_previous_news():void {
        $this->ready();$this->photos(42);$this->mock(NewsImporter::class,fn($m)=>$m->shouldNotReceive('fetchPage'));
        $this->artisan('news:hourly')->assertSuccessful();$old=Article::where('status','published')->pluck('id')->all();
        $this->travel(1)->hours();$this->ready();$this->artisan('news:hourly')->assertSuccessful();$this->assertThreeNew($old);$this->assertDatabaseCount('articles',42);
    }
    public function test_fetches_past_rejections_and_uses_actual_ai_categories():void {
        $this->ready(2);$this->photos(21);
        $this->mock(NewsImporter::class,function($m){
            $m->shouldReceive('fetchPage')->times(7)->andReturnUsing(function($cursor,$cat){
                $good=$this->story($cat,'pending');$bad=$this->story($cat,'pending');$bad->update(['source_name'=>'Afwijzen']);return ['created'=>[$bad->id,$good->id],'next'=>null];
            });
            $m->shouldReceive('assess')->times(14)->withArgs(function($article,$stage,$status){
                $this->assertTrue($stage);$this->assertSame('news_ready',$status);
                $existing=$article->source_name==='Afwijzen';
                // Each fetched pair contains one suitable and one rejected story.
                $article->update(['status'=>$existing?'rejected':'news_ready']);return true;
            });
        });
        $this->artisan('news:hourly')->assertSuccessful();$this->assertThreeNew();$this->assertSame(7,Article::where('status','rejected')->count());
    }
    public function test_budget_pause_resumes_in_the_same_hour_without_double_counting():void {
        $this->ready();$calls=0;
        $this->mock(ArticlePhotoFinder::class,function($m)use(&$calls){$m->shouldReceive('attach')->times(22)->andReturnUsing(function()use(&$calls){if(++$calls===3)throw new ImageBudgetException('Dagbudget op.');return true;});$m->shouldReceive('current')->times(21)->andReturn(true);});
        $this->mock(NewsImporter::class,fn($m)=>$m->shouldNotReceive('fetchPage'));
        $this->artisan('news:hourly')->assertExitCode(2);$this->assertSame(2,Article::where('status','published')->count());
        $this->artisan('news:hourly',['--resume'=>true])->assertSuccessful();$this->assertThreeNew();$this->assertDatabaseCount('articles',21);
    }
    public function test_the_real_daily_image_budget_is_not_bypassed():void {
        config(['news_cycle.image_budget_enabled'=>true,'news_cycle.news_images'=>30,'news_cycle.budget_file'=>$this->folder.'/budget.json']);
        $this->ready();
        $this->mock(ArticlePhotoFinder::class,function($m){$m->shouldReceive('attach')->times(31)->andReturnUsing(function($a){$this->assertSame('lichtpunt-photo-v1',$a->photo['requested_style']);app(\App\Services\DailyIllustrationBudget::class)->reserve($a);return true;});$m->shouldReceive('current')->times(30)->andReturn(true);});
        $this->mock(NewsImporter::class,fn($m)=>$m->shouldNotReceive('fetchPage'));
        $this->artisan('news:hourly')->assertSuccessful();$this->travel(1)->hours();$this->ready();
        $this->artisan('news:hourly')->assertExitCode(2);$this->assertSame(30,Article::where('status','published')->count());
        $this->assertSame(12,Article::where('status','news_ready')->count());
    }
    public function test_crash_after_publication_is_reconciled_from_the_previously_saved_selection():void {
        $ids=[];for($i=0;$i<3;$i++)$ids[$this->story('nature','published')->id]='nature';
        foreach(array_diff(NewsCategoryBalance::CATEGORIES,['nature']) as $cat)for($i=0;$i<3;$i++)$this->story($cat);
        File::ensureDirectoryExists($this->folder);File::put($this->folder.'/state.json',json_encode(['version'=>1,'hour'=>now('UTC')->format('Y-m-d-H'),'target'=>3,'selected'=>$ids,'finished'=>false]));
        $this->photos(18);$this->mock(NewsImporter::class,fn($m)=>$m->shouldNotReceive('fetchPage'));
        $this->artisan('news:hourly')->assertSuccessful();$this->assertThreeNew();
    }
    public function test_exhausted_sources_do_not_lower_the_quality_bar_or_loop_forever():void {
        $this->mock(NewsImporter::class,fn($m)=>$m->shouldReceive('fetchPage')->times(7)->andReturn(['created'=>[],'next'=>null]));
        $this->photos(1);
        $this->artisan('news:hourly')->assertSuccessful();$this->assertDatabaseCount('articles',0);
        $this->story('nature');
        $this->artisan('news:hourly',['--resume'=>true])->assertSuccessful();
        $this->assertSame(1,Article::visible()->count());
    }
    public function test_temporary_gemini_failure_allows_ready_stock_and_resumes_within_the_hour():void {
        foreach(NewsCategoryBalance::CATEGORIES as $cat)for($i=0;$i<(in_array($cat,['nature','games'])?2:3);$i++)$this->story($cat);
        $pending=$this->story('nature','pending');
        $this->photos(21);
        $this->mock(NewsImporter::class,function($m)use($pending){
            $m->shouldReceive('assess')->once()->withArgs(fn($a,$stage,$status)=>$a->id===$pending->id&&$stage===true&&$status==='news_ready')
                ->andThrow(new GeminiTemporaryException('Gemini HTTP 503.'));
            $m->shouldReceive('assess')->once()->withArgs(fn($a)=>$a->id===$pending->id)->andReturnUsing(fn($a)=>$a->update(['status'=>'news_ready']));
            $m->shouldNotReceive('fetchPage');
        });
        $this->artisan('news:hourly')->assertSuccessful();
        $this->assertSame(19,Article::where('status','published')->count());
        $this->story('games');
        $this->artisan('news:hourly',['--resume'=>true])->assertSuccessful();
        $this->assertSame('pending',$pending->fresh()->status);
        $this->assertSame(20,Article::where('status','published')->count());
        $this->assertFalse(json_decode(File::get($this->folder.'/state.json'),true)['finished']);
        $this->travel(2)->minutes();
        $this->artisan('news:hourly',['--resume'=>true])->assertSuccessful();
        $this->assertThreeNew();
    }

    public function test_minute_scheduler_can_start_a_missed_hour_once():void {
        config(['news_hourly.per_category'=>1]);
        $this->ready(1);
        $this->photos(7);
        $this->mock(NewsImporter::class,fn($m)=>$m->shouldNotReceive('fetchPage'));
        $this->travel(1)->minutes();
        $this->artisan('news:hourly',['--resume'=>true])->assertSuccessful();
        $this->assertSame(0,Article::visible()->count());
        $this->artisan('news:hourly',['--resume'=>true,'--start-missed'=>true])->assertSuccessful();
        $this->artisan('news:hourly',['--resume'=>true,'--start-missed'=>true])->assertSuccessful();
        $this->assertSame(7,Article::visible()->count());
    }

    public function test_text_assessment_rotates_between_open_categories():void {
        config(['news_hourly.per_category'=>1,'news-feeds.enabled'=>false]);
        $this->ready(1);
        Article::whereIn('category',['science','games'])->update(['status'=>'pending']);
        $rejected=$this->story('science','pending');
        $this->photos(7);
        $assessed=[];
        $this->mock(NewsImporter::class,function($m)use(&$assessed,$rejected){
            $m->shouldNotReceive('fetchPage');
            $m->shouldReceive('assess')->times(3)->andReturnUsing(function(Article $article)use(&$assessed,$rejected){
                $assessed[]=$article->category;
                $article->update(['status'=>$article->is($rejected)?'rejected':'news_ready']);
            });
        });
        $this->artisan('news:hourly')->assertSuccessful();
        $this->assertSame(['science','games','science'],$assessed);
        $this->assertSame(7,Article::visible()->count());
    }

    public function test_production_target_publishes_one_per_category_and_keeps_extra_news_ready():void {
        config(['news_hourly.per_category'=>1]);
        $this->ready(2);
        $this->photos(7);
        $this->mock(NewsImporter::class,fn($m)=>$m->shouldNotReceive('fetchPage'));
        $this->artisan('news:hourly')->assertSuccessful();
        $this->artisan('news:hourly',['--resume'=>true])->assertSuccessful();
        foreach(NewsCategoryBalance::CATEGORIES as $category){
            $this->assertSame(1,Article::visible()->where('category',$category)->count());
            $this->assertSame(1,Article::where('status','news_ready')->where('category',$category)->count());
        }
    }

    public function test_newsdata_cooldown_does_not_block_prepared_articles():void {
        config(['news_hourly.per_category'=>1]);
        $this->story('nature');
        $this->photos(1);
        $this->mock(NewsImporter::class,fn($m)=>$m->shouldNotReceive('fetchPage'));
        File::ensureDirectoryExists($this->folder);
        File::put($this->folder.'/state.json',json_encode([
            'version'=>1,'hour'=>now('UTC')->format('Y-m-d-H'),'target'=>1,'selected'=>[],
            'retry_at'=>now()->addMinutes(10)->toIso8601String(),'finished'=>false,
        ]));
        $this->artisan('news:hourly',['--resume'=>true])->assertSuccessful();
        $this->assertSame(1,Article::visible()->where('category','nature')->count());
    }

    public function test_publisher_pool_can_fill_all_categories_during_newsdata_cooldown():void {
        config(['news_hourly.per_category'=>1,'news-feeds.enabled'=>true,'news.newsdata_key'=>'test']);
        Http::fake(['newsdata.io/*'=>Http::response([],429)]);
        $pool=$this->partialMock(\App\Services\NewsFeeds\Pool::class);
        $pool->shouldReceive('select')->with(null,'nature')->once()->andReturnNull();
        $importer=app(NewsImporter::class);
        for($i=0;$i<2;$i++){
            try{
                $importer->fetchPage('provider-continuation','nature');
                $this->fail('Expected the provider cooldown.');
            }catch(\App\Services\NewsDataRateLimitException $e){
                $this->assertSame(now()->addMinutes(15)->timestamp,$e->retryAt->timestamp);
            }
        }
        Http::assertSentCount(1);
        $pool->shouldReceive('select')->with(null,'nature')->once()->andReturnNull();
        foreach(NewsCategoryBalance::CATEGORIES as $category){
            $pool->shouldReceive('select')->with(null,$category)->once()->andReturnUsing(fn()=>$this->story($category));
        }
        $this->photos(7);
        $this->artisan('news:hourly')->assertSuccessful();
        $this->assertSame(7,Article::visible()->count());
        Http::assertSentCount(1);
    }

    public function test_pending_image_does_not_hold_other_categories():void {
        config(['news_hourly.per_category'=>1]);
        $this->ready(1);
        $this->mock(ArticlePhotoFinder::class,function($m){
            $m->shouldReceive('attach')->times(7)->andReturnUsing(function(Article $article){
                if ($article->category==='games') throw new \App\Services\ImagePendingException('Wacht op de worker.');
                return true;
            });
            $m->shouldReceive('current')->times(6)->andReturn(true);
        });
        $this->mock(NewsImporter::class,fn($m)=>$m->shouldNotReceive('fetchPage'));
        $this->artisan('news:hourly')->assertSuccessful();
        $this->assertSame(6,Article::visible()->count());
        $this->assertFalse(json_decode(File::get($this->folder.'/state.json'),true)['finished']);
    }

    public function test_two_hours_publish_one_per_category_from_the_private_reserve_during_a_newsdata_limit():void {
        config(['news_hourly.per_category'=>1,'news_hourly.reserve_per_category'=>2,'news.newsdata_key'=>'test']);
        foreach (NewsCategoryBalance::CATEGORIES as $category) {
            $this->story($category,'pending');
            $this->story($category,'pending');
        }
        Http::fake(['newsdata.io/*'=>Http::response([],429,['Retry-After'=>'10800'])]);
        try {
            app(NewsImporter::class)->fetchPage('provider-continuation','nature');
            $this->fail('Expected the provider cooldown.');
        } catch (\App\Services\NewsDataRateLimitException) {
            Http::assertSentCount(1);
        }
        $this->mock(NewsImporter::class,function($m){
            $m->shouldReceive('assess')->times(14)->andReturnUsing(fn(Article $article)=>$article->update(['status'=>'news_ready']));
            $m->shouldNotReceive('fetchPage');
        });
        $this->mock(ArticlePhotoFinder::class,function($m){
            $m->shouldReceive('current')->andReturnUsing(fn(Article $article)=>($article->photo['style']??null)==='lichtpunt-photo-v1');
            $m->shouldReceive('attach')->times(14)->andReturnUsing(fn(Article $article)=>$article->update(['photo'=>['style'=>'lichtpunt-photo-v1']]));
        });
        $this->artisan('news:reserve')->assertSuccessful();
        $this->artisan('news:reserve')->assertSuccessful();
        $this->artisan('news:reserve --status')->expectsOutput('Games: 2/2 publicatieklaar.')->assertSuccessful();
        $this->assertSame(0,Article::visible()->count());
        $this->assertSame(14,Article::where('status','news_ready')->count());
        for($hour=1;$hour<=2;$hour++){
            $this->artisan('news:hourly')->assertSuccessful();
            foreach(NewsCategoryBalance::CATEGORIES as $category){
                $this->assertSame($hour,Article::visible()->where('category',$category)->count());
            }
            $this->travel(1)->hours();
        }
        Http::assertSentCount(1);
    }

    public function test_local_ai_pending_leaves_the_round_open_for_the_worker():void {
        config(['news_hourly.per_category'=>1,'news.use_local_text_ai'=>true]);
        $candidate=$this->story('nature','pending');
        $this->mock(NewsImporter::class,function($m)use($candidate){
            $m->shouldReceive('assess')->once()->withArgs(fn($a)=>$a->id===$candidate->id)
                ->andThrow(new \App\Services\LocalAiPending());
            $m->shouldNotReceive('fetchPage');
        });
        $this->photos(0);
        $this->artisan('news:hourly')->assertSuccessful();
        $this->assertFalse(json_decode(File::get($this->folder.'/state.json'),true)['finished']);
        $this->assertSame('pending',$candidate->fresh()->status);
    }

    public function test_editorial_check_rejects_causal_headlines_for_observed_associations():void {
        $article=new Article(['source_title'=>'Association between recreational video gaming and auditory spatial performance']);
        $quality=app(\App\Services\NewsEditorialQuality::class);
        $bad=['nl'=>['title'=>'Gamen verbetert het ruimtelijk gehoor'],'en'=>['title'=>'Gaming improves spatial hearing']];
        $good=['nl'=>['title'=>'Studie vindt verband tussen gamen en ruimtelijk gehoor'],'en'=>['title'=>'Study links gaming to spatial hearing']];
        $this->assertCount(2,$quality->issues($bad,$article));
        $this->assertSame([],$quality->issues($good,$article));
        $this->assertSame(['nl: gebruik banen in de schone energiesector'],$quality->issues(['nl'=>['title'=>'Duizenden schoon energiebanen']]));
        $this->assertCount(2,$quality->issues([
            'nl'=>['title'=>'Vogels delen informatie over predatie'],
            'en'=>['title'=>'Birds share information about predation'],
        ]));
        $this->assertSame([],$quality->issues([
            'nl'=>['title'=>'Vogels waarschuwen elkaar bij gevaar','body'=>['Predatie betekent dat een dier een ander dier vangt en opeet.']],
            'en'=>['title'=>'Birds warn each other of danger','body'=>['Predation means one animal catches and eats another.']],
        ]));
    }

    public function test_publisher_pool_uses_source_topics_when_plain_headlines_do_not_identify_a_category():void {
        $pool=app(\App\Services\NewsFeeds\Pool::class);
        $this->assertSame('nature',$pool->categoryForSource('govuk','400 barbel released into Thames',''));
        $this->assertSame('energy',$pool->categoryForSource('eea','A new report',''));
        $this->assertSame('media',$pool->categoryForSource('raad-voor-cultuur','Een nieuw advies',''));
        $this->assertSame('nature',$pool->categoryForSource('pbl','Wetlands revived',''));
    }

    public function test_game_discovery_includes_official_showcases_and_events_outside_the_latest_feed():void {
        $source=config('news-feeds.sources.godot-engine-news');
        $this->assertSame('https://godotengine.org/rss.xml',$source['feed']);
        Http::fake([
            'godotengine.org/blog/events/'=>Http::response('<a href="/article/godot-wild-jam-100/">Jam</a><a href="https://example.test/article/other/">Other</a>'),
            'godotengine.org/blog/showcase/'=>Http::response('<a href="/article/godot-wild-jam-100/">Jam</a><a href="/article/godot-showreel-2026/">Games</a><a href="/download/">Download</a>'),
        ]);
        $this->assertSame(['https://godotengine.org/article/godot-wild-jam-100/','https://godotengine.org/article/godot-showreel-2026/'],
            app(\App\Services\NewsFeeds\PublisherArticles::class)->discover($source));
        Http::assertSentCount(2);
    }

    public function test_govuk_discovery_filters_old_search_results_before_fetching_article_pages():void {
        $barbel='/government/news/a-christmas-stocking-with-scales-400-barbel-released-into-thames';
        Http::fake(['www.gov.uk/api/search.json*'=>function($request)use($barbel){
            parse_str(parse_url($request->url(),PHP_URL_QUERY),$query);
            $this->assertSame('from:2026-11-01',$query['filter_public_timestamp']);
            $matches=($query['filter_organisations']??null)==='environment-agency' && ($query['q']??null)==='fish released';
            return Http::response(['results'=>$matches?[['link'=>$barbel]]:[]]);
        }]);
        $this->assertSame(['https://www.gov.uk'.$barbel],app(\App\Services\NewsFeeds\PublisherArticles::class)->discover(config('news-feeds.sources.govuk')));
    }

    public function test_long_local_prompt_retries_with_a_distinct_compact_request(): void
    {
        config(['news.use_local_text_ai'=>true,'openai.enabled'=>false,'news.gemini_enabled'=>false]);
        $candidate=$this->story('nature','pending');
        $source=str_repeat("Volunteers helped to rescue animals from the river and brought them to the wildlife centre. ",70);
        $candidate->update(['source_description'=>$source,'source_attribution'=>array_replace($candidate->source_attribution,['text_hash'=>hash('sha256',$source)])]);
        $requests=[];
        $this->mock(\App\Services\LocalAi::class,function($m)use(&$requests){
            $m->shouldReceive('ask')->twice()->andReturnUsing(function($prompt,$data,$schema)use(&$requests){
                $requests[]=[$prompt,$data,$schema];
                if(count($requests)===1)throw new \App\Services\NewsServiceException(\App\Services\LocalAi::CONTEXT_LIMIT);
                throw new \App\Services\LocalAiPending();
            });
        });
        try {app(NewsImporter::class)->assess($candidate,true,'news_ready');$this->fail();}
        catch(\App\Services\LocalAiPending) {}
        $this->assertLessThan(mb_strlen($requests[0][1]['description']),mb_strlen($requests[1][1]['description']));
        $this->assertSame($requests[0][2],$requests[1][2]);
        $this->assertStringContainsString('story_country',$requests[1][0]);
        $this->assertStringContainsString('Fallback:', $requests[1][0]);
        $this->assertLessThan(24000,mb_strlen(json_encode($requests[1])));
    }

    public function test_local_news_recovers_from_a_failed_answer_and_rewrites_copied_text():void {
        config(['news.use_local_text_ai'=>true,'local-ai.enabled'=>true,'local-ai.model'=>'qwen3:8b',
            'news.gemini_enabled'=>false,'openai.enabled'=>false]);
        $candidate=$this->story('nature','pending');
        $copied='De vrijwilligers hebben samen met de buurtbewoners een nieuwe bloemrijke plek voor wilde bijen en vlinders in het stadspark gemaakt.';
        $source=str_repeat($copied."\n\n",45);
        $candidate->update(['source_description'=>$source,'source_attribution'=>array_replace($candidate->source_attribution,['text_hash'=>hash('sha256',$source)])]);
        $nl=['title'=>'Buurt maakt plek voor wilde bijen','teaser'=>'Ook vlinders krijgen er ruimte.','body'=>['In het stadspark hebben buurtbewoners en vrijwilligers een bloemenplek aangelegd. Die is bedoeld voor wilde bijen en vlinders.']];
        $en=['title'=>'Neighbours make room for wild bees','teaser'=>'The space is also for butterflies.','body'=>['Neighbours and volunteers planted a flower patch in the city park for wild bees and butterflies.']];
        $this->mock(\App\Services\LocalAi::class,function($m)use($copied,$nl,$en){
            $m->shouldReceive('ask')->once()->ordered()->andThrow(new \App\Services\NewsServiceException('Lokale AI-opdracht mislukt.'));
            $m->shouldReceive('ask')->once()->ordered()->withArgs(fn($prompt,$data)=>str_contains($prompt,'Fallback:')&&mb_strlen($data['description'])<=2800)
                ->andReturn(['decision'=>'suitable','category'=>'nature','reason'=>'Een bloemrijke plek in het park.','nl'=>$nl,'en'=>$en]);
            $m->shouldReceive('ask')->once()->ordered()->withArgs(fn($prompt,$data)=>isset($data['draft']))
                ->andReturn(['verdict'=>'ready','review_note'=>'','nl'=>array_replace($nl,['body'=>[$copied]]),'en'=>$en]);
            $m->shouldReceive('askOnLaptop')->once()->ordered()->withArgs(fn($prompt,$data)=>$data['target_language']==='nl')
                ->andThrow(new \App\Services\NewsServiceException(\App\Services\LocalAi::CONTEXT_LIMIT));
            $m->shouldReceive('ask')->once()->ordered()->withArgs(fn($prompt,$data)=>!isset($data['draft'])&&mb_strlen($data['source']['description'])<=3500)
                ->andReturn(['verdict'=>'ready','review_note'=>'','nl'=>$nl,'en'=>$en]);
            $m->shouldReceive('ask')->once()->ordered()->withArgs(fn($prompt,$data)=>isset($data['candidate']))
                ->andReturn(['facts_supported'=>true,'same_facts_in_both_languages'=>true,'natural_language'=>true,'reason'=>'']);
        });
        app(NewsImporter::class)->assess($candidate,true,'news_ready');
        $this->assertSame('news_ready',$candidate->fresh()->status);
        $this->assertSame($nl,$candidate->fresh()->nl);
    }

    public function test_short_game_story_can_gain_a_sourced_detail_only_after_bilingual_audit(): void
    {
        config(['news.use_local_text_ai'=>true,'local-ai.enabled'=>true,'local-ai.news_repair'=>false,
            'openai.enabled'=>false,'news.gemini_enabled'=>false]);
        foreach ([true,false] as $supported) {
            $article=$this->story('games','pending');
            $source='Tijdens een spelletjesweekend in Utrecht werken teams aan een nieuw spel. Iedere groep krijgt twee dagen om het spel te maken en te laten zien.';
            $article->update(['source_title'=>'Samen games maken','source_description'=>$source,
                'source_attribution'=>array_replace($article->source_attribution,['text_hash'=>hash('sha256',$source)])]);
            $nl=['title'=>'Samen een spel bedenken','teaser'=>'Teams komen naar Utrecht.','body'=>['In Utrecht bedenken spelers dit weekend samen een game.']];
            $en=['title'=>'Designing a game together','teaser'=>'Teams meet in Utrecht.','body'=>['Players in Utrecht are making a game together this weekend.']];
            $this->mock(\App\Services\LocalAi::class,function($m)use($nl,$en,$supported,$source){
                $m->shouldReceive('ask')->once()->ordered()->withArgs(fn($prompt)=>str_contains($prompt,'playable demos'))
                    ->andReturn(['decision'=>'suitable','category'=>'games','reason'=>'Samen spelen','nl'=>$nl,'en'=>$en]);
                $nl['body'][]=$supported?'Na twee dagen toont ieder team zijn spel.':'De winnaars krijgen een reis naar Japan.';
                $en['body'][]=$supported?'Each team shows its game after two days.':'The winners get a trip to Japan.';
                $nl['headings']=['','De uitdaging'];$en['headings']=['','The challenge'];
                $m->shouldReceive('ask')->once()->ordered()->withArgs(fn($prompt,$data)=>
                    str_contains($prompt,'one additional fun fact') && str_contains($prompt,'keep one paragraph') && $data['source']['description']===$source)
                    ->andReturn(['verdict'=>'ready','review_note'=>'','nl'=>$nl,'en'=>$en]);
                $m->shouldReceive('ask')->once()->ordered()->withArgs(fn($prompt,$data)=>
                    $data['candidate']['nl']===$nl && $data['candidate']['en']===$en && $data['source']['description']===$source)
                    ->andReturn(['facts_supported'=>$supported,'same_facts_in_both_languages'=>true,'natural_language'=>true,'reason'=>$supported?'':'De reis staat niet in de bron.']);
            });
            app(NewsImporter::class)->assess($article,true,'news_ready');
            $this->assertSame($supported?'news_ready':'error',$article->fresh()->status);
        }
    }

    public function test_news_audit_uses_larger_model_when_the_first_check_fails_technically(): void
    {
        config(['local-ai.enabled'=>true, 'local-ai.news_repair'=>true, 'local-ai.model'=>'qwen3:8b',
            'news.gemini_enabled'=>false, 'openai.enabled'=>false]);
        cache()->put('local-ai-news-repair-worker', true, 900);
        $article = $this->story('nature', 'pending');
        $text = ['nl'=>['title'=>'Ruimte voor wilde bijen'], 'en'=>['title'=>'Room for wild bees']];
        $this->mock(\App\Services\LocalAi::class, function ($mock) use ($text) {
            $mock->shouldReceive('ask')->once()->ordered()
                ->andThrow(new \App\Services\NewsServiceException('Lokale AI-opdracht mislukt.'));
            $mock->shouldReceive('askOnLaptop')->once()->ordered()->withArgs(fn ($prompt, $data, $schema, $image, $kind) =>
                $kind === 'news_repair' && $data['candidate'] === $text
            )->andReturn(['facts_supported'=>false, 'same_facts_in_both_languages'=>true,
                'natural_language'=>true, 'reason'=>'De bron noemt geen bijen.']);
        });
        $this->assertSame(
            ['Eindcontrole: feiten onvoldoende onderbouwd door de bron — De bron noemt geen bijen.'],
            app(\App\Services\NewsTextAudit::class)->issues($article, $text),
        );
    }

    public function test_legacy_approved_article_recovers_discarded_versions_and_publishes(): void
    {
        config(['news.use_local_text_ai'=>true, 'openai.enabled'=>false, 'news.gemini_enabled'=>false]);
        $article = $this->story('nature', 'pending');
        $approvedAt = now()->subDay()->utc()->toDateTimeString();
        $article->update(['status'=>'error','reason'=>NewsImporter::TEXT_REPAIR_PREFIX.'Time-out',
            'news_first_approved_at'=>$approvedAt,'news_first_approved_category'=>'nature','nl'=>null,'en'=>null]);
        $nl = ['title'=>'Ruimte voor wilde bijen', 'teaser'=>'Buren helpen wilde bijen.',
            'body'=>['Vrijwilligers planten bloemen in het park.']];
        $en = ['title'=>'Room for wild bees', 'teaser'=>'Neighbours help wild bees.',
            'body'=>['Volunteers are planting flowers in the park.']];
        $this->mock(\App\Services\LocalAi::class, function ($mock) use ($nl, $en) {
            $mock->shouldReceive('ask')->once()->ordered()->withArgs(fn ($prompt, $data, $schema) =>
                $schema['required'] === ['nl', 'en'] && $data['existing_version'] === []
            )->andReturn(['nl'=>$nl, 'en'=>$en]);
            $mock->shouldReceive('ask')->once()->ordered()->andReturn(['verdict'=>'ready', 'review_note'=>'', 'nl'=>$nl, 'en'=>$en]);
            $mock->shouldReceive('ask')->once()->ordered()->withArgs(fn ($prompt, $data) =>
                $data['candidate'] === ['nl'=>$nl, 'en'=>$en]
            )->andReturn(['facts_supported'=>true, 'same_facts_in_both_languages'=>true, 'natural_language'=>true, 'reason'=>'']);
        });

        app(NewsImporter::class)->assess($article->fresh(), true, 'news_ready');
        $this->assertSame('news_ready', $article->fresh()->status);
        $this->assertEquals($approvedAt, $article->fresh()->news_first_approved_at);
        $this->assertSame(
            ['nature'=>1],
            app(\App\Services\NewsProductionLog::class)->suitableByCategory('2026-11-30')
        );
        $this->assertSame([], app(\App\Services\NewsProductionLog::class)->suitableByCategory('2026-12-01'));

        config(['news_stock.enabled'=>true]);
        $this->mock(ArticlePhotoFinder::class, fn ($mock) => $mock->shouldReceive('current')->andReturn(true));
        $this->artisan('news:publish-stock', ['--category'=>'nature'])->assertSuccessful();
        $this->assertDatabaseHas('news_publication_slots', ['article_id'=>$article->id, 'category'=>'nature']);
        $this->assertTrue(Article::visible()->whereKey($article->id)->exists());
    }

    public function test_incomplete_approved_draft_regenerates_only_the_missing_language(): void
    {
        config(['news.use_local_text_ai'=>true, 'openai.enabled'=>false, 'news.gemini_enabled'=>false]);
        $article = $this->story('nature', 'pending');
        $nl = ['title'=>'Ruimte voor wilde bijen', 'teaser'=>'Buren helpen wilde bijen.',
            'body'=>['Vrijwilligers planten bloemen in het park.']];
        $en = ['title'=>'Room for wild bees', 'teaser'=>'Neighbours help wild bees.',
            'body'=>['Volunteers are planting flowers in the park.']];
        $this->mock(\App\Services\LocalAi::class, function ($mock) use ($nl, $en) {
            $mock->shouldReceive('ask')->once()->ordered()->andReturn([
                'decision'=>'suitable', 'category'=>'nature', 'reason'=>'Een buurtinitiatief', 'nl'=>$nl,
            ]);
            $mock->shouldReceive('ask')->once()->ordered()->withArgs(fn ($prompt, $data, $schema) =>
                $schema['required'] === ['en'] && $data['existing_version'] === ['nl'=>$nl]
            )->andThrow(new \App\Services\LocalAiPending());
            $mock->shouldReceive('ask')->once()->ordered()->withArgs(fn ($prompt, $data, $schema) =>
                $schema['required'] === ['en'] && $data['existing_version'] === ['nl'=>$nl]
            )->andReturn(['en'=>$en]);
            $mock->shouldReceive('ask')->once()->ordered()->andReturn(['verdict'=>'ready', 'review_note'=>'', 'nl'=>$nl, 'en'=>$en]);
            $mock->shouldReceive('ask')->once()->ordered()->withArgs(fn ($prompt, $data) =>
                $data['candidate'] === ['nl'=>$nl, 'en'=>$en]
            )->andReturn(['facts_supported'=>true, 'same_facts_in_both_languages'=>true, 'natural_language'=>true, 'reason'=>'']);
        });

        try {
            app(NewsImporter::class)->assess($article, true, 'news_ready');
            $this->fail('De Engelse versie hoort nog in de wachtrij te staan.');
        } catch (\App\Services\LocalAiPending) {
            $this->assertNotNull($article->fresh()->news_first_approved_at);
        }
        app(NewsImporter::class)->assess($article->fresh(), true, 'news_ready');
        $this->assertSame('news_ready', $article->fresh()->status);
        $this->assertSame($nl, $article->fresh()->nl);
        $this->assertSame($en, $article->fresh()->en);
    }

    public function test_larger_model_finishes_only_the_language_the_first_model_missed(): void
    {
        config(['news.use_local_text_ai'=>true, 'openai.enabled'=>false, 'news.gemini_enabled'=>false,
            'local-ai.enabled'=>true, 'local-ai.news_repair'=>true, 'local-ai.model'=>'qwen3:8b']);
        Cache::put('local-ai-news-repair-worker', true, 900);
        $article = $this->story('nature', 'pending');
        $nl = ['title'=>'Ruimte voor wilde bijen', 'teaser'=>'Buren helpen wilde bijen.',
            'body'=>['Vrijwilligers planten bloemen in het park.']];
        $en = ['title'=>'Room for wild bees', 'teaser'=>'Neighbours help wild bees.',
            'body'=>['Volunteers are planting flowers in the park.']];
        $this->mock(\App\Services\LocalAi::class, function ($mock) use ($nl, $en) {
            $mock->shouldReceive('ask')->once()->ordered()->andReturn([
                'decision'=>'suitable', 'category'=>'nature', 'reason'=>'Een buurtinitiatief',
            ]);
            $mock->shouldReceive('ask')->once()->ordered()->withArgs(fn ($prompt, $data, $schema) =>
                $schema['required'] === ['nl', 'en']
            )->andReturn(['nl'=>$nl, 'en'=>['title'=>'Incomplete']]);
            $mock->shouldReceive('askOnLaptop')->once()->ordered()->withArgs(fn ($prompt, $data, $schema, $image, $kind) =>
                $kind === 'news_repair' && $schema['required'] === ['en'] && $data['existing_version'] === ['nl'=>$nl]
            )->andReturn(['en'=>$en]);
            $mock->shouldReceive('ask')->once()->ordered()->andReturn([
                'verdict'=>'ready', 'review_note'=>'', 'nl'=>$nl, 'en'=>$en,
            ]);
            $mock->shouldReceive('ask')->once()->ordered()->withArgs(fn ($prompt, $data) =>
                $data['candidate'] === ['nl'=>$nl, 'en'=>$en]
            )->andReturn(['facts_supported'=>true, 'same_facts_in_both_languages'=>true, 'natural_language'=>true, 'reason'=>'']);
        });

        app(NewsImporter::class)->assess($article, true, 'news_ready');
        $article->refresh();
        $this->assertSame('news_ready', $article->status);
        $this->assertSame($nl, $article->nl);
        $this->assertSame($en, $article->en);
    }

    public function test_pending_audit_resumes_the_same_edited_text_after_cache_flush(): void
    {
        $this->exercisePendingAudit(true);
    }

    public function test_pending_audit_without_checkpoint_column_resumes_using_encrypted_cache(): void
    {
        $this->assertSame('sqlite',config('database.default'));
        \Illuminate\Support\Facades\Schema::table('articles',fn($t)=>$t->dropColumn('news_text_checkpoint'));
        $this->exercisePendingAudit(false);
    }

    private function exercisePendingAudit(bool $persistent): void
    {
        config(['news.use_local_text_ai'=>true, 'openai.enabled'=>false, 'news.gemini_enabled'=>false]);
        $article = $this->story('nature', 'pending');
        $nl = ['title'=>'Ruimte voor wilde bijen', 'teaser'=>'Buren helpen wilde bijen.',
            'body'=>['Vrijwilligers planten bloemen in het park.']];
        $en = ['title'=>'Room for wild bees', 'teaser'=>'Neighbours help wild bees.',
            'body'=>['Volunteers are planting flowers in the park.']];
        $initialNl = array_replace($nl, ['title'=>'Buren planten bloemen']);
        $this->mock(\App\Services\LocalAi::class, function ($mock) use ($initialNl, $nl, $en) {
            $mock->shouldReceive('ask')->once()->ordered()->andReturn([
                'decision'=>'suitable', 'category'=>'nature', 'reason'=>'Een buurtinitiatief', 'nl'=>$initialNl, 'en'=>$en,
            ]);
            $mock->shouldReceive('ask')->once()->ordered()->andReturn(['verdict'=>'ready', 'review_note'=>'', 'nl'=>$nl, 'en'=>$en]);
            $check = fn ($prompt, $data) => $data['candidate'] === ['nl'=>$nl, 'en'=>$en];
            $mock->shouldReceive('ask')->once()->ordered()->withArgs($check)->andThrow(new \App\Services\LocalAiPending());
            $mock->shouldReceive('ask')->once()->ordered()->withArgs($check)
                ->andReturn(['facts_supported'=>true, 'same_facts_in_both_languages'=>true, 'natural_language'=>true, 'reason'=>'']);
        });

        try {
            app(NewsImporter::class)->assess($article, true, 'news_ready');
            $this->fail('De eindcontrole hoort nog te wachten.');
        } catch (\App\Services\LocalAiPending) {
            $this->assertNotNull($article->fresh()->news_first_approved_at);
        }
        $stored = $article->fresh();
        if ($persistent) {
            $this->assertSame($nl, $stored->news_text_checkpoint['audit']['nl']);
            $this->assertArrayNotHasKey('news_text_checkpoint', $stored->toArray());
            \Illuminate\Support\Facades\Cache::flush();
        } else {
            $alerts=app(\App\Services\PipelineStatus::class)->snapshot(true)['alerts'];
            $this->assertStringContainsString('tussenteksten',implode(' ',$alerts));
        }
        app(NewsImporter::class)->assess($article->fresh(), true, 'news_ready');
        $this->assertSame('news_ready', $article->fresh()->status);
        $this->assertNull($article->fresh()->news_text_checkpoint);
        $this->assertSame($nl, $article->fresh()->nl);
    }

    public function test_news_resumes_saved_draft_and_audits_it_after_editor_failure(): void
    {
        config(['news.use_local_text_ai'=>true, 'openai.enabled'=>false, 'news.gemini_enabled'=>false]);
        $article = $this->story('nature', 'pending');
        $nl = ['title'=>'Ruimte voor wilde bijen', 'teaser'=>'Buren helpen wilde bijen.',
            'body'=>['Vrijwilligers planten bloemen in het park.']];
        $en = ['title'=>'Room for wild bees', 'teaser'=>'Neighbours help wild bees.',
            'body'=>['Volunteers are planting flowers in the park.']];
        $this->mock(\App\Services\LocalAi::class, function ($mock) use ($nl, $en) {
            $mock->shouldReceive('ask')->once()->ordered()->andReturn([
                'decision'=>'suitable', 'category'=>'nature', 'reason'=>'Een buurtinitiatief', 'nl'=>$nl, 'en'=>$en,
            ]);
            $mock->shouldReceive('ask')->once()->ordered()->andThrow(new \App\Services\LocalAiPending());
            $mock->shouldReceive('ask')->once()->ordered()->andThrow(new \App\Services\NewsServiceException('Geen bruikbaar antwoord van de eindredactie.'));
            $mock->shouldReceive('ask')->once()->ordered()->withArgs(fn ($prompt, $data) =>
                $data['candidate'] === ['nl'=>$nl, 'en'=>$en]
            )->andReturn(['facts_supported'=>true, 'same_facts_in_both_languages'=>true, 'natural_language'=>true, 'reason'=>'']);
        });

        try {
            app(NewsImporter::class)->assess($article, true, 'news_ready');
            $this->fail('De eindredactie hoort nog te wachten.');
        } catch (\App\Services\LocalAiPending) {
            $this->assertNotNull($article->fresh()->news_first_approved_at);
        }
        app(NewsImporter::class)->assess($article->fresh(), true, 'news_ready');
        $this->assertSame('news_ready', $article->fresh()->status);
        $this->assertSame($nl, $article->fresh()->nl);
    }

    public function test_local_second_opinion_reconsiders_rejection_before_editing_and_audit(): void
    {
        config(['news.use_local_text_ai'=>true,'local-ai.enabled'=>true,'local-ai.news_repair'=>true,
            'local-ai.model'=>'qwen3:8b','openai.enabled'=>false,'news.gemini_enabled'=>false]);
        cache()->put('local-ai-news-repair-worker',true,900);
        $nl=['title'=>'Samen aan tafel','teaser'=>'Buren gaan samen koken.','body'=>['Buurtbewoners willen nieuwe mensen leren kennen tijdens een gezamenlijke maaltijd.']];
        $en=['title'=>'Sharing a meal','teaser'=>'Neighbours plan to cook together.','body'=>['Residents hope to meet new people over a shared meal.']];
        foreach (['suitable','rejected','insufficient','pending'] as $decision) {
            $article=$this->story('people','pending');
            $this->mock(NewsDuplicates::class,fn($m)=>$m->shouldReceive('hideIfDuplicate')->andReturn(false));
            $this->mock(\App\Services\LocalAi::class,function($m)use($article,$nl,$en,$decision){
                $m->shouldReceive('ask')->once()->ordered()->withArgs(fn($prompt)=>str_contains($prompt,'one short paragraph per language is enough'))
                    ->andReturn(['decision'=>'rejected','category'=>'people','reason'=>'Geen uitkomst']);
                $second=$m->shouldReceive('askOnLaptop')->once()->ordered()->withArgs(fn($prompt,$data,$schema,$image,$kind,$id)=>
                    $kind==='news_repair' && $id===$article->id && isset($schema['properties']['decision'])
                    && str_contains($prompt,'specific missing fact in Dutch') && str_contains($prompt,'one short paragraph per language is enough')
                    && $data['title']===$article->source_title && !isset($data['prior_review']));
                if ($decision==='pending') {
                    $second->andThrow(new \App\Services\LocalAiPending(123));
                    return;
                }
                $second->andReturn(['decision'=>$decision,'category'=>'people','reason'=>'Tweede oordeel','nl'=>$nl,'en'=>$en]);
                if ($decision==='suitable') {
                    $m->shouldReceive('ask')->once()->ordered()->andReturn(['verdict'=>'ready','review_note'=>'','nl'=>$nl,'en'=>$en]);
                    $m->shouldReceive('ask')->once()->ordered()->withArgs(fn($prompt,$data)=>isset($data['candidate'],$data['source']))
                        ->andReturn(['facts_supported'=>true,'same_facts_in_both_languages'=>true,'natural_language'=>true,'reason'=>'']);
                }
            });
            try {
                app(NewsImporter::class)->assess($article,true,'news_ready');
                $this->assertNotSame('pending',$decision);
            } catch (\App\Services\LocalAiPending $e) {
                $this->assertSame('pending',$decision);
                $this->assertSame(0,$article->fresh()->attempts);
            }
            $this->assertSame($decision==='suitable'?'news_ready':$decision,$article->fresh()->status);
        }
    }

    public function test_footnote_repair_changes_only_missing_anchors_and_requires_an_audit(): void
    {
        config(['news.use_local_text_ai'=>true,'local-ai.enabled'=>true,'local-ai.news_repair'=>true,
            'local-ai.model'=>'qwen3:8b','openai.enabled'=>false,'news.gemini_enabled'=>false]);
        \Illuminate\Support\Facades\Cache::put('local-ai-news-repair-worker',true,900);
        $nl=['title'=>'Bloemen voor wilde bijen','teaser'=>'Ook vlinders krijgen er ruimte.',
            'body'=>['Inheemse bloemen bieden nectar aan wilde bijen.'],'headings'=>[''],
            'explanations'=>[['term'=>'nectar','explanation'=>'Zoete vloeistof uit bloemen.'],
                ['term'=>'inheems','explanation'=>'Deze bloemen komen hier van nature voor.']]];
        $en=['title'=>'Flowers for wild bees','teaser'=>'Room for butterflies too.',
            'body'=>['Native flowers offer nectar to wild bees.'],'headings'=>['']];
        foreach (['Inheemse bloemen','niet aanwezig','nectar'] as $term) {
            $article=$this->story('nature','pending');
            $this->mock(NewsDuplicates::class,fn($m)=>$m->shouldReceive('hideIfDuplicate')->andReturn(false));
            $this->mock(\App\Services\LocalAi::class,function($m)use($nl,$en,$term){
                $m->shouldReceive('ask')->once()->ordered()->andReturn(['decision'=>'suitable','category'=>'nature','reason'=>'Bloemen','nl'=>$nl,'en'=>$en]);
                $edit=['verdict'=>'ready','review_note'=>'','nl'=>$nl,'en'=>$en];
                $m->shouldReceive('ask')->once()->ordered()->andReturn($edit);
                if ($term!=='Inheemse bloemen') {
                    $m->shouldReceive('askOnLaptop')->once()->ordered()->withArgs(fn($prompt,$data,$schema)=>
                        $schema['required']===['nl0','nl1'])->andReturn(['nl0'=>'wilde bijen','nl1'=>$term]);
                    $m->shouldReceive('ask')->once()->ordered()->andReturn($edit);
                    $m->shouldReceive('askOnLaptop')->once()->ordered()->andReturn($edit);
                }
                $m->shouldReceive('askOnLaptop')->once()->ordered()->withArgs(fn($prompt,$data,$schema,$image,$kind)=>
                    $kind==='news_repair' && $schema['required']===['nl0','nl1'] && isset($data['prior_review']))
                    ->andReturn(['nl0'=>'wilde bijen','nl1'=>$term]);
                if ($term==='Inheemse bloemen') {
                    $nl['explanations'][1]['term']=$term;
                    $m->shouldReceive('ask')->once()->ordered()->withArgs(fn($prompt,$data)=>$data['candidate']===['nl'=>$nl,'en'=>$en])
                        ->andReturn(['facts_supported'=>true,'same_facts_in_both_languages'=>true,'natural_language'=>true,'reason'=>'']);
                }
            });
            app(NewsImporter::class)->assess($article,true,'news_ready');
            $this->assertSame($term==='Inheemse bloemen'?'news_ready':'error',$article->fresh()->status);
        }
    }

    public function test_both_game_notes_are_added_without_rewriting_the_story_and_checked_again(): void
    {
        config(['news.use_local_text_ai'=>true,'local-ai.enabled'=>true,'local-ai.news_repair'=>true,
            'local-ai.model'=>'qwen3:8b','openai.enabled'=>false,'news.gemini_enabled'=>false]);
        cache()->put('local-ai-news-repair-worker',true,900);
        $article=$this->story('games','pending');
        $source='Godot Wild Jam is a monthly event for game developers. Participants create a game together in a limited time and share it with others.';
        $article->update(['source_title'=>'Godot Wild Jam','source_description'=>$source,
            'source_attribution'=>array_replace($article->source_attribution,['text_hash'=>hash('sha256',$source)])]);
        $nl=['title'=>'Samen een game maken','teaser'=>'Spelmakers werken tegen de klok.','body'=>['Bij de Godot Wild Jam maken deelnemers in korte tijd samen een spel.']];
        $en=['title'=>'Making games together','teaser'=>'Game makers race the clock.','body'=>['Teams have a short time to make a game at the Godot Wild Jam.'],
            'explanations'=>[['term'=>'Godot Wild Jam','explanation'=>'A monthly event for game makers.']]];
        unset($en['explanations']); $translation='Een maandelijkse bijeenkomst voor spelmakers.';
        $this->mock(\App\Services\LocalAi::class,function($m)use($nl,$en,$translation){
            $m->shouldReceive('ask')->once()->ordered()->andReturn(['decision'=>'suitable','category'=>'games','reason'=>'Samen spelen','nl'=>$nl,'en'=>$en]);
            $m->shouldReceive('ask')->once()->ordered()->andReturn(['verdict'=>'ready','review_note'=>'','nl'=>$nl,'en'=>$en]);
            $m->shouldReceive('ask')->once()->ordered()->andReturn(['facts_supported'=>true,'same_facts_in_both_languages'=>true,
                'natural_language'=>false,'reason'=>'"Godot Wild Jam" is in beide talen niet uitgelegd.']);
            $m->shouldReceive('askOnLaptop')->once()->ordered()->withArgs(fn($prompt,$data,$schema,$image,$kind)=>
                $kind==='news_repair' && $data['term']==='Godot Wild Jam')
                ->andReturn(['nl'=>$translation,'en'=>'A monthly event for game makers.']);
            $m->shouldReceive('ask')->once()->ordered()->withArgs(fn($prompt,$data)=>
                $data['candidate']['en']['explanations'][0]['term']==='Godot Wild Jam' && $data['candidate']['nl']['body']===$nl['body']
                && $data['candidate']['nl']['explanations'][0]['explanation']===$translation)
                ->andReturn(['facts_supported'=>true,'same_facts_in_both_languages'=>true,'natural_language'=>true,'reason'=>'']);
        });
        app(NewsImporter::class)->assess($article,true,'news_ready');
        $this->assertSame('news_ready',$article->fresh()->status);
        $shown=\App\Support\StorySeo::readerText($article->fresh()->nl);
        $this->assertStringContainsString('Godot Wild Jam*',$shown['body'][0]);
        $this->assertSame($translation,$shown['explanations'][0]['explanation']);
    }

    public function test_game_jam_definition_is_added_without_a_model_rewrite(): void
    {
        config(['news.use_local_text_ai'=>true,'local-ai.enabled'=>true,'local-ai.news_repair'=>true,
            'local-ai.model'=>'qwen3:8b','openai.enabled'=>false,'news.gemini_enabled'=>false]);
        cache()->put('local-ai-news-repair-worker',true,900);
        $article=$this->story('games','pending');
        $source='Game Jam is a monthly event for game developers. Participants create a game together in a limited time and share it with others.';
        $article->update(['source_title'=>'Game Jam','source_description'=>$source,
            'source_attribution'=>array_replace($article->source_attribution,['text_hash'=>hash('sha256',$source)])]);
        $nl=['title'=>'Samen een game maken','teaser'=>'Spelmakers werken tegen de klok.','body'=>['Bij de Game Jam maken deelnemers in korte tijd samen een spel.']];
        $en=['title'=>'Making games together','teaser'=>'Game makers race the clock.','body'=>['Teams have a short time to make a game at the Game Jam.'],
            'explanations'=>[['term'=>'Game Jam','explanation'=>'A monthly event for game makers.']]];
        unset($en['explanations']); $translation='Een kort evenement waarbij deelnemers een spel maken.';
        $this->mock(\App\Services\LocalAi::class,function($m)use($nl,$en,$translation){
            $m->shouldReceive('ask')->once()->ordered()->andReturn(['decision'=>'suitable','category'=>'games','reason'=>'Samen spelen','nl'=>$nl,'en'=>$en]);
            $m->shouldReceive('ask')->once()->ordered()->andReturn(['verdict'=>'ready','review_note'=>'','nl'=>$nl,'en'=>$en]);
            $m->shouldReceive('ask')->once()->ordered()->andReturn(['facts_supported'=>true,'same_facts_in_both_languages'=>true,
                'natural_language'=>false,'reason'=>'"Game Jam" is in beide talen niet uitgelegd.']);
            $m->shouldReceive('ask')->once()->ordered()->withArgs(fn($prompt,$data)=>
                $data['candidate']['en']['explanations'][0]['term']==='Game Jam' && $data['candidate']['nl']['body']===$nl['body']
                && $data['candidate']['nl']['explanations'][0]['explanation']===$translation)
                ->andReturn(['facts_supported'=>true,'same_facts_in_both_languages'=>true,'natural_language'=>true,'reason'=>'']);
        });
        app(NewsImporter::class)->assess($article,true,'news_ready');
        $this->assertSame('news_ready',$article->fresh()->status);
        $shown=\App\Support\StorySeo::readerText($article->fresh()->nl);
        $this->assertStringContainsString('Game Jam*',$shown['body'][0]);
        $this->assertSame($translation,$shown['explanations'][0]['explanation']);
    }

    public function test_missing_game_note_is_translated_without_rewriting_the_story_and_checked_again(): void
    {
        config(['news.use_local_text_ai'=>true,'local-ai.enabled'=>true,'local-ai.news_repair'=>true,
            'local-ai.model'=>'qwen3:8b','openai.enabled'=>false,'news.gemini_enabled'=>false]);
        cache()->put('local-ai-news-repair-worker',true,900);
        $article=$this->story('games','pending');
        $source='Godot Wild Jam is a monthly event for game developers. Participants create a game together in a limited time and share it with others.';
        $article->update(['source_title'=>'Godot Wild Jam','source_description'=>$source,
            'source_attribution'=>array_replace($article->source_attribution,['text_hash'=>hash('sha256',$source)])]);
        $nl=['title'=>'Samen een game maken','teaser'=>'Spelmakers werken tegen de klok.','body'=>['Bij de Godot Wild Jam maken deelnemers in korte tijd samen een spel.']];
        $en=['title'=>'Making games together','teaser'=>'Game makers race the clock.','body'=>['Teams have a short time to make a game at the Godot Wild Jam.'],
            'explanations'=>[['term'=>'Godot Wild Jam','explanation'=>'A monthly event for game makers.']]];
        $translation='Een maandelijkse bijeenkomst voor spelmakers.';
        $this->mock(\App\Services\LocalAi::class,function($m)use($nl,$en,$translation){
            $m->shouldReceive('ask')->once()->ordered()->andReturn(['decision'=>'suitable','category'=>'games','reason'=>'Samen spelen','nl'=>$nl,'en'=>$en]);
            $m->shouldReceive('ask')->once()->ordered()->andReturn(['verdict'=>'ready','review_note'=>'','nl'=>$nl,'en'=>$en]);
            $m->shouldReceive('ask')->once()->ordered()->andReturn(['facts_supported'=>true,'same_facts_in_both_languages'=>true,
                'natural_language'=>false,'reason'=>'Godot Wild Jam is in het Nederlands niet uitgelegd.']);
            $m->shouldReceive('askOnLaptop')->once()->ordered()->withArgs(fn($prompt,$data,$schema,$image,$kind)=>
                $kind==='news_repair' && $data['target']==='nl' && $data['note']===$en['explanations'][0])
                ->andReturn(['translation'=>$translation]);
            $m->shouldReceive('ask')->once()->ordered()->withArgs(fn($prompt,$data)=>
                $data['candidate']['en']===$en && $data['candidate']['nl']['body']===$nl['body']
                && $data['candidate']['nl']['explanations'][0]['explanation']===$translation)
                ->andReturn(['facts_supported'=>true,'same_facts_in_both_languages'=>true,'natural_language'=>true,'reason'=>'']);
        });
        app(NewsImporter::class)->assess($article,true,'news_ready');
        $this->assertSame('news_ready',$article->fresh()->status);
        $shown=\App\Support\StorySeo::readerText($article->fresh()->nl);
        $this->assertStringContainsString('Godot Wild Jam*',$shown['body'][0]);
        $this->assertSame($translation,$shown['explanations'][0]['explanation']);
    }

    public function test_intro_repair_preserves_paragraphs_and_requires_a_new_audit(): void
    {
        config(['news.use_local_text_ai'=>true,'local-ai.enabled'=>true,'local-ai.news_repair'=>true,
            'local-ai.model'=>'qwen3:8b','openai.enabled'=>false,'news.gemini_enabled'=>false]);
        \Illuminate\Support\Facades\Cache::put('local-ai-news-repair-worker',true,900);
        $nl=['title'=>'Flora in het park','teaser'=>'Buren starten Flora.',
            'body'=>['Wilde bijen krijgen meer ruimte in het park.','Buren planten er samen bloemen.'],'headings'=>['','Samen aan de slag']];
        $en=['title'=>'Flora in the park','teaser'=>'Neighbours start Flora.',
            'body'=>['Wild bees get more space in the park.','Neighbours plant flowers together.'],'headings'=>['','Working together']];
        $this->mock(NewsDuplicates::class,fn($m)=>$m->shouldReceive('hideIfDuplicate')->andReturn(false));
        foreach ([true,false] as $pass) {
            $article=$this->story('nature','pending');
            $this->mock(\App\Services\LocalAi::class,function($m)use($nl,$en,$pass){
                $audit=['facts_supported'=>true,'same_facts_in_both_languages'=>true,'natural_language'=>false,'reason'=>'De titel en teaser leggen Flora niet uit.'];
                $m->shouldReceive('ask')->once()->ordered()->andReturn(['decision'=>'suitable','category'=>'nature','reason'=>'Een bloemrijke plek.','nl'=>$nl,'en'=>$en]);
                $m->shouldReceive('ask')->once()->ordered()->andReturn(['verdict'=>'ready','review_note'=>'','nl'=>$nl,'en'=>$en]);
                $m->shouldReceive('ask')->once()->ordered()->andReturn($audit);
                $m->shouldReceive('askOnLaptop')->once()->ordered()->withArgs(fn($prompt,$data,$schema,$image,$kind)=>
                    $kind==='news_repair' && $schema['required']===['nl_title','nl_teaser','en_title','en_teaser']
                    && str_contains($data['prior_review'][0],$audit['reason']))
                    ->andReturn(['nl_title'=>'Bloemen voor bijen','nl_teaser'=>'Buren planten bloemen in het park.',
                        'en_title'=>'Flowers for bees','en_teaser'=>'Neighbours plant flowers in the park.']);
                $m->shouldReceive('ask')->once()->ordered()->withArgs(fn($prompt,$data)=>
                    $data['candidate']['nl']['body']===$nl['body'] && $data['candidate']['en']['body']===$en['body']
                    && $data['candidate']['nl']['title']==='Bloemen voor bijen')
                    ->andReturn(array_replace($audit,['natural_language'=>$pass,'reason'=>$pass?'':$audit['reason']]));
            });
            app(NewsImporter::class)->assess($article,true,'news_ready');
            $this->assertSame($pass?'news_ready':'error',$article->fresh()->status);
            if (!$pass) $this->assertStringContainsString('Qwen 14B-intro:', $article->fresh()->reason);
        }
    }

    public function test_heading_only_repair_keeps_body_and_requires_source_audit(): void
    {
        config(['news.use_local_text_ai'=>true,'local-ai.enabled'=>true,'local-ai.news_repair'=>true,
            'local-ai.model'=>'qwen3:8b','openai.enabled'=>false,'news.gemini_enabled'=>false]);
        \Illuminate\Support\Facades\Cache::put('local-ai-news-repair-worker',true,900);
        $nl=['title'=>'Bloemen voor wilde bijen','teaser'=>'Ook vlinders krijgen er ruimte.',
            'body'=>['Wilde bijen krijgen meer ruimte in het park.','Buren planten er samen bloemen.'],'headings'=>['','']];
        $en=['title'=>'Flowers for wild bees','teaser'=>'More room for butterflies too.',
            'body'=>['Wild bees get more space in the park.','Neighbours plant flowers together.'],'headings'=>['','Working together']];
        foreach (['Samen aan de slag','Buren planten'] as $heading) {
            $article=$this->story('nature','pending');
            $this->mock(NewsDuplicates::class,fn($m)=>$m->shouldReceive('hideIfDuplicate')->andReturn(false));
            $this->mock(\App\Services\LocalAi::class,function($m)use($nl,$en,$heading){
                $m->shouldReceive('ask')->once()->ordered()->andReturn(['decision'=>'suitable','category'=>'nature','reason'=>'Een bloemrijke plek.','nl'=>$nl,'en'=>$en]);
                $edit=['verdict'=>'ready','review_note'=>'','nl'=>$nl,'en'=>$en];
                $m->shouldReceive('ask')->twice()->ordered()->andReturn($edit);
                $m->shouldReceive('askOnLaptop')->once()->ordered()->andReturn($edit);
                $m->shouldReceive('askOnLaptop')->once()->ordered()->withArgs(fn($prompt,$data,$schema,$image,$kind)=>
                    $kind==='news_repair' && $schema['required']===['nl'] && $data['draft']['nl']['second_paragraph']===$nl['body'][1])
                    ->andReturn(['nl'=>$heading]);
                if ($heading==='Samen aan de slag') $m->shouldReceive('ask')->once()->ordered()->withArgs(fn($prompt,$data)=>
                    $data['candidate']['nl']['body']===$nl['body'] && $data['candidate']['en']===$en && $data['candidate']['nl']['headings'][1]===$heading)
                    ->andReturn(['facts_supported'=>true,'same_facts_in_both_languages'=>true,'natural_language'=>true,'reason'=>'']);
            });
            app(NewsImporter::class)->assess($article,true,'news_ready');
            $this->assertSame($heading==='Samen aan de slag'?'news_ready':'error',$article->fresh()->status);
        }
    }

    public function test_single_language_copy_is_retranslated_and_still_requires_the_original_source_audit(): void
    {
        config(['news.use_local_text_ai'=>true,'local-ai.enabled'=>true,'local-ai.news_repair'=>true,
            'local-ai.model'=>'qwen3:8b','openai.enabled'=>false,'news.gemini_enabled'=>false]);
        \Illuminate\Support\Facades\Cache::put('local-ai-news-repair-worker',true,900);
        $source='De vrijwilligers hebben samen met de buurtbewoners een nieuwe bloemrijke plek voor wilde bijen en vlinders in het stadspark gemaakt. Er staan inheemse bloemen.';
        $nl=['title'=>'Bloemen voor wilde bijen','teaser'=>'Ook vlinders krijgen er ruimte.','body'=>[$source]];
        $en=['title'=>'Neighbours make room for wild bees','teaser'=>'Butterflies get more space too.','body'=>['Neighbours and volunteers planted flowers for wild bees and butterflies in the city park.']];
        $fresh=array_replace($nl,['body'=>['Wilde bijen en vlinders krijgen meer ruimte in het stadspark. Buurtbewoners en vrijwilligers hebben er bloemen geplant.']]);
        foreach (['short_edit','success','copied','unsupported'] as $case) {
            $article=$this->story('nature','pending');
            $article->update(['source_description'=>$source,'source_attribution'=>array_replace($article->source_attribution,['text_hash'=>hash('sha256',$source)])]);
            $this->mock(\App\Services\NewsDuplicates::class,fn($m)=>$m->shouldReceive('hideIfDuplicate')->andReturn(false));
            $this->mock(\App\Services\LocalAi::class,function($m)use($article,$nl,$en,$fresh,$case,$source){
                $m->shouldReceive('ask')->once()->ordered()->andReturn(['decision'=>'suitable','category'=>'nature','reason'=>'Een bloemrijke plek.','nl'=>$nl,'en'=>$en]);
                $m->shouldReceive('ask')->once()->ordered()->andReturn(['verdict'=>'ready','review_note'=>'','nl'=>$nl,'en'=>$en]);
                $m->shouldReceive('askOnLaptop')->once()->ordered()->withArgs(fn($prompt,$data,$schema,$image,$kind,$id)=>
                    $kind==='news' && $id===$article->id && $data['target_language']==='nl' && $data['draft']===$en
                    && !isset($data['source']) && isset($schema['properties']['body']))
                    ->andReturn($case==='short_edit'?$fresh:$nl);
                if ($case==='short_edit') {
                    $m->shouldReceive('ask')->once()->ordered()->withArgs(fn($prompt,$data)=>
                        $data['source']['description']===$source && $data['candidate']===['nl'=>$fresh,'en'=>$en])
                        ->andReturn(['facts_supported'=>true,'same_facts_in_both_languages'=>true,'natural_language'=>true,'reason'=>'']);
                    return;
                }
                $m->shouldReceive('ask')->once()->ordered()->andReturn(['verdict'=>'ready','review_note'=>'','nl'=>$nl,'en'=>$en]);
                $m->shouldReceive('askOnLaptop')->once()->ordered()->andReturn(['verdict'=>'ready','review_note'=>'','nl'=>$nl,'en'=>$en]);
                $m->shouldReceive('askOnLaptop')->once()->ordered()->withArgs(fn($prompt,$data,$schema,$image,$kind,$id)=>
                    $kind==='news_repair' && $id===$article->id && $data['target_language']==='nl' && $data['draft']===$en
                    && !isset($data['source']) && !isset($data['copied_passages']) && isset($schema['properties']['body']))
                    ->andReturn($case==='copied'?$nl:$fresh);
                if ($case!=='copied') $m->shouldReceive('ask')->once()->ordered()->withArgs(fn($prompt,$data)=>
                    $data['source']['description']===$source && $data['candidate']===['nl'=>$fresh,'en'=>$en])
                    ->andReturn(['facts_supported'=>$case==='success','same_facts_in_both_languages'=>true,'natural_language'=>true,'reason'=>'']);
            });
            app(NewsImporter::class)->assess($article,true,'news_ready');
            $approved=in_array($case,['success','short_edit'],true);
            $this->assertSame($approved?'news_ready':'error',$article->fresh()->status);
            if ($approved) $this->assertSame($fresh,$article->fresh()->nl);
        }
    }

    public function test_news_repair_selects_the_larger_models_version_after_the_fact_check():void
    {
        config(['news.use_local_text_ai'=>true,'local-ai.enabled'=>true,'local-ai.news_repair'=>true,
            'local-ai.model'=>'qwen3:8b','openai.enabled'=>false,'news.gemini_enabled'=>false,'news.gemini_key'=>null]);
        \Illuminate\Support\Facades\Cache::put('local-ai-news-repair-worker',true,900);
        $article=$this->story('nature','pending');
        $article->update(['reason'=>NewsImporter::TEXT_REPAIR_PREFIX.'Qwen 14B-versie: nl: geef een kort tussenkopje.']);
        $source='Volunteers and neighbours planted a new flower patch in the city park for wild bees and butterflies. They prepared the ground together and planted native flowers.';
        $article->update(['source_description'=>$source,'source_attribution'=>array_replace($article->source_attribution,['text_hash'=>hash('sha256',$source)])]);
        $nl=['title'=>'Buurt maakt plek voor wilde bijen','teaser'=>'Ook vlinders krijgen er ruimte.','body'=>['In het stadspark hebben buurtbewoners en vrijwilligers een bloemenplek aangelegd. Die is bedoeld voor wilde bijen en vlinders.']];
        $en=['title'=>'Neighbours make room for wild bees','teaser'=>'Butterflies get more space too.','body'=>['Neighbours planted flowers in the city park to give wild bees and butterflies more space.']];
        $better=array_replace($nl,['title'=>'Vrijwilligers maken bloemenplek voor wilde bijen']);
        $this->mock(\App\Services\LocalAi::class,function($mock)use($nl,$en,$better,$article){
            $mock->shouldReceive('ask')->once()->ordered()->andReturn(['decision'=>'suitable','category'=>'nature','reason'=>'Een bloemrijke plek in het park.','nl'=>$nl,'en'=>$en]);
            $mock->shouldReceive('ask')->once()->ordered()->andReturn(['verdict'=>'ready','review_note'=>'','nl'=>$nl,'en'=>$en]);
            $mock->shouldReceive('ask')->once()->ordered()->andReturn(['facts_supported'=>true,'same_facts_in_both_languages'=>false,'natural_language'=>true,'reason'=>'De teksten verschillen.']);
            $mock->shouldReceive('askOnLaptop')->once()->ordered()
                ->withArgs(fn($prompt,$data,$schema,$image,$kind,$id)=>$kind==='news_repair' && $id===$article->id
                    && str_contains($data['prior_review'][0],'De teksten verschillen')
                    && str_contains($data['previous_final_check'],'geef een kort tussenkopje'))
                ->andReturn(['verdict'=>'ready','review_note'=>'','nl'=>$better,'en'=>$en]);
            $check = fn ($prompt, $data) => $data['candidate']['nl'] === $better;
            $mock->shouldReceive('ask')->once()->ordered()->withArgs($check)->andThrow(new \App\Services\LocalAiPending());
            $mock->shouldReceive('ask')->once()->ordered()->withArgs($check)
                ->andReturn(['facts_supported'=>true,'same_facts_in_both_languages'=>true,'natural_language'=>true,'reason'=>'']);
        });
        try {
            app(NewsImporter::class)->assess($article, true, 'news_ready');
            $this->fail('De eindcontrole hoort nog te wachten.');
        } catch (\App\Services\LocalAiPending) {
            $this->assertSame($better, $article->fresh()->news_text_checkpoint['audit']['nl']);
        }
        app(NewsImporter::class)->assess($article->fresh(), true, 'news_ready');
        $this->assertSame('news_ready',$article->fresh()->status);
        $this->assertSame($better,$article->fresh()->nl);
    }

    public function test_free_translation_is_only_between_local_approval_and_local_audit(): void
    {
        config(['local-ai.enabled'=>true,'local-ai.news_from'=>'2026-01-01','news.use_local_text_ai'=>true,
            'news.free_translation_key'=>'free-test','news.gemini_enabled'=>false,'openai.enabled'=>false]);
        $article=$this->story('nature','pending');
        $source='Volunteers and neighbours planted a new flower patch in the city park for wild bees and butterflies. They prepared the ground together and planted native flowers.';
        $article->update(['source_description'=>$source,'source_attribution'=>array_replace($article->source_attribution,['text_hash'=>hash('sha256',$source)])]);
        $pair=[
            'nl'=>['title'=>'Buurt maakt plek voor wilde bijen','teaser'=>'Ook vlinders krijgen er ruimte.','body'=>['In het stadspark hebben buurtbewoners een bloemenplek aangelegd. Die is bedoeld voor wilde bijen en vlinders.'],'headings'=>['']],
            'en'=>['title'=>'Neighbours make room for wild bees','teaser'=>'Butterflies get more space too.','body'=>['Neighbours planted flowers in the city park to give wild bees and butterflies more space.'],'headings'=>['']],
        ];
        Http::fake(['generativelanguage.googleapis.com/*'=>Http::response(['candidates'=>[['finishReason'=>'STOP','content'=>['parts'=>[['text'=>json_encode($pair)]]]]]])]);
        $this->mock(\App\Services\LocalAi::class,function($m)use($pair){
            $m->shouldReceive('ask')->once()->ordered()->andReturn(['decision'=>'suitable','category'=>'nature','reason'=>'Een bloemrijke plek in het park.']);
            $m->shouldReceive('ask')->once()->ordered()->withArgs(fn($prompt,$data)=>($data['candidate']??null)===$pair)
                ->andReturn(['facts_supported'=>true,'same_facts_in_both_languages'=>true,'natural_language'=>true,'reason'=>'']);
        });
        app(NewsImporter::class)->assess($article,true,'news_ready');
        Http::assertSentCount(1);
        Http::assertSent(fn($r)=>$r->hasHeader('x-goog-api-key','free-test')
            && json_decode($r['contents'][0]['parts'][0]['text'],true)===['title'=>$article->source_title,'description'=>$source]);
        $this->assertSame('news_ready',$article->fresh()->status);
        $this->assertTrue(app(\App\Services\NewsTextAudit::class)->current($article->fresh()));
    }

    public function test_free_translation_quota_immediately_returns_to_local_editing_and_audit(): void
    {
        config(['local-ai.enabled'=>true,'local-ai.news_from'=>'2026-01-01','news.use_local_text_ai'=>true,
            'news.free_translation_key'=>'free-test','news.gemini_enabled'=>false,'openai.enabled'=>false]);
        Http::fake(['generativelanguage.googleapis.com/*'=>Http::response(['error'=>['message'=>'RequestsPerDay exceeded']],429)]);
        $article=$this->story('nature','pending');
        $source='Volunteers and neighbours planted a new flower patch in the city park for wild bees and butterflies. They prepared the ground together and planted native flowers.';
        $article->update(['source_description'=>$source,'source_attribution'=>array_replace($article->source_attribution,['text_hash'=>hash('sha256',$source)])]);
        $nl=['title'=>'Buurt maakt plek voor wilde bijen','teaser'=>'Ook vlinders krijgen er ruimte.','body'=>['In het stadspark hebben buurtbewoners een bloemenplek aangelegd. Die is bedoeld voor wilde bijen en vlinders.']];
        $en=['title'=>'Neighbours make room for wild bees','teaser'=>'Butterflies get more space too.','body'=>['Neighbours planted flowers in the city park to give wild bees and butterflies more space.']];
        $this->mock(\App\Services\LocalAi::class,function($m)use($nl,$en){
            $m->shouldReceive('ask')->once()->ordered()->andReturn(['decision'=>'suitable','category'=>'nature','reason'=>'Een bloemrijke plek in het park.','nl'=>$nl,'en'=>$en]);
            $m->shouldReceive('ask')->once()->ordered()->andReturn(['verdict'=>'ready','review_note'=>'','nl'=>$nl,'en'=>$en]);
            $m->shouldReceive('ask')->once()->ordered()->andReturn(['facts_supported'=>true,'same_facts_in_both_languages'=>true,'natural_language'=>true,'reason'=>'']);
        });
        app(NewsImporter::class)->assess($article,true,'news_ready');
        Http::assertSentCount(1);
        $this->assertSame('news_ready',$article->fresh()->status);
        $this->assertTrue(app(\App\Services\NewsTextAudit::class)->current($article->fresh()));
    }

    public function test_free_translation_requires_opt_in_and_pauses_only_translation_until_pacific_reset(): void
    {
        config(['local-ai.enabled'=>true,'local-ai.news_from'=>'2026-01-01','news.use_local_text_ai'=>true,
            'news.free_translation_key'=>null,'news.gemini_key'=>'old-key','news.gemini_enabled'=>false,'openai.enabled'=>false]);
        Http::fake(['generativelanguage.googleapis.com/*'=>Http::response(['error'=>['message'=>'RequestsPerDay exceeded']],429)]);
        $article=$this->story('nature','pending');
        $service=app(\App\Services\FreeNewsTranslation::class);
        $this->assertFalse($service->enabled());
        config(['news.free_translation_key'=>'free-test']);
        $call=fn()=>$service->translate($article,'text','prompt',[]);
        $this->assertNull($call());
        Http::assertNothingSent();
        $article->update(['news_first_approved_at'=>now()]);
        $this->assertNull($call());
        $this->travel(10)->hours();
        $this->assertNull($call());
        Http::assertSentCount(1);
        $this->assertFalse(config('news.gemini_enabled'));
        $this->travel(12)->hours();
        $this->assertNull($call());
        Http::assertSentCount(2);
    }

    public function test_gemini_rewrites_selected_news_and_the_local_audit_still_has_the_final_word():void {
        config(['news.use_local_text_ai'=>true,'news.gemini_enabled'=>true,'news.gemini_key'=>'test-key']);
        $article=$this->story('nature','pending');
        $source='Volunteers and neighbours planted a new flower patch in the city park for wild bees and butterflies. They prepared the ground together and planted native flowers.';
        $article->update(['source_description'=>$source,'source_attribution'=>array_replace($article->source_attribution,['text_hash'=>hash('sha256',$source)])]);
        $nl=['title'=>'Buurt maakt plek voor wilde bijen','teaser'=>'Ook vlinders krijgen er ruimte.','body'=>['In het stadspark hebben buurtbewoners een bloemenplek aangelegd. Die is bedoeld voor wilde bijen en vlinders.']];
        $en=['title'=>'Neighbours make room for wild bees','teaser'=>'Butterflies get more space too.','body'=>['Neighbours planted flowers in the city park to give wild bees and butterflies more space.']];
        $this->mock(\App\Services\LocalAi::class,function($mock)use($nl,$en){
            $mock->shouldReceive('ask')->once()->ordered()->andReturn(['decision'=>'suitable','category'=>'nature','reason'=>'Een bloemrijke plek in het park.','nl'=>$nl,'en'=>$en]);
            $mock->shouldReceive('ask')->once()->ordered()->andReturn(['verdict'=>'ready','review_note'=>'','nl'=>$nl,'en'=>$en]);
            $mock->shouldReceive('ask')->once()->ordered()->andReturn(['facts_supported'=>true,'same_facts_in_both_languages'=>false,'natural_language'=>true,'reason'=>'De teksten verschillen.']);
            $mock->shouldReceive('ask')->once()->ordered()->andReturn(['facts_supported'=>true,'same_facts_in_both_languages'=>true,'natural_language'=>true,'reason'=>'']);
        });
        $this->mock(\App\Services\GeminiJson::class,fn($mock)=>$mock->shouldReceive('rewritePublicNews')->once()
            ->withArgs(fn($prompt,$title,$text)=>$title===$article->source_title && $text===$source)
            ->andReturn(['nl'=>$nl,'en'=>$en]));
        app(NewsImporter::class)->assess($article,true,'news_ready');
        $this->assertSame('news_ready',$article->fresh()->status);
        $this->assertTrue(app(\App\Services\NewsTextAudit::class)->current($article->fresh()));
    }

    public function test_repeated_publisher_cursor_keeps_searching_after_rejected_candidates():void {
        config(['news_hourly.per_category'=>1]);
        foreach(array_diff(NewsCategoryBalance::CATEGORIES,['nature']) as $category)$this->story($category);
        $this->photos(7);
        $this->mock(NewsImporter::class,function($m){
            $m->shouldReceive('fetchPage')->once()->with(null,'nature')
                ->andReturnUsing(fn()=>['created'=>[$this->story('nature','pending')->id],'next'=>'lp-feed:nature']);
            $m->shouldReceive('fetchPage')->twice()->with('lp-feed:nature','nature')
                ->andReturnUsing(fn()=>['created'=>[$this->story('nature','pending')->id],'next'=>'lp-feed:nature']);
            $assessed=0;
            $m->shouldReceive('assess')->times(3)->andReturnUsing(function(Article $candidate)use(&$assessed){
                $candidate->update(['status'=>++$assessed===3?'news_ready':'rejected']);
            });
        });
        $this->artisan('news:hourly')->assertSuccessful();
        $this->assertSame(1,Article::visible()->where('category','nature')->count());
    }

    public function test_reclassified_candidates_count_towards_the_actual_category():void {
        foreach(NewsCategoryBalance::CATEGORIES as $cat)for($i=0;$i<($cat==='nature'||$cat==='sport'?2:3);$i++)$this->story($cat);
        $this->story('nature','pending');$this->photos(21);
        $this->mock(NewsImporter::class,function($m){
            $m->shouldReceive('assess')->once()->andReturnUsing(fn($a)=>$a->update(['category'=>'sport','status'=>'news_ready']));
            $m->shouldReceive('fetchPage')->once()->with(null,'nature')->andReturnUsing(function(){ $a=$this->story('nature');return ['created'=>[$a->id],'next'=>null];});
        });
        $this->artisan('news:hourly')->assertSuccessful();$this->assertThreeNew();
    }
    public function test_hourly_scheduler_replaces_the_old_daytime_cycle_only_when_enabled():void {
        config(['news_hourly.enabled'=>true,'news_hourly.per_category'=>1,'news-feeds.enabled'=>true]);
        $schedule=new \Illuminate\Console\Scheduling\Schedule('UTC');
        \Illuminate\Support\Facades\Schedule::swap($schedule);
        require base_path('routes/console.php');
        $events=collect($schedule->events());
        $event=$events->first(fn($e)=>str_contains($e->command??'','news:hourly'));
        $this->assertNotNull($event);$this->assertStringContainsString('-d memory_limit=512M',$event->command);$this->assertStringContainsString('--per-category=1',$event->command);$this->assertSame('* 6-21 * * *',$event->expression);$this->assertTrue($event->withoutOverlapping);
        $this->assertFalse($events->contains(fn($e)=>str_contains($e->command??'','news:cycle')));
        $this->assertFalse($events->contains(fn($e)=>str_contains($e->command??'','news:sources --tick')));
    }
    public function test_each_category_has_an_independent_background_schedule(): void {
        config(['news_hourly.enabled'=>true]);
        $schedule=new \Illuminate\Console\Scheduling\Schedule('UTC');
        \Illuminate\Support\Facades\Schedule::swap($schedule);
        require base_path('routes/console.php');
        $events=collect($schedule->events())->filter(fn($event)=>str_contains($event->command??'','news:hourly'));
        $this->assertCount(7,$events);
        $mutexes=[];
        foreach (NewsCategoryBalance::CATEGORIES as $category) {
            $event=$events->first(fn($event)=>str_contains($event->command,'--category='.$category.' '));
            $this->assertNotNull($event);
            $this->assertTrue($event->runInBackground);
            $this->assertSame('* 6-21 * * *',$event->expression);
            $mutexes[]=$event->mutexName();
        }
        $this->assertCount(7,array_unique($mutexes));
    }

    public function test_category_locks_allow_other_categories_but_exclude_legacy_imports(): void {
        $nature=new \App\Services\NewsImportLock(600,'nature');
        $sport=new \App\Services\NewsImportLock(600,'sport');
        $legacy=new \App\Services\NewsImportLock(600);
        $this->assertTrue($nature->get());
        $this->assertTrue($sport->get());
        $this->assertFalse((new \App\Services\NewsImportLock(600,'nature'))->get());
        $this->assertFalse($legacy->get());
        $nature->release();$sport->release();
        $this->assertTrue($legacy->get());
        $this->assertFalse((new \App\Services\NewsImportLock(600,'games'))->get());
        $legacy->release();
    }

    public function test_waiting_category_does_not_stop_another_and_resumes_without_duplicates(): void {
        config(['news_hourly.per_category'=>1]);
        $nature=$this->story('nature');$sport=$this->story('sport');
        $waiting=true;
        $this->mock(ArticlePhotoFinder::class,function($m)use(&$waiting){
            $m->shouldReceive('attach')->andReturnUsing(function($article)use(&$waiting){
                if($waiting && $article->category==='nature')throw new \App\Services\ImagePendingException('Wachten');
                return true;
            });
            $m->shouldReceive('current')->andReturn(true);
        });
        $this->mock(NewsImporter::class,fn($m)=>$m->shouldNotReceive('fetchPage'));
        $this->artisan('news:hourly',['--category'=>'nature'])->assertSuccessful();
        $this->artisan('news:hourly',['--category'=>'sport'])->assertSuccessful();
        $this->assertSame('news_ready',$nature->fresh()->status);
        $this->assertSame('published',$sport->fresh()->status);
        $waiting=false;
        $this->artisan('news:hourly',['--category'=>'nature','--resume'=>true])->assertSuccessful();
        $this->story('nature');
        $this->artisan('news:hourly',['--category'=>'nature'])->assertSuccessful();
        $this->assertSame(1,Article::visible()->where('category','nature')->count());
        $this->travel(1)->hours();
        $this->artisan('news:hourly',['--category'=>'nature','--resume'=>true,'--start-missed'=>true])->assertSuccessful();
        $this->assertSame(2,Article::visible()->where('category','nature')->count());
    }

    public function test_category_search_retries_empty_sources_in_the_same_hour(): void {
        config(['news_hourly.per_category'=>1,'news-feeds.enabled'=>false]);
        $calls=0;
        $this->mock(NewsImporter::class,function($m)use(&$calls){
            $m->shouldReceive('fetchPage')->twice()->with(null,'sport')->andReturnUsing(function()use(&$calls){
                return ['created'=>++$calls===1?[]:[$this->story('sport')->id],'next'=>null];
            });
        });
        $this->photos(1);
        $this->artisan('news:hourly',['--category'=>'sport'])->assertSuccessful();
        $this->travel(1)->minutes();
        $this->artisan('news:hourly',['--category'=>'sport','--resume'=>true])->assertSuccessful();
        $this->assertSame(1,$calls);
        $this->travel(4)->minutes();
        $this->artisan('news:hourly',['--category'=>'sport','--resume'=>true])->assertSuccessful();
        $this->assertSame(1,Article::visible()->count());
    }

    public function test_category_mode_preserves_already_published_legacy_hour_quota(): void {
        config(['news_hourly.per_category'=>1]);
        $this->ready(2);$this->photos(7);
        $this->mock(NewsImporter::class,fn($m)=>$m->shouldNotReceive('fetchPage'));
        $this->artisan('news:hourly')->assertSuccessful();
        foreach(NewsCategoryBalance::CATEGORIES as $category)$this->artisan('news:hourly',['--category'=>$category])->assertSuccessful();
        $this->assertSame(7,Article::visible()->count());
    }

    public function test_legacy_mode_preserves_already_published_category_hour_quota(): void {
        config(['news_hourly.per_category'=>1]);
        $this->ready(2);$this->photos(7);
        $this->mock(NewsImporter::class,fn($m)=>$m->shouldNotReceive('fetchPage'));
        foreach(NewsCategoryBalance::CATEGORIES as $category)$this->artisan('news:hourly',['--category'=>$category])->assertSuccessful();
        $this->artisan('news:hourly')->assertSuccessful();
        $this->assertSame(7,Article::visible()->count());
    }

    public function test_hourly_pool_keeps_searching_after_twenty_one_previous_candidates(): void {
        config(['news_hourly.per_category'=>1,'news-feeds.queue_pause_at'=>0]);
        $db=\Illuminate\Support\Facades\DB::table('news_feed_entries');
        for($i=0;$i<22;$i++){
            $url='https://www.utrecht.nl/nieuws/nieuwsbericht-gemeente-utrecht/test-'.$i;
            $db->insert(['source_key'=>'utrecht','url_hash'=>hash('sha256',$url),'url'=>$url,
                'title'=>'Kandidaat '.$i,'body'=>'Verhaal','category'=>'sport','regions'=>'[]','places'=>'[]',
                'published_at'=>now(),'status'=>$i<21?'selected':'queued','selected_at'=>$i<21?now():null,
                'created_at'=>now(),'updated_at'=>now()]);
        }
        $this->mock(\App\Services\NewsFeeds\Rights::class,function($m){
            $m->shouldReceive('original')->once()->andReturnUsing(fn($url)=>[
                'title'=>'Sport brengt mensen samen','body'=>'Een nieuw verhaal.','published_at'=>now(),
                'attribution'=>['source_key'=>'utrecht','original_url'=>$url]]);
            $m->shouldReceive('permitted')->andReturn(true);
        });
        app(NewsDuplicates::class)->shouldReceive('find')->once()->andReturnNull();
        $this->assertNotNull(app(\App\Services\NewsFeeds\Pool::class)->select(null,'sport'));
        $this->assertSame(22,$db->where('status','selected')->count());
    }

    public function test_warm_story_survives_busy_feed_cutoff_and_still_needs_review(): void {
        config(['news_stock.enabled'=>true]);
        $base='https://www.utrecht.nl/nieuws/nieuwsbericht-gemeente-utrecht/';
        $title='Sportmaatjes krijgen de hele tribune aan het lachen';
        $date=now()->subDays(2);
        foreach (range(0,100) as $i) {
            $url=$base.$i;
            \Illuminate\Support\Facades\DB::table('news_feed_entries')->insert([
                'source_key'=>'utrecht','url_hash'=>hash('sha256',$url),'url'=>$url,'title'=>$i===0?$title:"Sportagenda $i",
                'body'=>'Verslag van de sportdag.','category'=>'sport','regions'=>'[]','places'=>'[]',
                'published_at'=>$i===0?$date:now()->subDay(),'status'=>'queued','created_at'=>now(),'updated_at'=>now(),
            ]);
        }
        $this->mock(\App\Services\NewsFeeds\Rights::class,function($m)use($base,$date,$title){
            $m->shouldReceive('original')->once()->with($base.'0','utrecht')->andReturn(['title'=>$title,
                'body'=>'Verslag van de sportdag.','published_at'=>$date,'attribution'=>['source_key'=>'utrecht']]);
        });
        app(NewsDuplicates::class)->shouldReceive('find')->once()->andReturnNull();
        $article=app(\App\Services\NewsFeeds\Pool::class)->select(null,'sport',[],'national');
        $this->assertSame($title,$article->source_title);
        $this->assertSame('pending',$article->status);
    }

    public function test_older_verified_feed_candidate_enters_as_background(): void {
        config(['news_stock.enabled'=>true]);
        $url='https://www.utrecht.nl/nieuws/nieuwsbericht-gemeente-utrecht/test-background';
        $date=now()->subDays(100);
        \Illuminate\Support\Facades\DB::table('news_feed_entries')->insert([
            'source_key'=>'utrecht','url_hash'=>hash('sha256',$url),'url'=>$url,'title'=>'Een sportpark voor iedereen',
            'body'=>'Een geschikt achtergrondverhaal.','category'=>'sport','regions'=>'[]','places'=>'[]',
            'published_at'=>$date,'status'=>'queued','created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->mock(\App\Services\NewsFeeds\Rights::class,function($m)use($url,$date){
            $m->shouldReceive('original')->once()->with($url,'utrecht')->andReturn(['title'=>'Een sportpark voor iedereen',
                'body'=>'Een geschikt achtergrondverhaal.','published_at'=>$date,'attribution'=>['source_key'=>'utrecht']]);
        });
        app(NewsDuplicates::class)->shouldReceive('find')->once()->andReturnNull();
        $article=app(\App\Services\NewsFeeds\Pool::class)->select(null,'sport');
        $this->assertSame('pending',$article->status);
        $this->assertSame('background',$article->source_attribution['editorial_format']);
        $this->assertSame($date->toDateString(),$article->published_at->toDateString());
    }

    public function test_shared_govuk_host_keeps_the_discovering_publisher(): void
    {
        config(['news_stock.enabled'=>true]);
        $path='/government/news/local-school-streets-open';
        $url='https://www.gov.uk'.$path;
        $published=now()->subDay();
        $body='Volunteers and families opened new school streets, allowing pupils to walk and cycle safely. Local schools recorded more pupils arriving on foot in the first month of the scheme.';
        Http::fake(['https://www.gov.uk/api/content'.$path=>Http::response([
            'base_path'=>$path,'document_type'=>'press_release','title'=>'Local school streets open',
            'first_published_at'=>$published->toIso8601String(),'details'=>['body'=>'<p>'.$body.'</p>'],
            'links'=>['organisations'=>[['base_path'=>'/government/organisations/active-travel-england','title'=>'Active Travel England']]],
        ])]);
        \Illuminate\Support\Facades\DB::table('news_feed_entries')->insert([
            'source_key'=>'active-travel-england','url_hash'=>hash('sha256',$url),'url'=>$url,
            'title'=>'Local school streets open','body'=>$body,'category'=>'energy','regions'=>'[]','places'=>'[]',
            'published_at'=>$published,'status'=>'queued','created_at'=>now(),'updated_at'=>now(),
        ]);
        app(NewsDuplicates::class)->shouldReceive('find')->once()->andReturnNull();

        $article=app(\App\Services\NewsFeeds\Pool::class)->select(null,'energy');

        $this->assertNotNull($article);
        $this->assertSame('active-travel-england',$article->source_attribution['source_key']);
        $this->assertSame('Active Travel England',$article->source_attribution['author']);
    }

    public function test_live_status_reports_actual_category_publications_and_waiting_reason(): void {
        config(['news_hourly.per_category'=>1]);
        $this->story('sport');$this->story('nature');
        $this->mock(ArticlePhotoFinder::class,function($m){
            $m->shouldReceive('attach')->andReturnUsing(function($article){
                if($article->category==='nature')throw new \App\Services\ImagePendingException('Wachten');
                return true;
            });
            $m->shouldReceive('current')->andReturn(true);
        });
        $this->artisan('news:hourly',['--category'=>'sport'])->assertSuccessful();
        $this->artisan('news:hourly',['--category'=>'nature'])->assertSuccessful();
        $status=app(\App\Services\PipelineStatus::class)->hourly();
        $this->assertSame('complete',$status['sport']['status']);
        $this->assertSame(1,$status['sport']['published']);
        $this->assertSame('waiting',$status['nature']['status']);
        $this->assertSame(0,$status['nature']['published']);
        $this->assertStringContainsString('beeld',$status['nature']['waiting_reason']);
        $this->assertSame('not_started',$status['games']['status']);
        $this->travel(1)->hours();
        $status=app(\App\Services\PipelineStatus::class)->hourly();
        $this->assertSame(0,$status['sport']['published']);
        $this->assertSame('not_started',$status['sport']['status']);
    }

    public function test_slow_image_finishing_in_a_new_hour_cannot_publish_for_the_old_hour(): void {
        config(['news_hourly.per_category'=>1]);
        $article=$this->story('sport');$calls=0;
        $this->mock(ArticlePhotoFinder::class,function($m)use(&$calls){
            $m->shouldReceive('attach')->andReturnUsing(function()use(&$calls){if(++$calls===1)$this->travel(1)->hours();return true;});
            $m->shouldReceive('current')->andReturn(true);
        });
        $this->artisan('news:hourly',['--category'=>'sport'])->assertSuccessful();
        $this->assertSame('news_ready',$article->fresh()->status);
        $this->artisan('news:hourly',['--category'=>'sport','--resume'=>true,'--start-missed'=>true])->assertSuccessful();
        $this->assertSame('published',$article->fresh()->status);
        $this->assertSame(1,app(\App\Services\PipelineStatus::class)->hourly()['sport']['published']);
    }

    public function test_another_import_is_not_interrupted():void {
        $lock=Cache::lock('lichtpunt-import',600);$this->assertTrue($lock->get());
        $this->mock(NewsImporter::class,fn($m)=>$m->shouldNotReceive('fetchPage'));
        $this->artisan('news:hourly')->assertSuccessful();$this->assertFileDoesNotExist($this->folder.'/state.json');$lock->release();
    }
    public function test_invalid_or_corrupt_progress_fails_closed():void {
        File::ensureDirectoryExists($this->folder);File::put($this->folder.'/state.json','invalid');
        $this->mock(NewsImporter::class,fn($m)=>$m->shouldNotReceive('fetchPage'));
        $this->artisan('news:hourly')->assertFailed();$this->assertDatabaseCount('articles',0);
        $this->artisan('news:hourly',['--per-category'=>'0'])->assertExitCode(2);
    }
}
