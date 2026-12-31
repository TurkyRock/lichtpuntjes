<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\Article;
use App\Models\User;
use App\Support\StorySeo;
class PublicSeoTest extends TestCase {
 use RefreshDatabase;
 protected function setUp():void {
  parent::setUp();
  config(['news-feeds.sources.fixture'=>['hosts'=>['example.org'],'paths'=>['/'],'automatic'=>true,'commercial_reuse'=>true,'adaptations'=>true,'license'=>'CC BY','policy'=>'https://example.org/policy','reviewed'=>now()->toDateString()]]);
 }
 private function article(array $fields=[]):Article{return Article::create(array_merge(['fingerprint'=>bin2hex(random_bytes(16)),'origin'=>'news','status'=>'published','source_title'=>'Original','source_name'=>'The original publisher','source_attribution'=>['source_key'=>'fixture','verified_item'=>true,'author'=>'Test','text_hash'=>hash('sha256',''),'original_url'=>'https://example.org/original'],'source_url'=>'https://example.org/original','category'=>'nature','published_at'=>now(),'nl'=>['title'=>'Een mooi verhaal','teaser'=>'Een fijne Nederlandse introductie','body'=>['De inhoud staat rechtstreeks in de HTML.']],'en'=>['title'=>'A lovely story','teaser'=>'A warm English introduction','body'=>['The story is available directly in the HTML.']],'photo'=>['url'=>'/images/test.png','description'=>'Een illustratie','generated'=>true]],$fields));}
 public function test_existing_footnote_marker_does_not_invalidate_the_explanation(): void
 {
  $nl = ['body'=>['De Game Jam* begint zaterdag.'], 'explanations'=>[
   ['term'=>'Game Jam', 'explanation'=>'Een kort evenement waarbij deelnemers een spel maken.'],
  ]];
  $result = StorySeo::readerText($nl);
  $this->assertSame($nl['body'], $result['body']);
  $this->assertSame($nl['explanations'], $result['explanations']);
  $issues = app(\App\Services\NewsEditorialQuality::class)->issues(['nl'=>$nl, 'en'=>[]]);
  $this->assertNotContains('nl: '.\App\Services\NewsEditorialQuality::MISSING_ANCHOR, $issues);
 }

 public function test_story_has_server_rendered_text_metadata_source_and_no_analytics():void {
  $a=$this->article();$r=$this->get(StorySeo::path($a))->assertOk()->assertSee('De inhoud staat rechtstreeks in de HTML.')->assertSee('https://example.org/original',false)->assertSee('rel="canonical"',false)->assertSee('hreflang="en"',false)->assertSee('application/ld+json',false)->assertDontSee('lichtpuntAnalyticsConfig');
  $this->assertStringNotContainsString('noindex',(string)$r->headers->get('X-Robots-Tag'));
  $this->assertStringContainsString('class="article-page"',$r->getContent());
 }
 public function test_photo_summary_actions_and_credits_are_rendered_in_reading_order():void {
  $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-01 12:00:00'));
  $url='https://projects.research-and-innovation.ec.europa.eu/en/horizon-magazine/healing-wounds-and-reducing-waste-creating-bandages-future';
  $text='Brontekst voor de rechtencontrole.';
  $a=$this->article(['source_url'=>$url,'source_description'=>$text,
   'source_attribution'=>['source_key'=>'horizon','author'=>'Originele auteur','verified_item'=>true,'original_url'=>$url,
    'original_title'=>'Original story','license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/','text_hash'=>hash('sha256',$text)],
   'nl'=>['title'=>'Nieuw verband in ontwikkeling','teaser'=>'Een onderzoek naar verband.',
    'body'=>array_fill(0,3,str_repeat('De onderzoekers toetsen de eigenschappen van het nieuwe materiaal. ',9)),
    'explanations'=>[['term'=>'nieuwe materiaal','explanation'=>'Het materiaal waarvan het verband is gemaakt.']]],
  ]);
  $this->get(StorySeo::path($a))->assertOk()->assertSeeInOrder([
   'class="article-photo newspaper-photo"','class="newspaper-photo-label"','class="newspaper-title"',
   '<h2>Verband dat kan afbreken</h2>','<h2>Van bierresten tot flexibele netjes</h2>',
   '<h2>Veiligheid en werking testen</h2>','id="article-heart"','class="newspaper-credits"',
   'Originele auteur','CC BY 4.0',
  ],false);
  $this->get(StorySeo::path($a))->assertOk()->assertSeeInOrder([
   'het nieuwe materiaal*','<em>* nieuwe materiaal — Het materiaal waarvan het verband is gemaakt.</em>','class="sourcebox"',
  ],false);
 }
 public function test_explanations_mark_only_the_first_matching_phrase():void {
  $text=['body'=>['Een spelengine helpt makers. De spelengine is vrij beschikbaar.'],
   'explanations'=>[
    ['term'=>'spelengine','explanation'=>'Software om spellen mee te bouwen.'],
    ['term'=>'spel','explanation'=>'Een activiteit met spelregels.'],
   ]];
  $reader=\App\Support\StorySeo::readerText($text);
  $this->assertSame(['Een spelengine* helpt makers. De spelengine is vrij beschikbaar.'],$reader['body']);
  $this->assertSame([$text['explanations'][0]],$reader['explanations']);
 }

