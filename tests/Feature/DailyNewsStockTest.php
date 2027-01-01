<?php
namespace Tests\Feature;

use App\Models\Article;
use App\Services\{ArticlePhotoFinder,DailyNewsStock,NewsTextAudit,LocalAi,LocalAiPending,NewsCategoryBalance};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,File,Http};
use Tests\TestCase;

class DailyNewsStockTest extends TestCase
{
    use RefreshDatabase;
    private string $folder;
    protected function setUp(): void {
        parent::setUp();$this->travelTo(\Carbon\Carbon::parse('2026-12-05 09:00:00','Europe/Amsterdam'));
        $this->folder=storage_path('framework/testing/daily-stock-'.bin2hex(random_bytes(5)));
        config(['news_stock.enabled'=>true,'news_hourly.state_file'=>$this->folder.'/state.json','cache.default'=>'array']);
        Http::preventStrayRequests();
        $this->mock(ArticlePhotoFinder::class,function($m){$m->shouldReceive('current')->andReturnUsing(fn($a)=>($a->photo['test_ready']??false)===true);});
        $this->mock(\App\Services\NewsFeeds\Rights::class,fn($m)=>$m->shouldReceive('permitted')->andReturn(true));
        $this->mock(\App\Services\NewsDuplicates::class,fn($m)=>$m->shouldReceive('hideIfDuplicate')->andReturn(false));
    }
    protected function tearDown(): void {File::deleteDirectory($this->folder);$this->travelBack();parent::tearDown();}
    private function article(string $category='games',string $source='gamesphere',bool $image=true,bool $checked=true,string $country='NL'): Article {
        $id=bin2hex(random_bytes(8));
        $a=Article::create(['origin'=>'news','status'=>'news_ready','fingerprint'=>hash('sha256',$id),
            'source_title'=>'Volunteers open a game club '.$id,'source_description'=>'A group of volunteers opened a free game club. Neighbours can meet and play together in the local library. The club welcomes new players.',
            'source_name'=>$source,'source_url'=>'https://example.test/'.$id,'source_attribution'=>['source_key'=>$source],
            'category'=>$category,'story_country'=>$country,'published_at'=>now()->subDay(),'photo'=>['test_ready'=>$image],
            'nl'=>['title'=>'Vrijwilligers openen een spelclub '.$id,'teaser'=>'Samen spelen in de bibliotheek.','body'=>['In de bibliotheek is een gratis spelclub begonnen. Vrijwilligers brengen er buurtbewoners samen.']],
            'en'=>['title'=>'A new club brings neighbours together '.$id,'teaser'=>'Games at the library.','body'=>['Volunteers have opened a free club at the library where neighbours can play together.']]]);
        if($checked)$a->update(['news_quality_hash'=>app(NewsTextAudit::class)->fingerprint($a,['nl'=>$a->nl,'en'=>$a->en])]);
        return $a;
    }
    public function test_nature_draft_uses_verified_species_names_before_independent_review(): void
    {
        $a=$this->article('nature');
        $a->source_description='The new reserve hosts pasque flowers and Duke of Burgundy butterflies.';
        $draft=['nl'=>['title'=>'Pasbloemen in het gebied','body'=>['Bezoekers zien paspoortbloemen en vorstelingen van Bourgondië.']],
            'en'=>['body'=>['Butterflies and flowers flourish here.']]];
        $fixed=\App\Services\NewsSpeciesNames::correct($a,$draft);
        $this->assertSame('Wildemanskruid in het gebied',$fixed['nl']['title']);
        $this->assertSame('Bezoekers zien wildemanskruid en sleutelbloemvlinders.',$fixed['nl']['body'][0]);
        $this->assertSame($draft['en'],$fixed['en']);
        $this->mock(LocalAi::class,function($m)use($fixed){
            $m->shouldReceive('ask')->once()->withArgs(fn($prompt,$data)=>
                str_contains($prompt,'sleutelbloemvlinder') && str_contains($prompt,'wildemanskruid')
                && $data['candidate']===$fixed)
                ->andReturn(['facts_supported'=>false,'natural_language'=>true,'same_facts_in_both_languages'=>true,'reason'=>'Andere fout']);
        });
        $this->assertNotEmpty(app(NewsTextAudit::class)->issues($a,$fixed));
        $a->source_description='The Duke of Burgundy lived in Europe.';
        $this->assertSame($draft,\App\Services\NewsSpeciesNames::correct($a,$draft));
        $this->assertStringContainsString('broader description',\App\Services\NewsSpeciesNames::guidance($a));
        $a->category='media';
        $this->assertSame('',\App\Services\NewsSpeciesNames::guidance($a));
    }

    public function test_playful_lead_and_everyday_kindness_beat_a_technical_headline_at_selection_and_publication(): void
    {
        $ids=[];
        foreach ([
            ['Cohortstudie naar vriendschap','Vrijwilligers vulden vragenlijsten in.'],
            ['De bibliotheek gaat weer open','De opening is op woensdag.'],
            ['Een nieuwe wandelgroep','Buren maken samen een wandeling.'],
            ['Een bijzonder bezoek aan de club','Een loslopende geit kreeg de spelers aan het lachen.'],
        ] as [$title,$description]) {
            $a=$this->article();
            $a->update(['source_title'=>$title,'source_description'=>$description]);
            $a->update(['news_quality_hash'=>app(NewsTextAudit::class)->fingerprint($a,['nl'=>$a->nl,'en'=>$a->en])]);
            $ids[]=$a->id;
        }
        $this->assertSame(array_reverse($ids),\App\Services\NewsEditorialQuality::prioritizeSourceTitles(Article::query())->pluck('id')->all());
        $this->assertSame($ids[3],app(DailyNewsStock::class)->next('games')?->id);
    }

    public function test_discovery_keeps_fresh_links_and_finds_new_animal_stories_deep_in_the_archive(): void
    {
        $pool=app(\App\Services\NewsFeeds\Pool::class);
        $urls=array_map(fn($i)=>'https://example.test/news/item-'.$i,range(0,185));
        $urls[18]='https://example.test/news/first-fledgling';
        $urls[69]='https://example.test/news/an-unexpected-visitor';
        $urls[184]='https://example.test/news/frogs-rediscovered-in-backyard';
        $selected=$pool->discoveryOrder($urls,fn($url)=>!in_array($url,[$urls[0],$urls[18]],true));
        $this->assertSame([$urls[1],$urls[2],$urls[3],$urls[69],$urls[184]],$selected);
        $this->assertSame(array_slice($urls,0,5),$pool->discoveryOrder(array_slice($urls,0,10),fn()=>true));
    }

    public function test_light_stories_surface_before_the_feed_cutoff_in_both_languages(): void
    {
        $pool=app(\App\Services\NewsFeeds\Pool::class);
        $this->assertSame('people',$pool->categoryForSource('rotterdam','Serious Request: Rotterdam komt in actie voor kinderen',''));
        $this->assertSame('people',$pool->categoryForSource('rotterdam','Gratis reparatie van fietslampjes','Tijdens het festival.'));
        $this->assertSame('people',$pool->categoryForSource('utrecht','Stedelijke onderscheiding voor een vrijwilliger','Een cultureel project.'));
        $this->assertSame('energy',$pool->categoryForSource('rotterdam','Afval rond de feestdagen','Het milieupark is natuurlijk open.'));
        $this->assertNotSame('nature',$pool->categoryForSource('rotterdam','Controle bij bedrijven','Dat kan natuurlijk ook.'));
        $this->assertSame('nature',$pool->categoryForSource('rotterdam','In het stadspark',''));
        $this->assertSame('nature',$pool->categoryForSource('untagged','Nieuwe vlindersoort ontdekt',''));
        $this->assertSame('people',$pool->categoryForSource('untagged','A shared meal','An unexpected friendship began here.'));
        $entries=[];
        foreach (array_merge(array_fill(0,101,'Systematic review of friendship'),[
            'Een nieuwe vlindersoort op het eiland','An unlikely friendship','Buren verrassen hun buurvrouw',
            'Simple habits for busy days','Een maatjesproject voor de buurt','A new species of frog',
        ]) as $index=>$title) {
            $url='https://example.test/'.$index;
            $entries[]=['source_key'=>'local','url'=>$url,'url_hash'=>hash('sha256',$url),
                'title'=>$title,'body'=>'','category'=>'people','regions'=>'[]','places'=>'[]',
                'published_at'=>now()->subMinutes($index),'status'=>'queued','created_at'=>now(),'updated_at'=>now()];
        }
        foreach (array_chunk($entries,50) as $chunk) DB::table('news_feed_entries')->insert($chunk);
        $first=\App\Services\NewsEditorialQuality::prioritizeSourceTitles(DB::table('news_feed_entries'),feed:true)
            ->latest('published_at')->limit(6)->pluck('title')->all();
        $this->assertSame(['Een nieuwe vlindersoort op het eiland','An unlikely friendship','A new species of frog',
            'Buren verrassen hun buurvrouw','Simple habits for busy days','Een maatjesproject voor de buurt'],$first);
    }

