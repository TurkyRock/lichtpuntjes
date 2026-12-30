<?php
namespace App\Services\NewsFeeds;

use App\Models\Article;
use Illuminate\Support\Facades\{Cache,DB};

class Pool
{
    public function approved(array $source):bool {
        try{return ($source['automatic']??false) && !empty($source['commercial_reuse']) && !empty($source['adaptations']) && !empty($source['policy']) && !empty($source['license']) && \Carbon\CarbonImmutable::parse($source['reviewed'])->addDays(90)->isFuture();}
        catch(\Throwable $e){return false;}
    }
    public function collect():void {
        $closed=config('news_stock.enabled')?app(\App\Services\DailyNewsStock::class)->closedCategories():[];
        if (count($closed)===count(\App\Services\NewsCategoryBalance::CATEGORIES)) return;
        $this->refreshDutchCategories();
        $sources = config('news-feeds.sources', []);
        $lastChecks = DB::table('news_feed_checks')->whereIn('source_key', array_keys($sources))
            ->pluck('checked_at', 'source_key');
        // If a round is interrupted, begin the next one with publishers that waited longest.
        $sourceKeys = array_keys($sources);
        usort($sourceKeys, fn (string $left, string $right) =>
            ($lastChecks[$left] ?? '') <=> ($lastChecks[$right] ?? ''));
        foreach ($sourceKeys as $key) {
            $source = $sources[$key];
            if (!($source['automatic']??false)) continue;
            if (in_array($source['category']??null,$closed,true)) continue;
            if(!config('news_stock.enabled') && !\App\Support\NewsImportWindow::isOpen())return;
            $lastChecked = $lastChecks[$key] ?? null;
            if ($lastChecked && \Carbon\CarbonImmutable::parse($lastChecked)->gt(now()->subMinutes(55))) continue;
            $check=['checked_at'=>now(),'new_entries'=>0];
            try{
                if(!$this->approved($source))throw new \RuntimeException('Rechtencontrole verlopen; bron gepauzeerd.');
                Cache::put('news-source-active',['key'=>$key,'started_at'=>now()->toIso8601String()],now()->addMinutes(3));
                $reader=app(FeedReader::class);
                $entries=[];
                if (isset($source['landing'])) {
                    $publisher=app(PublisherArticles::class);
                    try {$urls=$publisher->discover($source);}
                    catch (\Exception $e) {
                        if (!isset($source['feed'])) throw $e;
                        $urls=[];
                    }
                    $available=function(string $url) use ($key): bool {
                        $hash=hash('sha256',$url);
                        return !Cache::has('news-source-link-recheck:'.$key.':'.$hash)
                            && !DB::table('news_feed_entries')->where('url_hash',$hash)->exists();
                    };
                    foreach ($this->discoveryOrder($urls,$available) as $url) {
                        $hash=hash('sha256',$url);
                        $deferred='news-source-link-recheck:'.$key.':'.$hash;
                        try {$item=$publisher->read($url,$source);}
                        catch (\Exception) {Cache::put($deferred,true,now()->addHours(4));continue;}
                        if (!$item || $item['published_at']->isFuture() || $item['published_at']->lt(now()->subDays(config('news_stock.enabled')?(int)config('news_stock.background_source_days',365):30))) {
                            Cache::put($deferred,true,now()->addHours(12));
                            continue;
                        }
                        $entries[]=array_intersect_key($item,array_flip(['url','title','body','author','published_at']));
                    }
                }
                if (isset($source['feed'])) {
                    try {$entries=[...$entries,...$reader->parse($reader->download($source['feed'],$source),$source)];}
                    catch (\Exception $e) {if (!$entries) throw $e;}
                    foreach ($source['topic_feeds']??[] as $feed) {
                        try {$entries=[...$entries,...$reader->parse($reader->download($feed,$source),$source)];}
                        catch (\Exception) {}
                    }
                }
                foreach($entries as $entry){
                    $entry['author']=mb_substr($entry['author']??'',0,250);
                    $entry['title']=mb_substr($entry['title'],0,1000);
                    $entry['body']=mb_substr($entry['body'],0,12000);
                    $regions=$source['regions']??[];
                    $titlePlaces=[];
                    foreach ($source['regional_title_places']??[] as $label=>$place) {
                        $label=is_string($label)?$label:$place;
                        if (preg_match('/(?<![\pL\pN])'.preg_quote($label,'/').'(?![\pL\pN])/iu',$entry['title'])) {
                            $titlePlaces=[...$titlePlaces,...(array)$place];
                        }
                    }
                    $regions=[...$regions,...Regions::fromPlaces($titlePlaces)];
                    $places=[...($source['places']??[]),...$titlePlaces];
                    // A regional pool is based on explicit province names in source text, not the publisher's office.
                    if($key==='rijksoverheid')foreach(Regions::ALL as $r=>$name)if(preg_match('/(?<![\pL])'.preg_quote($name,'/').'(?![\pL])/iu',$entry['title'].' '.$entry['body']))$regions[]=$r;
                    if (!empty($source['province_in_title'])) {
                        foreach (Regions::ALL as $region=>$name) {
                            if (preg_match('/(?<![\pL])'.preg_quote($name,'/').'(?![\pL])/iu',$entry['title'])) $regions[]=$region;
                        }
                    }
                    $category=$this->categoryForSource($key,$entry['title'],$entry['body']);
                    if (in_array($category,$closed,true)) continue;
                    if ($key==='frontiers-computer-science' && $category!=='games') continue;
                    $check['new_entries']+=DB::table('news_feed_entries')->insertOrIgnore($entry+[
                        'source_key'=>$key,'url_hash'=>hash('sha256',$entry['url']),'category'=>$category,
                        'regions'=>json_encode(array_values(array_unique($regions))),'places'=>json_encode(array_values(array_unique($places))),
                        'created_at'=>now(),'updated_at'=>now(),
                    ]);
                }
                $check+=['succeeded_at'=>now(),'status'=>'ok','message'=>count($entries).' kandidaten gelezen; '.$check['new_entries'].' nieuw toegevoegd aan wachtrij.'];
            }catch(\Throwable $e){
                $message=$e instanceof \RuntimeException && preg_match('/^(Bron HTTP \d{3}\.|Geen geldige RSS|Bronadres|Feed te groot|Onveilige XML|Rechtencontrole)/',$e->getMessage())?$e->getMessage():'Bron tijdelijk niet bereikbaar; volgende ronde opnieuw.';
                $check+=['status'=>'error','message'=>mb_substr($message,0,250)];
            }
            DB::table('news_feed_checks')->updateOrInsert(['source_key'=>$key],$check);
            if((Cache::get('news-source-active')['key']??null)===$key)Cache::forget('news-source-active');
        }
        DB::table('news_feed_entries')->where('published_at','<',now()->subDays(config('news_stock.enabled')?(int)config('news_stock.background_source_days',365):30))->where('status','queued')->delete();
    }
    // Keep the first three fresh links. Give two later stories a chance before
    // the five-page budget runs out. The original page still determines eligibility.
    public function discoveryOrder(array $urls, callable $available): array
    {
        $fresh=$priority=$fallback=[];
        foreach (array_unique($urls) as $url) {
            if (count($fresh)<3) {
                if ($available($url)) $fresh[]=$url;
                continue;
            }
            $slug=basename((string)parse_url($url,PHP_URL_PATH));
            $title=str_replace(['-','_'],' ',rawurldecode($slug));
            $preferred=\App\Services\NewsEditorialQuality::topicRank($title)<=1
                || in_array($this->localTopic($title),['games','media','sport'],true);
            if (!$preferred && count($fallback)>=2) continue;
            if (!$available($url)) continue;
            if ($preferred) $priority[]=$url;
            else $fallback[]=$url;
            if (count($priority)===2) break;
        }
        return array_slice(array_merge($fresh,$priority,$fallback),0,5);
    }

