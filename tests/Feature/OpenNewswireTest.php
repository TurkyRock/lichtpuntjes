<?php
namespace Tests\Feature;

use App\Services\NewsFeeds\{OpenNewswire,Rights};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Tests\TestCase;

class OpenNewswireTest extends TestCase
{
    use RefreshDatabase;

    public function test_hourly_round_rotates_light_topics_and_reports_the_actual_query(): void
    {
        config(['cache.default'=>'array']);
        Http::fake([OpenNewswire::ENDPOINT.'*'=>Http::response(['results'=>[]])]);
        $this->travelTo(now()->startOfDay());
        $seen=[];
        $rounds=max(array_map('count',OpenNewswire::SEARCHES));
        for ($round=0; $round<$rounds; $round++) {
            app(OpenNewswire::class)->collect();
            foreach (OpenNewswire::SEARCHES as $category=>$terms) {
                $term=cache('news-source-wire:'.$category)['term'];
                $seen[$category][]=$term;
                Http::assertSent(fn($request)=>$request['search']===$term && $request['languages']==='en,nl');
            }
            $this->travel(1)->hours();
        }
        Http::assertSentCount($rounds*count(OpenNewswire::SEARCHES));
        foreach (OpenNewswire::SEARCHES as $category=>$terms) $this->assertEqualsCanonicalizing($terms,array_values(array_unique($seen[$category])));
        $this->assertContains('vriendschap',$seen['people']);
        $this->assertContains('funny animals',$seen['nature']);
        $this->assertContains('beter slapen',$seen['science']);
    }

    public function test_wire_labels_cannot_approve_an_unknown_publisher_or_replace_original_text(): void
    {
        $url='https://www.utrecht.nl/nieuws/nieuwsbericht-gemeente-utrecht/test-wire';
        Http::fake([OpenNewswire::ENDPOINT.'*'=>Http::response(['results'=>[
            ['link'=>'https://unknown.example/news','feed'=>['license'=>['name'=>'CC BY 4.0']]],
            ['link'=>$url,'title'=>'A title from the aggregator'],
        ]])]);
        $this->mock(Rights::class,fn($mock)=>$mock->shouldReceive('original')->once()->with($url)->andReturn([
            'title'=>'Sport brengt buurtbewoners samen','body'=>'Het originele bericht van de uitgever.',
            'author'=>'Gemeente Utrecht','published_at'=>now(),'attribution'=>[],
        ]));
        $result=app(OpenNewswire::class)->collect();
        $this->assertSame(1,$result['queued']);
        $this->assertSame(['unknown.example'],$result['unverified_hosts']);
        $this->assertDatabaseCount('news_feed_entries',1);
        $this->assertSame('Sport brengt buurtbewoners samen',DB::table('news_feed_entries')->value('title'));
    }

    public function test_wire_stops_cleanly_when_provider_denies_access(): void
    {
        Http::fake([OpenNewswire::ENDPOINT.'*'=>Http::response([],403)]);
        $this->assertSame(1,app(OpenNewswire::class)->collect()['errors']);
        Http::assertSentCount(1);
        $this->assertDatabaseCount('news_feed_entries',0);
    }
}