    public function test_shadow_review_stays_out_of_publication_and_yields_to_production(): void
    {
        config(['local-ai.enabled'=>true,'local-ai.news_shadow'=>true,'local-ai.model'=>'qwen3:8b',
            'news.gemini_enabled'=>false,'openai.enabled'=>false]);
        $article = $this->article();
        $shadow = app(\App\Services\NewsShadowReview::class);
        $draft = ['nl'=>$article->nl,'en'=>$article->en];
        $shadow->enqueue($article,$draft,['nl: tussenkopje ontbreekt']);
        $shadow->enqueue($article,$draft,['nl: tussenkopje ontbreekt']);
        $this->assertSame(1, \App\Models\LocalAiJob::shadow()->count());
        $ai = app(LocalAi::class);
        $this->assertNull($ai->claim());

        try {
            $ai->askOnLaptop('Controleer de bron',[],['type'=>'OBJECT','properties'=>[]]);
            $this->fail('Een nieuwe productieopdracht hoort in de wachtrij.');
        } catch (LocalAiPending) {
            $this->assertNull($ai->claim(shadow:true));
        }
        $normal = $ai->claim();
        $this->assertSame('qwen3:8b',$normal['model']);
        $ai->complete($normal['id'],$normal['lease'],[]);
        $job = $ai->claim(shadow:true);
        $this->assertSame('qwen3:14b',$job['model']);
        $this->assertSame(['nl: tussenkopje ontbreekt'],$job['data']['prior_review']);
        $notes = array_fill_keys($job['schema']['required'],'Geen afwijking');
        $ai->complete($job['id'],$job['lease'],$notes,1200);
        $this->assertSame('news_ready',$article->fresh()->status);
        $this->assertSame($draft['nl'],$article->fresh()->nl);
    }

    public function test_second_opinion_uses_14b_and_logs_the_decision_separately(): void
    {
        config(['local-ai.model'=>'qwen3:8b','news.gemini_enabled'=>false,'openai.enabled'=>false]);
        $ai=app(LocalAi::class);
        $schema=['type'=>'OBJECT','properties'=>['decision'=>['type'=>'STRING']],'required'=>['decision']];
        try {
            $ai->askOnLaptop('Oordeel',['title'=>'Buurtfeest','description'=>'Samen koken'],$schema,null,'news_repair',42);
            $this->fail('Opdracht ontbreekt');
        } catch (LocalAiPending) {
        }
        $this->assertNull($ai->claim());
        $job=$ai->claim(newsRepair:true);
        $this->assertSame('qwen3:14b',$job['model']);
        $this->assertTrue($job['news_repair']);
        $this->assertSame(['saved'=>true],$ai->complete($job['id'],$job['lease'],['decision'=>'suitable'],1200));
        $log=app(\App\Services\NewsProductionLog::class);
        $lines=file($log->path('2026-12-05'),FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES);
        $entry=json_decode(end($lines),true);
        $this->assertSame('herbeoordeling',$entry['event']);
        $this->assertSame('suitable',$entry['decision']);
        $this->assertSame(1200,$entry['extra_ms']);
    }

    public function test_short_repair_without_previous_review_can_be_saved_and_resumed(): void
    {
        config(['local-ai.model'=>'qwen3:8b','news.gemini_enabled'=>false,'openai.enabled'=>false]);
        $ai=app(LocalAi::class);
        $args=['Tussenkopje',['draft'=>['nl'=>['second_paragraph'=>'Buren planten bloemen.']]],
            ['type'=>'OBJECT','properties'=>['nl'=>['type'=>'STRING']],'required'=>['nl']],null,'news_repair',42];
        try {
            $ai->askOnLaptop(...$args);
            $this->fail('Opdracht ontbreekt');
        } catch (LocalAiPending) {
        }
        $job=$ai->claim(newsRepair:true);
        $result=['nl'=>'Samen aan de slag'];
        $this->assertSame(['saved'=>true],$ai->complete($job['id'],$job['lease'],$result,1200));
        $this->assertSame($result,$ai->askOnLaptop(...$args));
    }

    public function test_news_image_brief_overtakes_recent_text_but_not_old_repairs(): void
    {
        config(['local-ai.model'=>'qwen3:8b','local-ai.vision_model'=>'gemma3:4b',
            'news.gemini_enabled'=>false,'openai.enabled'=>false]);
        $ai=app(LocalAi::class);
        foreach ([1=>'news_repair',2=>'news',3=>'news'] as $id=>$kind) {
            $fields=$id===3?array_fill_keys(['scene','must_show'],['type'=>'STRING']):[];
            try {
                $ai->askOnLaptop('Opdracht '.$id,[],['type'=>'OBJECT','properties'=>$fields],null,$kind,$id);
                $this->fail('Opdracht ontbreekt');
            } catch (LocalAiPending) {
            }
            if ($id===1) $this->travel(6)->minutes();
        }
        $this->assertSame(1,$ai->claim(newsRepair:true)['article_id']);
        $this->assertSame(3,$ai->claim(newsRepair:true)['article_id']);
        $this->assertSame(2,$ai->claim(newsRepair:true)['article_id']);
    }

    public function test_image_review_goes_first_and_later_text_does_not_overtake_a_repair(): void
    {
        config(['local-ai.model'=>'qwen3:8b','local-ai.vision_model'=>'gemma3:4b',
            'news.gemini_enabled'=>false,'openai.enabled'=>false]);
        $ai=app(LocalAi::class);
        $schema=['type'=>'OBJECT','properties'=>[]];
        foreach ([
            ['Kort herschrijven',[],null,'news_repair'],
            ['Nieuwe bron beoordelen',[],null,'news'],
            ['Gegenereerde afbeelding controleren',['article'=>[],'brief'=>[]],['mime'=>'image/png','bytes'=>'test'],'news'],
        ] as [$prompt,$data,$image,$kind]) {
            try {
                $ai->askOnLaptop($prompt,$data,$schema,$image,$kind,1);
                $this->fail('De opdracht moet in de wachtrij staan.');
            } catch (LocalAiPending) {
            }
        }
        $this->assertSame('gemma3:4b',$ai->claim(newsRepair:true)['model']);
        $this->assertSame('qwen3:14b',$ai->claim(newsRepair:true)['model']);
        $this->assertSame('qwen3:8b',$ai->claim(newsRepair:true)['model']);
    }