 public function test_summary_headings_follow_word_count_and_skip_copied_openings():void {
  $article=new Article(['nl'=>['title'=>'Een ontwikkeling','body'=>array_fill(0,3,'Een korte alinea.'),'headings'=>['Eerste kop','Tweede kop','Derde kop']]]);
  $this->assertSame([1=>'Tweede kop'],StorySeo::summaryHeadings($article,'nl'));
  $article->nl=['title'=>'Een ontwikkeling',
   'body'=>array_fill(0,3,str_repeat('De onderzoekers verrichten verschillende metingen. ',8)),
   'headings'=>['','De onderzoekers verrichten verschillende metingen','De resultaten']];
  $this->assertSame([2=>'De resultaten'],StorySeo::summaryHeadings($article,'nl'));
 }
 public function test_long_news_summary_needs_a_renderable_subheading_after_the_opening():void {
  $article=new Article(['origin'=>'news']);
  $body=array_fill(0,2,str_repeat('De onderzoekers verrichten verschillende metingen. ',11));
  $text=['nl'=>['title'=>'Een ontwikkeling','body'=>$body,'headings'=>['De proefopstelling','']]];
  $quality=new \App\Services\NewsEditorialQuality();
  $issue='nl: geef een latere alinea een kort, inhoudelijk tussenkopje';
  $this->assertContains($issue,$quality->issues($text,$article));
  $text['nl']['headings']=['','De proefopstelling'];
  $this->assertNotContains($issue,$quality->issues($text,$article));
  $article->nl=$text['nl'];
  $this->assertSame([1=>'De proefopstelling'],StorySeo::summaryHeadings($article,'nl'));
 }
 public function test_a_brief_summary_can_show_a_heading_for_a_definition():void {
  $article=new Article(['nl'=>[
   'title'=>'Onderzoekers meten hoe droog planten zijn',
   'body'=>['Een nieuw meetinstrument volgt hoe droog planten zijn.','Met vegetatievocht bedoelen de onderzoekers hoeveel water er in levende planten zit.'],
   'headings'=>['','Wat betekent dat?'],
  ]]);
  $this->assertSame([1=>'Wat betekent dat?'],StorySeo::summaryHeadings($article,'nl'));
 }
 public function test_highlights_are_excluded_from_the_homepage_and_feed_pagination():void {
  $author=User::factory()->create();
  $featured=$this->article(['origin'=>'community','author_id'=>$author->id]);
  $other=$this->article(['origin'=>'community','author_id'=>$author->id,'nl'=>['title'=>'Ander lichtpuntje','teaser'=>'Een ander verhaal','body'=>['Een andere samenvatting.']]]);
  $this->mock(\App\Services\DailySpotlight::class,fn($mock)=>$mock->shouldReceive('highlights')->andReturn([['kind'=>'daily','article'=>$featured]]));
  $this->get('/')->assertOk()->assertSee('data-feature-card="'.$featured->id.'"',false)
   ->assertDontSee('data-read="'.$featured->id.'"',false)->assertSee('data-read="'.$other->id.'"',false);
  $this->getJson('/news/feed?exclude[]='.$featured->id)->assertOk()
   ->assertJsonPath('pagination.total',1)->assertJsonPath('articles.0.id',(string)$other->id);
 }
 public function test_language_is_determined_by_url_even_with_other_session_language():void {
  $a=$this->article();$this->withSession(['lichtpunt_locale'=>'nl'])->get(StorySeo::path($a,'en'))->assertOk()->assertSee('<html lang="en">',false)->assertSee('The story is available directly in the HTML.')->assertSee('href="'.StorySeo::path($a).'"',false);
  $this->withSession(['lichtpunt_locale'=>'en'])->get('/')->assertSee('<html lang="nl">',false);
  $this->get('/en')->assertOk()->assertSee('Your daily dose of positivity.',false);
 }
 public function test_old_links_and_changed_slugs_redirect_without_losing_story():void {
  $a=$this->article();$this->get('/?story='.$a->id.'&lang=en')->assertRedirect(StorySeo::path($a,'en'))->assertStatus(301);
  $this->get('/nl/lichtpuntjes/'.$a->id.'/old-title')->assertRedirect(StorySeo::path($a))->assertStatus(301);
  $this->get('/?lang=en')->assertRedirect('/en')->assertStatus(301);
 }
 public function test_drafts_missing_stories_and_suspended_community_authors_are_not_public():void {
  $a=$this->article(['status'=>'draft']);$this->get(StorySeo::path($a))->assertNotFound()->assertHeader('X-Robots-Tag','noindex');
  $this->get('/nl/lichtpuntjes/999/missing')->assertNotFound();
  $u=User::forceCreate(['name'=>'Hidden','email'=>'hidden@example.com','password'=>'TestPassword123','is_suspended'=>true]);$a=$this->article(['origin'=>'community','author_id'=>$u->id]);$this->get(StorySeo::path($a))->assertNotFound();
  $xml=$this->get('/sitemap.xml')->assertOk()->streamedContent();$this->assertStringNotContainsString('/nl/lichtpuntjes/',$xml);
 }
 public function test_initial_cards_category_links_and_pagination_are_in_html():void {
  for($i=0;$i<13;$i++)$this->article(['source_title'=>"Original $i",'nl'=>['title'=>"Een mooi verhaal $i",'teaser'=>'Een fijne introductie','body'=>["Verhaal $i."]],'en'=>['title'=>"Story $i",'teaser'=>'A lovely introduction','body'=>["Story $i."]]]);$r=$this->get('/')->assertOk()->assertSee('Een mooi verhaal')->assertSee('/nl/onderwerp/nature',false)->assertSee('?page=2',false);
  $this->get('/nl/onderwerp/nature?page=2')->assertOk()->assertSee('Pagina 2')->assertSee('rel="canonical"',false);
  $this->get('/nl/onderwerp/nature?page=999')->assertRedirect('/nl/onderwerp/nature?page=2');
 }
 public function test_json_markup_escapes_untrusted_story_text():void {
  $a=$this->article(['nl'=>['title'=>'</script><script>alert(1)</script>','teaser'=>'A "quote"','body'=>['<img src=x onerror=alert(1)>']]]);
  $r=$this->get(StorySeo::path($a))->assertOk();$this->assertStringNotContainsString('<script>alert(1)</script>',$r->getContent());$r->assertSee('&lt;img src=x onerror=alert(1)&gt;',false);
 }
 public function test_sitemap_uses_configured_domain_not_request_host_and_robots_is_dynamic():void {
  config(['app.url'=>'https://newdomain.example']);$a=$this->article();$xml=$this->get('/sitemap.xml')->assertOk()->streamedContent();$this->assertStringContainsString(StorySeo::absolute(StorySeo::path($a)),$xml);$this->assertStringContainsString('hreflang="en"',$xml);$this->assertNotFalse(simplexml_load_string($xml));
  $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: https://newdomain.example/sitemap.xml',false);
  $this->get('/inloggen')->assertHeader('X-Robots-Tag','noindex');
 }
}