    private function refreshDutchCategories(): void
    {
        $sources=collect(config('news-feeds.sources',[]))->filter(fn($source)=>
            preg_match('/^nl(?:[-_]|$)/i',$source['language']??'') && empty($source['category']) && $this->approved($source));
        if ($sources->isEmpty()) return;
        DB::table('news_feed_entries')->whereIn('source_key',$sources->keys())->where('status','queued')
            ->select(['id','source_key','title','category'])->selectRaw('SUBSTR(body,1,320) AS lead')->chunkById(100,function($entries){
                foreach ($entries as $entry) {
                    $category=$this->localTopic($entry->title);
                    if (!$category && $entry->category==='science') {
                        $category=$this->lightTopic($entry->title) ?? $this->lightTopic((string)$entry->lead);
                    }
                    if (!$category || $category===$entry->category) continue;
                    DB::table('news_feed_entries')->where('id',$entry->id)->where('status','queued')
                        ->where('category',$entry->category)->update(['category'=>$category,'updated_at'=>now()]);
                }
            });
    }

    private function localTopic(string $title): ?string
    {
        return match (true) {
            (bool)preg_match('/\b(?:schaatser|schaatsster|voetballer|voetbalster|tennisser|tennisster|basketballer|basketbalster|paralympiër|olympiër|topsporter)s?\b/iu',$title) => 'sport',
            (bool)preg_match('/\b(?:acteur|actrice|filmregisseur|filmmaker|cabaretier|zanger|zangeres)(?:s|sen)?\b/iu',$title) => 'media',
            (bool)preg_match('/\b(?:serious request|inzamelingsactie|benefietactie|komt in actie voor|komen in actie voor|geld op voor|vrijwilligersprijs|stedelijke onderscheiding voor|gratis reparatie|buren helpen elkaar)\b/iu',$title) => 'people',
            (bool)preg_match('/\b(?:gamejam|gamebeurs|gamefestival|gameontwikkelaar|gameclub|computerspel|videospel|game-engine|gamingtoernooi|esport)s?\b/iu',$title) => 'games',
            (bool)preg_match('/\b(?:sportpark|sportclub|sporthal|sportvereniging|sportdag|sportveld|sporttoernooi|schaatsbaan|wielerronde|wielrennen|voetbalclub|hockeyclub|tennisclub|zwemles|zwemdiploma|marathon|atletiek|volleybal|handbal|korfbal|ijshockey|huldiging van sporters)(?:en|s|pen|den|sen)?\b/iu',$title) => 'sport',
            (bool)preg_match('/\b(?:cabaret|komedie|toneelstuk|filmfestival|bioscoop|bibliotheek|bibliotheken|concert|orkest|koor|zangkoor|tentoonstelling|expositie|voorleesfeest|boekpresentatie|openluchtconcert|dansvoorstelling|podcast|stripboek|cultuurprijs)(?:en|s)?\b/iu',$title) => 'media',
            (bool)preg_match('/\b(?:maatjesproject|buurtfeest|vriendschap|vrijwilligersactie|voedselbank|burenhulp|ontmoetingsplek|wensambulance|lachworkshop|stichting jarige job)(?:en|s)?\b/iu',$title) => 'people',
            default=>null,
        };
    }