    public function test_retry_night_selects_only_unapproved_articles_found_during_that_night(): void
    {
        $nightArticle=$this->article();
        $olderArticle=$this->article();
        $readyArticle=$this->article();
        $during=\Carbon\Carbon::parse('2026-12-05 03:00','Europe/Amsterdam')->timezone(config('app.timezone'));
        $before=\Carbon\Carbon::parse('2026-12-04 21:59','Europe/Amsterdam')->timezone(config('app.timezone'));
        $nightArticle->update(['status'=>'rejected','reason'=>'Oude beoordeling','created_at'=>$during]);
        $olderArticle->update(['status'=>'error','created_at'=>$before]);
        $readyArticle->update(['created_at'=>$during]);
        $this->artisan('news:reserve',['--retry-night'=>'2026-12-05'])->assertSuccessful();
        $this->assertSame('pending',$nightArticle->fresh()->status);
        $this->assertSame('error',$olderArticle->fresh()->status);
        $this->assertSame('news_ready',$readyArticle->fresh()->status);
    }

    public function test_source_round_reclassifies_only_unselected_dutch_tips(): void
    {
        $rights=['automatic'=>true,'commercial_reuse'=>true,'adaptations'=>true,'license'=>'CC BY','policy'=>'https://example.test/rights','reviewed'=>now()->toDateString()];
        config(['news-feeds.sources'=>['local'=>['language'=>'nl-NL']+$rights]]);
        foreach(['queued','selected'] as $status){
            $url='https://example.test/'.$status;
            DB::table('news_feed_entries')->insert([
                'source_key'=>'local','url'=>$url,'url_hash'=>hash('sha256',$url),
                'title'=>'Vrijwilligers openen sportpark','body'=>'Buren komen kijken.','category'=>'nature',
                'regions'=>'[]','places'=>'[]','published_at'=>now()->subHour(),
                'status'=>$status,'created_at'=>now(),'updated_at'=>now(),
            ]);
        }
        foreach (['Nieuwe vlindersoort in de tuin','Een wandelgroep brengt buren samen'] as $lead) {
            $url='https://example.test/'.md5($lead);
            DB::table('news_feed_entries')->insert([
                'source_key'=>'local','url'=>$url,'url_hash'=>hash('sha256',$url),
                'title'=>'Nieuws uit het dorp','body'=>$lead,'category'=>'science',
                'regions'=>'[]','places'=>'[]','published_at'=>now()->subHour(),
                'status'=>'queued','created_at'=>now(),'updated_at'=>now(),
            ]);
        }
        app(\App\Services\NewsFeeds\Pool::class)->collect();
        $this->assertDatabaseHas('news_feed_entries',['status'=>'queued','category'=>'nature','body'=>'Nieuwe vlindersoort in de tuin']);
        $this->assertDatabaseHas('news_feed_entries',['status'=>'queued','category'=>'people','body'=>'Een wandelgroep brengt buren samen']);
        $this->assertDatabaseHas('news_feed_entries',['status'=>'queued','category'=>'sport']);
        $this->assertDatabaseHas('news_feed_entries',['status'=>'selected','category'=>'nature']);
        Http::assertNothingSent();
    }

    public function test_international_shortfall_surfaces_foreign_sources_before_the_candidate_limit(): void {
        $rights=['automatic'=>true,'commercial_reuse'=>true,'adaptations'=>true,'license'=>'CC BY','policy'=>'https://example.test/rights','reviewed'=>now()->toDateString()];
        config(['news-feeds.sources'=>[
            'local'=>['language'=>'nl-NL','name'=>'Local']+$rights,
            'foreign'=>['language'=>'en','name'=>'Foreign']+$rights,
        ]]);
        foreach(range(0,100) as $index){
            $url='https://example.test/'.$index;
            DB::table('news_feed_entries')->insert([
                'source_key'=>$index===100?'foreign':'local','url'=>$url,'url_hash'=>hash('sha256',$url),
                'title'=>'Community garden','body'=>'Volunteers plant trees together.','category'=>'people',
                'regions'=>'[]','places'=>'[]','published_at'=>now()->subMinutes($index),
                'status'=>'queued','created_at'=>now(),'updated_at'=>now(),
            ]);
        }
        app(\App\Services\NewsFeeds\Rights::class)->shouldReceive('original')->once()->with($url,'foreign')
            ->andReturn(['title'=>'Community garden','body'=>'Volunteers plant trees together.',
                'published_at'=>now()->subMinutes(100),'attribution'=>['source_key'=>'foreign']]);
        app(\App\Services\NewsDuplicates::class)->shouldReceive('find')->once()->andReturnNull();
        $article=app(\App\Services\NewsFeeds\Pool::class)->select(null,'people',[],'international');
        $this->assertSame('Foreign',$article->source_name);
        $this->assertNull($article->story_country);
    }

    public function test_game_event_reaches_review_ahead_of_a_full_page_of_journal_articles(): void
    {
        $rights=['automatic'=>true,'commercial_reuse'=>true,'adaptations'=>true,'license'=>'CC BY','policy'=>'https://example.test/rights','reviewed'=>now()->toDateString()];
        config(['news-feeds.sources'=>[
            'journal'=>['name'=>'Journal','language'=>'en','editorial_markup'=>'open-journal-systems']+$rights,
            'studio'=>['name'=>'Studio','language'=>'en','editorial_markup'=>'godot-news']+$rights,
        ]]);
        foreach (range(0,100) as $index) {
            $url='https://example.test/'.$index;
            DB::table('news_feed_entries')->insert([
                'source_key'=>$index===100?'studio':'journal','url'=>$url,'url_hash'=>hash('sha256',$url),
                'title'=>$index===100?'Godot Wild Jam #100':'Game jam research','body'=>'A group of friends.','category'=>'games',
                'regions'=>'[]','places'=>'[]','published_at'=>now()->subMinutes($index),
                'status'=>'queued','created_at'=>now(),'updated_at'=>now(),
            ]);
        }
        app(\App\Services\NewsFeeds\Rights::class)->shouldReceive('original')->once()->with($url,'studio')
            ->andReturn(['title'=>'Godot Wild Jam #100','body'=>'Teams create games together.',
                'published_at'=>now()->subMinutes(100),'attribution'=>['source_key'=>'studio']]);
        app(\App\Services\NewsDuplicates::class)->shouldReceive('find')->once()->andReturnNull();
        $article=app(\App\Services\NewsFeeds\Pool::class)->select(null,'games');
        $this->assertSame('Studio',$article->source_name);
        $this->assertSame('pending',$article->status);
    }

    public function test_short_two_paragraph_story_needs_a_heading_in_each_language(): void {
        $article=new Article(['origin'=>'news']);
        $text=[
            'nl'=>['title'=>'Buren helpen elkaar','body'=>['Buren koken samen.','Iedere vrijdag schuiven nieuwe gasten aan.'],'headings'=>['','Samen aan tafel']],
            'en'=>['title'=>'Neighbours help each other','body'=>['Neighbours cook together.','New guests join every Friday.'],'headings'=>['','Meals for everyone']],
        ];
        $quality=app(\App\Services\NewsEditorialQuality::class);
        foreach (['nl','en'] as $language) {
            $issue=$language.': geef een latere alinea een kort, inhoudelijk tussenkopje';
            $this->assertNotContains($issue,$quality->issues($text,$article));
            $missing=$text;
            $missing[$language]['headings']=[];
            $this->assertContains($issue,$quality->issues($missing,$article));
        }
    }

    public function test_reserve_alerts_distinguish_empty_source_selection_from_missing_runs_and_storage(): void
    {
        config(['news-feeds.enabled'=>false,'news.newsdata_key'=>null]);
        $this->mock(\App\Services\Maintenance\StorageUsage::class,fn($m)=>$m->shouldReceive('importsAllowed')->andReturn(true));
        $status=app(\App\Services\PipelineStatus::class);
        $alerts=function()use($status){
            cache()->put('lichtpunt-pipeline-scheduler-seen',now()->timestamp,600);
            return implode(' ',$status->snapshot()['alerts']);
        };
        for ($i=0;$i<=10;$i++) {
            $this->artisan('news:reserve',['--category'=>'sport','--refill'=>true])->assertSuccessful();
            if ($i===0) $this->assertStringNotContainsString('geen beschikbare kandidaat',$alerts());
            if ($i<10) $this->travel(1)->minute();
        }
        $this->assertStringContainsString('geen beschikbare kandidaat voor Sport',$alerts());
        cache()->put('site-storage-report',['paused'=>true],120);
        $this->assertStringContainsString('opslagruimte',$alerts());
        $this->assertStringNotContainsString('geen beschikbare kandidaat',$alerts());
        $this->travel(6)->minutes();
        $this->assertStringContainsString('niet gezien voor Sport',$alerts());
        $this->assertStringNotContainsString('geen beschikbare kandidaat',$alerts());
    }

    public function test_both_workers_use_current_dutch_publication_slot(): void {
        config(['news-feeds.strict_publisher_rights'=>false]);
        $article=$this->article();
        $this->artisan('news:publish-stock',['--category'=>'games'])->assertSuccessful();
        $pipeline=app(\App\Services\PipelineStatus::class);
        $this->assertSame(6,$pipeline->imageWorkerProgress()['articles'][0]['step']);
        $status=$pipeline->snapshot(includeNewsArticles:true);
        $this->assertSame('2026-12-05-09',$status['hourly']['games']['hour']);
        $this->assertSame(1,$status['hourly']['games']['published']);
        $this->assertSame('complete',$status['hourly']['games']['status']);
        $article->update(['hidden_at'=>now()]);
        $this->assertSame('occupied',$pipeline->hourly()['games']['status']);
        $this->travel(1)->hours();
        $this->assertSame('waiting',$pipeline->hourly()['games']['status']);
    }

    public function test_approved_night_stock_survives_source_cutoff_and_goes_live_at_opening(): void {
        $this->travelTo(now('Europe/Amsterdam')->setTime(23,0));
        $old=$this->article('games');
        $sourceDate=now()->subDays(60);
        $old->update(['published_at'=>$sourceDate]);
        $this->artisan('news:publish-stock')->assertSuccessful();
        $this->travel(3)->hours();
        $row=app(\App\Services\PipelineStatus::class)->snapshot(includeNewsArticles:true)['news_articles'][0];
        $this->assertSame(5,$row['step']);
        $this->assertStringContainsString('07:00',$row['reason']);
        $this->travel(5)->hours();
        $this->artisan('news:publish-stock')->assertSuccessful();
        $old->refresh();
        $this->assertSame('published',$old->status);
        $this->assertSame(now()->timestamp,$old->published_at->timestamp);
        $this->assertSame($sourceDate->timestamp,\Carbon\Carbon::parse($old->source_attribution['original_published_at'])->timestamp);
    }

    public function test_oldest_approved_story_gets_a_turn_before_newer_favourites(): void {
        $old=$this->article('games');
        $this->travel(25)->hours();
        $this->article('games');
        $this->assertSame($old->id,app(DailyNewsStock::class)->next('games')->id);
    }

    public function test_first_approvals_use_the_amsterdam_day_and_the_original_category(): void
    {
        $included = $this->article('games');
        $excluded = $this->article('games');
        DB::table('articles')->where('id', $included->id)->update([
            'news_first_approved_at'=>'2026-12-04 23:00:00',
            'news_first_approved_category'=>'media',
        ]);
        DB::table('articles')->where('id', $excluded->id)->update([
            'news_first_approved_at'=>'2026-12-05 23:00:00',
            'news_first_approved_category'=>'games',
        ]);
        $log = app(\App\Services\NewsProductionLog::class);
        $this->assertSame(['media'=>1], $log->suitableByCategory('2026-12-05'));
        $this->assertSame(['games'=>1], $log->suitableByCategory('2026-12-06'));
        $this->artisan('news:production-report', ['date'=>'2026-12-05', '--summary'=>true])
            ->expectsOutput('1/140 unieke artikelen voor het eerst inhoudelijk geschikt bevonden')
            ->assertSuccessful();
    }

    public function test_source_collection_starts_with_publishers_that_waited_longest(): void
    {
        $base = config('news-feeds.sources.govuk');
        $sources = [];
        foreach (['recent', 'old', 'new'] as $name) {
            $host = $name.'.example.test';
            $sources[$name] = array_replace($base, [
                'name'=>$name, 'hosts'=>[$host], 'landing'=>'https://'.$host.'/news',
                'editorial_markup'=>'government', 'reviewed'=>now()->toDateString(),
            ]);
        }
        config(['news-feeds.sources'=>$sources]);
        DB::table('news_feed_checks')->insert([
            ['status'=>'ok','source_key'=>'recent','checked_at'=>now()->subHours(2),'new_entries'=>0],
            ['status'=>'ok','source_key'=>'old','checked_at'=>now()->subHours(4),'new_entries'=>0],
        ]);
        Http::fake(['*.example.test/*'=>Http::response('<html></html>')]);

        app(\App\Services\NewsFeeds\Pool::class)->collect();

        $this->assertSame(
            ['new.example.test','old.example.test','recent.example.test'],
            Http::recorded()->map(fn ($pair) => parse_url($pair[0]->url(), PHP_URL_HOST))->all(),
        );
    }
    public function test_worker_reports_image_preparation_when_country_is_missing(): void {
        $this->article('sport',image:false,country:'');
        $rows=app(\App\Services\PipelineStatus::class)->snapshot(includeNewsArticles:true)['news_articles'];
        $this->assertSame(4,$rows[0]['step']);
        $this->assertSame('Gekoppeld beeld ontbreekt of is niet meer geldig',$rows[0]['reason']);
    }

    public function test_worker_reports_stale_text_before_image_preparation(): void {
        $article=$this->article();
        $article->update(['news_quality_hash'=>null]);
        $rows=app(\App\Services\PipelineStatus::class)->snapshot(includeNewsArticles:true)['news_articles'];
        $this->assertSame(3,$rows[0]['step']);
        $this->assertSame('Tekstcontrole ontbreekt of is verouderd',$rows[0]['reason']);
    }

    public function test_worker_progress_shows_news_rejection_reason_without_community_content(): void {
        config(['news.gemini_enabled'=>false,'news.gemini_key'=>'old-key']);
        $news = $this->article();
        $news->update(['status'=>'rejected','reason'=>'Geen bevestigde positieve ontwikkeling']);
        $private = $this->article();
        $private->update(['origin'=>'community','status'=>'rejected','reason'=>'Privébeoordeling']);
        \Illuminate\Support\Facades\Cache::put('news-pipeline-gemini:'.$news->id,'suitable',600);

        $rows = app(\App\Services\PipelineStatus::class)->snapshot(includeNewsArticles:true)['news_articles'];

        $this->assertSame([$news->id],array_column($rows,'id'));
        $this->assertSame('rejected',$rows[0]['status']);
        $this->assertNull($rows[0]['gemini']);
        $this->assertSame('Geen bevestigde positieve ontwikkeling',$rows[0]['reason']);
    }