    public function categoryForSource(string $source,string $title,string $body):string {
        $category=config('news-feeds.sources.'.$source.'.category');
        if ($category) return $category;
        if(in_array($source,['gamesphere','game-preservation-society'],true))return 'games';
        if(in_array($source,['nsw-office-of-sport','uk-sport','sport-england'],true))return 'sport';
        if($source==='creative-commons-open-culture')return 'media';
        return $this->localTopic($title)??$this->category($title)??$this->category($body)??match($source){
            'pbl','eea','us-doe','plos-plossustainabilitytransformation'=>'energy',
            'raad-voor-cultuur','arts-council-england','historic-england','library-of-congress','scottish-government','cadw'=>'media',
            'natural-england'=>'nature',
            default=>'science',
        };
    }

    private function lightTopic(string $text):?string {
        if(preg_match('/\b(?:new (?:animal |bird |frog |fish )?species|newly discovered species|nieuwe (?:dier|vogel|vlinder|kever|kikker|vis)soort|dierenopvang|animal rescue)\b/iu',$text))return 'nature';
        if(preg_match('/\b(?:vriendschap|friendship|maatjesproject|burenhulp|wandelgroep|walking group|samen eten|buren verrassen|vrienden maken|making friends|klein gebaar)\b/iu',$text))return 'people';
        return null;
    }