    public function test_disabled_gemini_cannot_send_requests_using_an_old_cached_key(): void
    {
        config(['news.gemini_enabled'=>false,'news.gemini_key'=>'old-key','openai.enabled'=>false]);
        Http::fake();
        try {
            app(\App\Services\GeminiJson::class)->rewritePublicNews('Controleer de bron','Titel','Tekst',[]);
            $this->fail('Gemini had uitgeschakeld moeten zijn.');
        } catch (\App\Services\NewsServiceException $error) {
            $this->assertSame('Gemini is uitgeschakeld.',$error->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_retry_stalled_gives_only_pending_articles_at_the_limit_one_more_attempt(): void {
        $stalled = $this->article();
        $stalled->update(['status'=>'pending','attempts'=>3]);
        $rejected = $this->article();
        $rejected->update(['status'=>'rejected','attempts'=>3]);
        $waiting = $this->article();
        $waiting->update(['status'=>'pending','attempts'=>1]);

        $this->artisan('news:reserve',['--retry-stalled'=>true])->assertSuccessful();

        $this->assertSame(2,$stalled->fresh()->attempts);
        $this->assertSame(3,$rejected->fresh()->attempts);
        $this->assertSame(1,$waiting->fresh()->attempts);
    }

    public function test_retry_negative_since_reopens_only_recent_negative_news_decisions(): void {
        config(['news.use_local_text_ai'=>true,'news.gemini_key'=>'test']);
        $older = $this->article();
        $older->update(['status'=>'rejected','attempts'=>1]);
        $this->travel(20)->minutes();
        $recent = $this->article();
        $recent->update(['status'=>'insufficient','attempts'=>1,'reason'=>'Eerste beoordeling']);

        $this->artisan('news:reserve',['--retry-negative-since'=>'2026-12-05 09:10'])->assertSuccessful();

        $this->assertSame('rejected',$older->fresh()->status);
        $this->assertSame('pending',$recent->fresh()->status);
        $this->assertSame(2,$recent->fresh()->attempts);
    }

    public function test_missed_morning_slots_can_be_recovered_until_ten_pm(): void {
        foreach (['GB'] as $country) {
            for ($i=0; $i<10; $i++) {
                $this->article('games',$country==='NL'?'gamesphere':'govuk',country:$country);
            }
        }
        foreach (range(12,21) as $hour) {
            $this->travelTo(now('Europe/Amsterdam')->setTime($hour,5));
            for ($attempt=0; $attempt<2; $attempt++) {
                $this->artisan('news:publish-stock',['--category'=>'games'])->assertSuccessful();
                $this->assertDatabaseCount('news_publication_slots',$hour-11);
            }
        }
        foreach (['GB'] as $country) {
            $this->assertSame(10,Article::where('status','published')->where('story_country',$country)->count());
        }
    }

    public function test_publication_uses_ten_hourly_slots_per_category(): void {
        foreach(NewsCategoryBalance::CATEGORIES as $category)for($i=0;$i<11;$i++)$this->article($category,$i<6?'gamesphere':'govuk',country:$category!=='games' && $i<7?'NL':'GB');
        $this->travelTo(now()->setTimezone('Europe/Amsterdam')->setTime(2,0));
        $this->artisan('news:publish-stock')->assertSuccessful();
        $this->assertDatabaseCount('news_publication_slots',0);
        $this->travelTo(now()->setTimezone('Europe/Amsterdam')->setTime(7,0));
        for($i=0;$i<10;$i++){
            $this->artisan('news:publish-stock')->assertSuccessful();
            $this->artisan('news:publish-stock')->assertSuccessful();
            $this->travel(1)->hours();
        }
        $this->assertSame(70,DB::table('news_publication_slots')->count());
        $existingSlot=DB::table('news_publication_slots')->where('scheduled_hour',true)->first();
        $this->assertNotNull($existingSlot);
        $this->assertSame(0,DB::table('news_publication_slots')->insertOrIgnore([
            'publication_date'=>$existingSlot->publication_date,'publication_hour'=>$existingSlot->publication_hour,
            'category'=>$existingSlot->category,'scheduled_hour'=>true,'created_at'=>now(),
        ]));
        $this->assertSame(70,Article::where('status','published')->count());
        $this->assertSame(42,Article::where('status','published')->where('story_country','NL')->count());
        $this->assertSame(28,Article::where('status','published')->where('story_country','GB')->count());
        $this->assertSame(7,Article::where('status','news_ready')->count());
        $this->assertSame([],app(DailyNewsStock::class)->closedCategories());
        config(['news_stock.suitable_per_category'=>0]);
        $this->assertCount(7,app(DailyNewsStock::class)->closedCategories());
        app(\App\Services\NewsFeeds\Pool::class)->collect();
        $this->assertSame(0,app(\App\Services\NewsFeeds\OpenNewswire::class)->collect()['found']);
        Http::assertNothingSent();
        $this->travel(1)->days();
        $this->travelTo(now()->setTimezone('Europe/Amsterdam')->setTime(7,0));
        foreach(NewsCategoryBalance::CATEGORIES as $category)for($i=0;$i<10;$i++)$this->article($category,$i<5?'gamesphere':'govuk');
        $this->assertSame([],app(DailyNewsStock::class)->closedCategories());
        $this->artisan('news:publish-stock')->assertSuccessful();
        $this->assertSame(77,DB::table('news_publication_slots')->count());
    }
    public function test_publication_uses_ready_categories_even_when_the_reserve_is_partial(): void {
        $nature=$this->article('nature');
        $sport=$this->article('sport');
        $this->artisan('news:publish-stock')->assertSuccessful();
        $this->assertDatabaseCount('news_publication_slots',2);
        $this->assertSame('published',$nature->fresh()->status);
        $this->assertSame('published',$sport->fresh()->status);
    }

    public function test_only_complete_checked_images_count_as_ready_and_missing_slots_can_retry(): void {
        \Illuminate\Support\Facades\Cache::put('news-stock-release-v1:'.app(DailyNewsStock::class)->day(),true,7200);
        $a=$this->article('games','gamesphere',false);$unchecked=$this->article('sport','govuk',true,false);
        $this->artisan('news:publish-stock')->assertSuccessful();
        $this->assertDatabaseCount('news_publication_slots',0);
        $snapshot=app(DailyNewsStock::class)->snapshot();
        $this->assertSame(0,$snapshot['categories']['games']['ready']);
        $this->assertSame(1,$snapshot['categories']['games']['processing']);
        $a->update(['photo'=>['test_ready'=>true]]);
        $this->artisan('news:publish-stock')->assertSuccessful();
        $this->assertSame('published',$a->fresh()->status);
        $this->assertSame('news_ready',$unchecked->fresh()->status);
        $this->assertSame(9,app(DailyNewsStock::class)->snapshot()['categories']['games']['needed']);
    }
    public function test_publication_prefers_a_less_used_source(): void {
        \Illuminate\Support\Facades\Cache::put('news-stock-release-v1:'.app(DailyNewsStock::class)->day(),true,7200);
        $first=$this->article('games','gamesphere');
        $this->artisan('news:publish-stock',['--category'=>'games'])->assertSuccessful();
        $again=$this->article('games','gamesphere');$different=$this->article('games','govuk');
        $this->travel(1)->hours();
        $this->artisan('news:publish-stock',['--category'=>'games'])->assertSuccessful();
        $this->assertSame('published',$different->fresh()->status);
        $this->assertSame('news_ready',$again->fresh()->status);
    }
    public function test_international_publication_prefers_countries_used_less_across_categories(): void {
        $stock=app(DailyNewsStock::class);
        foreach(['NZ','AU','GB'] as $country){
            $published=$this->article('sport',country:$country);
            $published->update(['status'=>'published']);
            DB::table('news_publication_slots')->insert(['publication_date'=>$stock->day(),
                'publication_hour'=>7,'category'=>'sport','article_id'=>$published->id,'created_at'=>now()]);
            $this->article(country:$country);
        }
        $france=$this->article(country:'FR');

        $this->assertSame($france->id,$stock->next('games')->id);
        $france->update(['status'=>'published']);
        $this->assertSame('NZ',$stock->next('games')->story_country);
    }
    public function test_reserve_does_not_replace_already_published_daily_allowance(): void {
        \Illuminate\Support\Facades\Cache::put('news-stock-release-v1:'.app(DailyNewsStock::class)->day(),true,7200);
        for($i=0;$i<8;$i++)DB::table('news_publication_slots')->insert(['publication_date'=>app(DailyNewsStock::class)->day(),'publication_hour'=>$i,'category'=>'games','created_at'=>now()]);
        $this->article();$this->article();
        $this->mock(\App\Services\NewsImporter::class,fn($m)=>$m->shouldNotReceive('assess'));
        $this->mock(\App\Services\NewsFeeds\Pool::class,fn($m)=>$m->shouldNotReceive('select'));
        $this->artisan('news:reserve',['--category'=>'games'])->assertSuccessful();
        $this->assertSame(0,app(DailyNewsStock::class)->snapshot()['categories']['games']['needed']);
    }
    public function test_source_overlap_names_every_affected_language_and_paragraph(): void
    {
        $source='The volunteers opened the new local library on Saturday with help from residents and the town council.';
        $quality=app(\App\Services\NewsEditorialQuality::class);
        $issues=$quality->sourceOverlap($source,['nl'=>['body'=>[$source]],'en'=>['body'=>['A shorter introduction.',$source]]]);

        $this->assertCount(2,$issues);
        $this->assertStringStartsWith('nl: lange letterlijke passage uit de brontekst in alinea 1',$issues[0]);
        $this->assertStringStartsWith('en: lange letterlijke passage uit de brontekst in alinea 2',$issues[1]);
    }

    public function test_audit_supplies_specific_repair_targets_even_without_a_reason(): void
    {
        $this->mock(LocalAi::class,fn($m)=>$m->shouldReceive('ask')->once()->andReturn([
            'facts_supported'=>false,'same_facts_in_both_languages'=>false,'natural_language'=>true,'reason'=>'',
        ]));
        $a=$this->article(checked:false);
        $this->assertFalse(app(NewsTextAudit::class)->checkStored($a));
        $this->assertStringContainsString('feiten onvoldoende onderbouwd',$a->reason);
        $this->assertStringContainsString('verschillen in feiten',$a->reason);
        $this->assertStringNotContainsString('taal of uitleg onvoldoende',$a->reason);
    }

    public function test_failed_fact_or_language_check_cannot_enter_the_stock(): void {
        foreach(['facts_supported','same_facts_in_both_languages','natural_language'] as $failed){
            $a=$this->article('games','gamesphere',true,false);
            $answer=['facts_supported'=>true,'same_facts_in_both_languages'=>true,'natural_language'=>true,'reason'=>'Controle niet geslaagd.'];$answer[$failed]=false;
            $this->mock(LocalAi::class,fn($m)=>$m->shouldReceive('ask')->once()->andReturn($answer));
            $this->assertFalse(app(NewsTextAudit::class)->checkStored($a));
            $this->assertSame('error',$a->fresh()->status);
            $this->assertFalse(app(DailyNewsStock::class)->ready('games')->contains('id',$a->id));
        }
        Http::assertNothingSent();
    }

    public function test_newsdata_rate_limit_does_not_stop_direct_source_searches(): void
    {
        $this->travelTo(now()->setTimezone('Europe/Amsterdam')->setTime(6,0));
        config(['news-feeds.enabled'=>true,'news_hourly.enabled'=>false,'news.newsdata_key'=>'test-key','news.use_local_text_ai'=>true]);
        $this->mock(\App\Services\Maintenance\StorageUsage::class,fn($mock)=>$mock->shouldReceive('importsAllowed')->twice()->andReturn(true));
        Http::fake(['newsdata.io/*'=>Http::response([],429,['Retry-After'=>'600'])]);
        $pool=$this->mock(\App\Services\NewsFeeds\Pool::class);
        $pool->shouldReceive('select')->with(null,'games',[],null)->once()->andReturnNull();
        $pool->shouldReceive('select')->with(false,'games')->once()->andReturnNull();
        $pool->shouldReceive('select')->with(null,'sport',[],'national')->once()->andReturnNull();

        $this->artisan('news:reserve',['--category'=>'games'])->assertSuccessful();
        $this->assertNotNull(\App\Services\NewsImporter::newsDataRetryAt());
        $this->artisan('news:reserve',['--category'=>'sport'])->assertSuccessful();
        Http::assertSentCount(1);
    }
    public function test_pending_audit_never_approves_and_changed_text_invalidates_approval(): void {
        $a=$this->article('games','gamesphere',true,false);
        $this->mock(LocalAi::class,fn($m)=>$m->shouldReceive('ask')->once()->andThrow(new LocalAiPending));
        try{app(NewsTextAudit::class)->checkStored($a);$this->fail('Expected pending');}catch(LocalAiPending){}
        $this->assertNull($a->fresh()->news_quality_hash);
        $approved=$this->article();$this->assertTrue(app(NewsTextAudit::class)->current($approved));
        $approved->update(['nl'=>array_replace($approved->nl,['title'=>'Een andere kop'])]);
        $this->assertFalse(app(NewsTextAudit::class)->current($approved));
        Http::assertNothingSent();
    }
    public function test_old_background_is_eligible_and_keeps_its_original_source_date(): void {
        \Illuminate\Support\Facades\Cache::put('news-stock-release-v1:'.app(DailyNewsStock::class)->day(),true,3600);
        $article=$this->article();
        $article->update(['source_attribution'=>['source_key'=>'gamesphere','editorial_format'=>'background','original_date'=>'2025-01-01'],
            'published_at'=>'2025-01-01 10:00:00']);
        $this->assertSame(1,app(DailyNewsStock::class)->ready('games')->count());
        $this->artisan('news:publish-stock',['--category'=>'games'])->assertSuccessful();
        $this->assertSame('published',$article->fresh()->status);
        $this->assertSame('2025-01-01',$article->fresh()->source_attribution['original_date']);
        $this->assertSame(now()->timestamp,$article->fresh()->published_at->timestamp);
    }

    public function test_three_places_are_shared_across_categories_and_completed_jobs_resume_even_when_full(): void
    {
        config(['local-ai.model'=>'qwen3:8b','openai.enabled'=>false,'news.gemini_enabled'=>false]);
        $this->mock(\App\Services\Maintenance\StorageUsage::class,fn($m)=>$m->shouldReceive('importsAllowed')->andReturn(true));
        $ai=app(LocalAi::class);
        $seen=[];
        $this->mock(\App\Services\NewsImporter::class,function($m)use(&$seen,$ai){
            $m->shouldReceive('assess')->andReturnUsing(function($article)use(&$seen,$ai){
                $seen[]=$article->category;
                $ai->askOnLaptop('Bron',['id'=>$article->id],['type'=>'OBJECT','properties'=>[]],null,'news',$article->id);
                $article->update(['status'=>'rejected']);
            });
        });
        $tick=fn($cat)=>$this->artisan('news:reserve',['--category'=>$cat,'--refill'=>true])->assertSuccessful();
        foreach (['games','sport','nature','media'] as $cat) {
            $this->article($cat)->update(['status'=>'pending']);
            $tick($cat);
        }
        $this->assertSame(['games','sport','nature'],$seen);
        $job=$ai->claim();
        $ai->complete($job['id'],$job['lease'],[]);
        $tick('media');
        $tick('games');
        $tick('media');
        $this->assertSame(['games','sport','nature','games','media'],$seen);
    }

    public function test_new_selection_leaves_space_for_approved_articles_and_skips_deferred_work(): void
    {
        $slots=app(\App\Services\NewsPreparationSlots::class);
        $fresh=$this->article('sport');
        $fresh->update(['status'=>'pending']);
        foreach (['nature','games','energy'] as $cat) {
            $approved=$this->article($cat);
            $approved->update(['status'=>'pending','news_first_approved_at'=>now()]);
        }
        $this->assertFalse($slots->enter($fresh,'sport',[]));
        \Illuminate\Support\Facades\Cache::put('news-reserve-deferred:'.$approved->id,true,120);
        $this->assertTrue($slots->enter($fresh,'sport',[]));
        $slots->leave('sport');
        $this->assertSame([$fresh->id],array_values($slots->active([])));
        $fresh->update(['status'=>'news_ready']);
        $this->assertCount(1,$slots->active([]));
        $this->assertSame([],$slots->active([$fresh->id]));
    }

    public function test_three_repairs_keep_their_places_until_finished_even_after_cache_flush(): void
    {
        $slots=app(\App\Services\NewsPreparationSlots::class);
        foreach (['nature','sport','games'] as $cat) {
            $a=$this->article($cat);
            $a->update(['status'=>'error','attempts'=>5,'news_first_approved_at'=>now()]);
            $this->assertTrue($slots->enter($a,$cat,[]));
            $slots->leave($cat);
            \Illuminate\Support\Facades\Cache::put('news-reserve-deferred:'.$a->id,true,1800);
        }
        $next=$this->article('media');
        $next->update(['status'=>'pending']);
        $this->assertFalse($slots->enter($next,'media',[]));
        \Illuminate\Support\Facades\Cache::flush();
        $this->travel(4)->hours();
        $this->assertFalse($slots->enter($next,'media',[]));
        $a->update(['status'=>'news_ready']);
        $this->assertFalse($slots->enter($next,'media',[]));
        $this->assertTrue($slots->enter($next,'media',[$a->id]));
        $this->assertCount(3,$slots->active([$a->id]));
    }

    public function test_approved_edit_overtakes_a_new_source_on_the_laptop(): void
    {
        config(['local-ai.model'=>'qwen3:8b','openai.enabled'=>false,'news.gemini_enabled'=>false]);
        $ai=app(LocalAi::class);
        foreach ([false,true] as $approved) {
            $a=$this->article();
            $a->update(['status'=>'pending','news_first_approved_at'=>$approved?now():null]);
            try {
                $ai->askOnLaptop('Controle',['id'=>$a->id],['type'=>'OBJECT','properties'=>[]],null,'news',$a->id);
            } catch (LocalAiPending) {}
        }
        $this->assertSame($a->id,$ai->claim()['article_id']);
    }

    public function test_refill_waits_for_real_jobs_and_resumes_completed_answers_before_new_work(): void
    {
        config(['local-ai.model'=>'qwen3:8b','openai.enabled'=>false,'news.gemini_enabled'=>false]);
        $this->mock(\App\Services\Maintenance\StorageUsage::class,fn($m)=>$m->shouldReceive('importsAllowed')->andReturn(true));
        $this->mock(\App\Services\NewsFeeds\Pool::class,fn($m)=>$m->shouldNotReceive('select'));
        $ai=app(LocalAi::class);
        $seen=[];
        $this->mock(\App\Services\NewsImporter::class,function($m)use(&$seen,$ai){
            $m->shouldReceive('assess')->andReturnUsing(function($article)use(&$seen,$ai){
                $seen[]=$article->id;
                $ai->askOnLaptop('Controleer bron',['id'=>$article->id],['type'=>'OBJECT','properties'=>[]],null,'news',$article->id);
                $article->update(['status'=>'rejected']);
            });
        });
        $ids=[];
        foreach(range(1,4) as $i) {
            $a=$this->article();
            $a->update(['status'=>'pending']);
            $ids[]=$a->id;
        }
        $tick=fn()=>$this->artisan('news:reserve',['--category'=>'games','--refill'=>true])->assertSuccessful();
        for($i=0;$i<4;$i++) {$tick();$this->travel(4)->minutes();}
        $this->assertSame([$ids[3],$ids[2],$ids[1]],$seen);
        $job=$ai->claim();
        $ai->complete($job['id'],$job['lease'],[]);
        $this->travel(4)->minutes();
        $alerts=app(\App\Services\PipelineStatus::class)->snapshot()['alerts'];
        $this->assertStringContainsString('achterstand',implode(' ',$alerts));
        $tick();
        $this->assertSame([$ids[3],$ids[2],$ids[1],$ids[3]],$seen);
        $this->assertSame(0,app(DailyNewsStock::class)->published('games'));
    }

    public function test_daytime_refill_stages_a_candidate_without_publishing_it(): void
    {
        $this->mock(\App\Services\Maintenance\StorageUsage::class,fn($mock)=>$mock->shouldReceive('importsAllowed')->once()->andReturn(true));
        $article=$this->article(image:false,checked:false);
        $article->update(['status'=>'pending']);
        $this->mock(\App\Services\NewsImporter::class,fn($mock)=>$mock
            ->shouldReceive('assess')->once()->withArgs(fn($candidate,$stage,$status)=>
                $candidate->is($article) && $stage===true && $status==='news_ready')
            ->andThrow(new LocalAiPending()));
        $this->artisan('news:reserve',['--category'=>'games'])->assertSuccessful();
        $this->artisan('news:reserve',['--category'=>'games','--refill'=>true])->assertSuccessful();
        $this->assertSame('pending',$article->fresh()->status);
        $this->assertSame(0,app(DailyNewsStock::class)->published('games'));
    }

    public function test_games_without_a_country_can_publish_without_inventing_a_location(): void
    {
        $game=$this->article();
        $game->update(['story_country'=>null]);
        $stock=app(DailyNewsStock::class);
        $this->assertSame('international',$stock->geography($game));
        $this->assertSame(9,$stock->snapshot()['categories']['games']['needed']);
        $this->assertSame($game->id,$stock->next('games')->id);
        $this->artisan('news:publish-stock',['--category'=>'games'])->assertSuccessful();
        $this->assertSame('published',$game->refresh()->status);
        $this->assertNull($game->story_country);
    }

    public function test_approved_article_keeps_its_place_after_attempt_limit_and_age_cutoff(): void
    {
        $article = $this->article('people', image:false);
        $article->update([
            'status'=>'pending', 'attempts'=>9, 'published_at'=>now()->subDays(90),
            'news_first_approved_at'=>now()->subDays(20), 'news_first_approved_category'=>'people',
        ]);
        $this->mock(\App\Services\Maintenance\StorageUsage::class, fn ($mock) =>
            $mock->shouldReceive('importsAllowed')->once()->andReturn(true));
        $this->mock(\App\Services\NewsImporter::class, fn ($mock) =>
            $mock->shouldReceive('assess')->once()->withArgs(fn ($selected, $stage, $status) =>
                $selected->id === $article->id && $stage && $status === 'news_ready'));
        $this->artisan('news:reserve', ['--category'=>'people', '--refill'=>true])->assertSuccessful();
        $row = collect(app(\App\Services\PipelineStatus::class)->snapshot(includeNewsArticles:true)['news_articles'])
            ->firstWhere('id', $article->id);
        $this->assertSame(2, $row['step']);
    }

    public function test_unknown_country_can_publish_in_an_international_slot(): void
    {
        $article = $this->article('people', country:'');
        $stock = app(DailyNewsStock::class);
        $this->assertNull($stock->readinessBlocker($article));
        $this->assertSame('international', $stock->geography($article));
        $this->assertSame($article->id, $stock->next('people')->id);
        $this->artisan('news:publish-stock', ['--category'=>'people'])->assertSuccessful();
        $this->assertSame('published', $article->fresh()->status);
        $this->assertSame('', $article->fresh()->story_country);
        $this->assertSame(['national'=>7, 'international'=>2], $stock->remainingByGeography('people'));
    }

    public function test_refill_skips_pending_candidates_for_an_already_full_country_group(): void
    {
        $this->mock(\App\Services\Maintenance\StorageUsage::class,fn($mock)=>$mock->shouldReceive('importsAllowed')->once()->andReturn(true));
        $day=app(DailyNewsStock::class)->day();
        foreach (range(0,2) as $hour) {
            $published=$this->article('sport',country:'GB');
            DB::table('news_publication_slots')->insert(['publication_date'=>$day,
                'publication_hour'=>$hour,'category'=>'sport','article_id'=>$published->id,'created_at'=>now()]);
            $published->update(['status'=>'published']);
        }
        $needed=$this->article('sport',country:'NL');
        $unneeded=$this->article('sport',country:'GB');
        $needed->update(['status'=>'pending']);
        $unneeded->update(['status'=>'pending']);
        $this->mock(\App\Services\NewsImporter::class,fn($mock)=>$mock->shouldReceive('assess')->once()
            ->withArgs(fn($article)=>$article->is($needed))->andThrow(new LocalAiPending()));
        $this->artisan('news:reserve',['--category'=>'sport','--refill'=>true])->assertSuccessful();
    }

    public function test_refill_prioritises_the_largest_geographic_shortfall_when_both_groups_need_stock(): void
    {
        $this->mock(\App\Services\Maintenance\StorageUsage::class,fn($mock)=>$mock->shouldReceive('importsAllowed')->once()->andReturn(true));
        $published=$this->article('sport',country:'GB');
        $published->update(['status'=>'published']);
        DB::table('news_publication_slots')->insert(['publication_date'=>app(DailyNewsStock::class)->day(),
            'publication_hour'=>8,'category'=>'sport','article_id'=>$published->id,'created_at'=>now()]);
        $national=$this->article('sport',country:'NL');
        $national->update(['status'=>'pending']);
        $this->article('sport',country:'GB')->update(['status'=>'pending']);

        $this->mock(\App\Services\NewsImporter::class,fn($mock)=>$mock->shouldReceive('assess')->once()
            ->withArgs(fn($article)=>$article->is($national))->andThrow(new LocalAiPending()));
        $this->artisan('news:reserve',['--category'=>'sport','--refill'=>true])->assertSuccessful();
    }

    public function test_untagged_sources_route_sustainability_and_game_development_stories_to_the_right_stock(): void
    {
        $pool=app(\App\Services\NewsFeeds\Pool::class);
        $this->assertSame('sport',$pool->categoryForSource('utrecht','Vrijwilligers openen sportpark',''));
        $this->assertSame('media',$pool->categoryForSource('utrecht','Buurt geniet van cabaret in de bibliotheek',''));
        $this->assertSame('games',$pool->categoryForSource('utrecht','Gamefestival in het park',''));
        $this->assertSame('people',$pool->categoryForSource('utrecht','Maatjesproject voor jongeren',''));
        $this->assertSame('energy',$pool->categoryForSource('untagged','Repair cafés help neighbours fix old appliances',''));
        $this->assertSame('energy',$pool->categoryForSource('untagged','Low-carbon construction turns demolition waste into new walls',''));
        $this->assertSame('games',$pool->categoryForSource('untagged','New game engine improves access for independent developers',''));
    }

    public function test_night_stock_reports_tomorrows_shortfall_by_geography(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-05 22:00','Europe/Amsterdam'));
        for($i=0;$i<6;$i++)$this->article(country:'GB');

        $snapshot=app(DailyNewsStock::class)->snapshot();
        $this->assertSame('2026-12-06',$snapshot['preparation_date']);
        $this->assertSame(['national'=>0,'international'=>6],$snapshot['categories']['games']['ready_by_geography']);
        $this->assertSame(['any'=>4],$snapshot['categories']['games']['needed_for_preparation']);
    }

    public function test_production_report_counts_live_countries_and_elapsed_slots(): void
    {
        config(['news-feeds.strict_publisher_rights'=>false]);
        $national=$this->article(country:'NL');
        $international=$this->article(country:'BE');
        $hidden=$this->article(country:'US');
        foreach ([$national,$international,$hidden] as $article) $article->update(['status'=>'published']);
        $hidden->update(['hidden_at'=>now()]);
        foreach ([$national,$international,$hidden] as $i=>$article) {
            DB::table('news_publication_slots')->insert(['publication_date'=>'2026-12-05',
                'publication_hour'=>$i===2?8:7,'category'=>'games','article_id'=>$article->id,'created_at'=>now()]);
        }
        $storage = sys_get_temp_dir().'/news-report-'.bin2hex(random_bytes(8));
        mkdir($storage.'/logs', 0700, true);
        $this->app->useStoragePath($storage);
        $file = app(\App\Services\NewsProductionLog::class)->path('2026-12-05');
        $this->beforeApplicationDestroyed(function () use ($file, $storage) {
            unlink($file);
            rmdir($storage.'/logs');
            rmdir($storage);
        });
        foreach ([$national,$hidden] as $article) {
            foreach ([1,1,2,null] as $job) {
                file_put_contents($file, json_encode(['event'=>'tekstherstel','article_id'=>$article->id,
                    'job_id'=>$job ? $article->id*10+$job : null,'status'=>$job?'completed':'approved']).PHP_EOL, FILE_APPEND);
            }
        }
        $this->artisan('news:production-report',['date'=>'2026-12-05','--summary'=>true])
            ->expectsOutputToContain('2/70 live')
            ->expectsOutputToContain('4 afgeronde opdrachten voor 2 artikelen')
            ->expectsOutputToContain('2 artikelen, waarvan 1 die dag live')
            ->expectsOutputToContain("Herhaald herstel #{$national->id} · 2 opdrachten · live")
            ->expectsTable(['Categorie','Live','NL','Internationaal','Waarvan land onbekend','Tekort','Gemiste uren','Meer dan één'],
                collect(NewsCategoryBalance::CATEGORIES)->map(fn($category)=>$category==='games'
                    ? [$category,2,1,1,0,8,'08:00','07:00'] : [$category,0,0,0,0,10,'07:00, 08:00','–'])->all())
            ->assertSuccessful();
    }

    public function test_daytime_tick_publishes_before_refilling_the_category(): void
    {
        $article = $this->article('people');
        $this->mock(\App\Services\Maintenance\StorageUsage::class, function ($mock) use ($article) {
            $mock->shouldReceive('importsAllowed')->once()->andReturnUsing(function () use ($article) {
                $this->assertSame('published', $article->fresh()->status);
                return false;
            });
        });

        $this->artisan('news:publish-stock', ['--category'=>'people', '--refill'=>true])->assertSuccessful();
        $this->assertDatabaseHas('news_publication_slots', ['article_id'=>$article->id, 'category'=>'people']);
    }

    public function test_daytime_tick_still_refills_after_publication_fails(): void
    {
        $article = $this->article('people');
        $this->mock(\App\Services\NewsDuplicates::class, function ($mock) {
            $mock->shouldReceive('hideIfDuplicate')->once()->andThrow(new \RuntimeException('Test publication failure'));
        });
        $this->mock(\App\Services\Maintenance\StorageUsage::class, function ($mock) {
            $mock->shouldReceive('importsAllowed')->once()->andReturn(false);
        });

        $this->artisan('news:publish-stock', ['--category'=>'people', '--refill'=>true])
            ->assertExitCode(1);
        $this->assertSame('news_ready', $article->fresh()->status);
        $this->assertDatabaseMissing('news_publication_slots', ['article_id'=>$article->id]);
    }

    public function test_daily_schedule_replaces_hourly_imports(): void {
        $schedule=new \Illuminate\Console\Scheduling\Schedule('UTC');\Illuminate\Support\Facades\Schedule::swap($schedule);
        require base_path('routes/console.php');$events=collect($schedule->events());
        $publish=$events->filter(fn($e)=>str_contains($e->command??'','news:publish-stock'));
        $refill=$events->filter(fn($e)=>str_contains($e->command??'','news:publish-stock --refill'));
        $repair=$events->filter(fn($e)=>str_contains($e->command??'','news:reserve --repair-approved'));
        $prepare=$events->filter(fn($e)=>str_contains($e->command??'','news:reserve') && !str_contains($e->command,'--refill') && !str_contains($e->command,'--repair-approved'));
        $this->assertCount(7,$repair);
        $this->assertCount(7,$publish);
        $this->assertCount(7,$prepare);
        $this->assertCount(7,$refill);
        foreach (range(0,23) as $hour) {
            $at=now('Europe/Amsterdam')->setTime($hour,0);
            foreach ($publish as $event) {
                $this->assertSame($hour>=7 && $hour<=21,(new \Cron\CronExpression($event->expression))->isDue($at,$event->timezone));
            }
            foreach ($prepare as $event) {
                $this->assertSame($hour>=22 || $hour<7,(new \Cron\CronExpression($event->expression))->isDue($at,$event->timezone));
            }
            foreach ($refill as $event) {
                foreach ([0,1,2] as $minute) {
                    $this->assertSame($hour>=7 && $hour<=21,(new \Cron\CronExpression($event->expression))->isDue($at->copy()->addMinutes($minute),$event->timezone));
                }
            }
        }
        $this->assertFalse($events->contains(fn($e)=>str_contains($e->command??'','news:hourly')));
    }
}