    private function category(string $text):?string {
        if(preg_match('/\b(?:video[ -]?gam(?:e|es|ing)|videospellen|computerspellen|e-?sports|(?:digital|PC|console|retro|in.person) gaming|gaming (?:clubs?|accessibility|communities|events?)|game[ -](?:preservation|accessibility|developers?|engines?|jams?)|minecraft|videojuegos|jeux vid[eé]o|videogames)\b/iu',$text))return 'games';
        if(preg_match('/wildlife|biodiversity|animals|birds|forest|natuur(?!lijk|kunde)|dieren|bloemen|\b(?:stads|wijk|buurt|dieren|nationaal )?park\b|bomen|biodiversiteit|ecosystem|conservation|river restoration|\bwetlands?\b|\bbarbel\b|\bfish (?:released|restocking)\b|\brestock(?:ed|ing)\b/iu',$text))return 'nature';
        if(preg_match('/\b(?:milieupark|milieustraat|afvalscheiding|aardwarmte|geothermie)\b/iu',$text))return 'energy';
        if(preg_match('/renewable|solar|clean energy|recycl|hergebruik|duurzaam|zonne.energie|windenergie|biofuels?|biobrandstof|circular economy|circulaire economie|energy transition|energietransitie|textile waste|electric trucks?|energy.efficient|power grid|\b(?:green buildings?|low.carbon construction|material reuse|repair caf[eé]s?|waste reduction|afvalpreventie|circulair bouwen|biobased bouwen)\b/iu',$text))return 'energy';
        if(preg_match('/festival|museum|music|muziek|kunst|theater|culture/iu',$text))return 'media';
        if(preg_match('/\bsport|football|voetbal|athlet|hardloop|basketbal|zwemwedstrijd/iu',$text))return 'sport';
        if(preg_match('/vrijwillig|buurt|community|kindness|volunteer/iu',$text))return 'people';
        return $this->lightTopic($text);
    }
    public function paused():bool {
        $s=app(\App\Services\PipelineStatus::class)->snapshot();
        return $s['images']['queued']+$s['images']['processing']+$s['images']['generated'] >= config('news-feeds.queue_pause_at',10)
            || $s['text']['queued']+$s['text']['processing']>=config('news-feeds.queue_pause_at',10);
    }
    public function select(?bool $regional,?string $category=null,array $excludedSources=[],?string $preferredGeography=null):?Article {
        // Category tasks already stop when their own article waits for processing.
        if(($regional!==null && $this->paused()) || (!($regional===null && config('news_stock.enabled')) && !\App\Support\NewsImportWindow::isOpen()))return null;
        return Cache::lock('lichtpunt-feed-selection:'.($category??'all'),1800)->block(2,function()use($regional,$category,$excludedSources,$preferredGeography){
            $now=now('UTC');$start=$now->copy()->startOfHour();
            // Hourly publication targets bound output; rejected candidates must not consume that target.
            if ($regional!==null) {
                $quota=(int)config($regional?'news-feeds.regional_per_hour':'news-feeds.international_per_hour',2);
                $used=DB::table('news_feed_entries')->where('selected_at','>=',$start)
                    ->whereJsonLength('regions',$regional?'>':'=',0)->count();
                if($used>=$quota)return null;
            }
            $rows=DB::table('news_feed_entries')->where('status','queued')->where('published_at','>=',now()->subDays(config('news_stock.enabled')?(int)config('news_stock.background_source_days',365):30))
                ->when($regional!==null,fn($q)=>$q->whereJsonLength('regions',$regional?'>':'=',0)->where('published_at','>=',now()->subDays(30)))
                ->when($category,fn($q)=>$q->where('category',$category))->whereNotIn('source_key',$excludedSources);
            if($preferredGeography!==null)$rows->orderByRaw('CASE WHEN regions <> ? THEN '.($preferredGeography==='national'?'0 ELSE 1':'1 ELSE 0').' END',['[]']);
            // Language is only a selection hint. The article assessment still establishes the country from the story.
            $approvedSources=collect(config('news-feeds.sources'))->filter(fn($source)=>$this->approved($source));
            $rows->whereIn('source_key',$approvedSources->keys()->all());
            $preferredSources=[];
            if($preferredGeography!==null){
                $preferredSources=$approvedSources->filter(function($source) use ($preferredGeography){
                    $language=strtolower(explode('-',str_replace('_','-',$source['language']??''))[0]);
                    return $language!=='' && ($language==='nl')===($preferredGeography==='national');
                })->keys()->all();
            }
            if($preferredSources){
                $placeholders=implode(',',array_fill(0,count($preferredSources),'?'));
                $rows->orderByRaw("CASE WHEN source_key IN ($placeholders) THEN 0 ELSE 1 END",$preferredSources);
            }
            $gameJournals=$category==='games' ? $approvedSources->where('editorial_markup','open-journal-systems')->keys()->all() : [];
            if ($regional===null && config('news_stock.enabled')) {
                // Keep fresh candidates ahead of background pieces within the preferred geography.
                $rows->orderByRaw('CASE WHEN published_at >= ? THEN 0 ELSE 1 END',
                    [now()->subDays((int)config('news_stock.source_days',60))]);
                if ($gameJournals) {
                    $placeholders=implode(',',array_fill(0,count($gameJournals),'?'));
                    $rows->orderByRaw("CASE WHEN source_key IN ($placeholders) THEN 1 ELSE 0 END",$gameJournals);
                }
                \App\Services\NewsEditorialQuality::prioritizeSourceTitles($rows,feed:true);
            }
            $rows=$rows->latest('published_at')->limit(100)->get();
            if($regional){
                $counts=DB::table('article_regions')->join('articles','articles.id','=','article_regions.article_id')->where('articles.status','published')->whereNull('articles.hidden_at')->where('articles.published_at','>=',now()->subDays(7))->groupBy('region')->selectRaw('region,count(*) as total')->pluck('total','region');
                $rows=$rows->sortBy(fn($r)=>min(array_map(fn($region)=>(int)($counts[$region]??0),json_decode($r->regions,true))));
            }else{
                $tips=app(LocalTips::class);
                $topics=$preferredGeography==='national'
                    ? array_map(fn($tip)=>$tips->keywords($tip['title']),$tips->all()) : [];
                // Rotate publishers to stop a busy source swallowing all supplement slots.
                $last=DB::table('news_feed_entries')->whereNotNull('selected_at')->latest('selected_at')->value('source_key');
                $sourceAdjustment = [];
                if ($regional === null && $category !== null && config('news_stock.enabled')) {
                    $sourceAdjustment = $this->editorialSourceAdjustment($category, $rows->pluck('source_key')->unique()->all());
                }
                $rows=$rows->sortBy(fn($r)=>(
                    ($sourceAdjustment[$r->source_key] ?? 0)
                    + \App\Services\NewsEditorialQuality::topicRank($r->title,$r->body)/2
                    +(in_array($r->source_key,$gameJournals,true)?4:0)
                )-($topics && $tips->matches($r->title,$topics)?3:0)+($r->source_key===$last?1:0)+($preferredGeography!==null && (json_decode($r->regions,true)!==[])!==($preferredGeography==='national')?8:0)
                    +($preferredSources && !in_array($r->source_key,$preferredSources,true)?4:0));
            }
            $deadline=microtime(true)+30;
            foreach($rows as $row){
                if(microtime(true)>=$deadline)break;
                $source=config('news-feeds.sources.'.$row->source_key);
                if(!$source || !$this->approved($source))continue;
                try {$original=app(Rights::class)->original($row->url,$row->source_key);} catch (\Exception) {continue;}
                if (!$original) {
                    DB::table('news_feed_entries')->where('id',$row->id)->update(['status'=>'excluded','updated_at'=>now()]);
                    continue;
                }
                $background=config('news_stock.enabled') && $regional===null
                    && $original['published_at']->lt(now()->subDays((int)config('news_stock.source_days',60)));
                if ($background) $original['attribution']['editorial_format']='background';
                $values=['source_title'=>mb_substr($original['title'],0,1000),'source_description'=>mb_substr($original['body'],0,12000),
                    'source_name'=>$source['name'],'source_url'=>$row->url,'category'=>$row->category,'published_at'=>$original['published_at'],
                    'status'=>$regional?'feed_pending':'pending','source_language'=>$source['language'],'source_attribution'=>array_replace($original['attribution'],['regions'=>json_decode($row->regions,true),'places'=>json_decode($row->places,true)])];
                $article=Cache::lock('lichtpunt-news-title-import',30)->block(2,function()use($row,$values){
                    return DB::transaction(function()use($row,$values){
                        if(app(\App\Services\NewsDuplicates::class)->find(new Article($values))){DB::table('news_feed_entries')->where('id',$row->id)->update(['status'=>'duplicate','updated_at'=>now()]);return null;}
                        $a=Article::firstOrCreate(['fingerprint'=>$row->url_hash],$values);
                        DB::table('news_feed_entries')->where('id',$row->id)->update(['status'=>$a->wasRecentlyCreated?'selected':'duplicate','article_id'=>$a->id,'selected_at'=>$a->wasRecentlyCreated?now():null,'updated_at'=>now()]);
                        return $a->wasRecentlyCreated?$a:null;
                    });
                });
                if($article)return $article;
            }
            return null;
        });
    }
    private function editorialSourceAdjustment(string $category, array $sourceKeys): array
    {
        if (!$sourceKeys) return [];

        $outcomes = DB::table('news_feed_entries as feeds')
            ->join('articles', 'articles.id', '=', 'feeds.article_id')
            ->whereIn('feeds.source_key', $sourceKeys)
            ->where('feeds.category', $category)
            ->where('feeds.status', 'selected')
            ->where('feeds.selected_at', '>=', now('UTC')->subDays(7))
            ->where(function ($query) {
                $query->whereNotNull('articles.news_first_approved_at')
                    ->orWhere(function ($decision) {
                        $decision->whereIn('articles.status', ['rejected', 'insufficient'])
                            ->where(function ($reason) {
                                $reason->whereNull('articles.reason')->orWhere(
                                    'articles.reason', 'not like', \App\Services\NewsImporter::FINAL_EDIT_REJECTION_PREFIX.'%'
                                );
                            });
                    });
            })
            ->groupBy('feeds.source_key')
            ->selectRaw('feeds.source_key, COUNT(*) AS reviewed, COUNT(articles.news_first_approved_at) AS approved')
            ->get();

        $adjustment = [];
        foreach ($outcomes as $outcome) {
            if ($outcome->reviewed < 5) continue;
            // Small adjustment only. Discovery, topical relevance and geography still matter.
            $adjustment[$outcome->source_key] = 0.75 - 1.5 * ($outcome->approved / $outcome->reviewed);
        }
        return $adjustment;
    }
    public function processRegional():void {
        if(!\App\Support\NewsImportWindow::isOpen())return;
        $lock=new \App\Services\NewsImportLock(120);if(!$lock->get())return;
        try{
            $entry=DB::table('news_feed_entries')->join('articles','articles.id','=','news_feed_entries.article_id')->where('news_feed_entries.status','selected')->whereJsonLength('news_feed_entries.regions','>',0)
                ->whereIn('articles.status',['feed_pending','feed_ready'])->orderBy('news_feed_entries.selected_at')->select('articles.id')->first();
            $a=$entry?Article::find($entry->id):$this->select(true);
            if(!$a)return;
            $source=config('news-feeds.sources.'.($a->source_attribution['source_key']??''));
            if(!$source || !$this->approved($source)){$a->update(['status'=>'draft','reason'=>'Bronrechten vragen een nieuwe controle.']);return;}
            if($a->status==='feed_pending'){
                try{app(\App\Services\NewsImporter::class)->assess($a,true,'news_ready');}
                catch(\App\Services\AiWaitException $e){return;}
                catch(\Throwable $e){$a->refresh();$a->update(['attempts'=>max(1,$a->attempts),'reason'=>'Aanvullende bronverwerking tijdelijk mislukt.']);if($a->attempts>=3)$a->update(['status'=>'draft']);return;}
                $a->refresh();if($a->status==='news_ready')$a->update(['status'=>'feed_ready']);else return;
            }
            try{
                $photos=app(\App\Services\ArticlePhotoFinder::class);
                $a->update(['photo'=>array_merge($a->photo??[],['requested_style'=>\App\Services\LichtpuntIllustrationPrompt::PHOTO_STYLE])]);
                $photos->attach($a);$a->refresh();
                if($photos->current($a))$a->update(['status'=>'published','published_at'=>now()]);
            }catch(\App\Services\AiWaitException|\App\Services\ImagePendingException $e){return;}
            catch(\Throwable $e){$a->update(['status'=>'draft','reason'=>'Beeldcontrole vraagt aandacht; artikel niet gepubliceerd.']);}
        }finally{$lock->release();}
    }
}
