<?php
namespace App\Services\NewsFeeds;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Cache, DB, Http};

final class OpenNewswire
{
    public const ENDPOINT = 'https://feed.opennewswire.org/api/articles';
    public const SEARCHES = [
        'games'=>['game jam','samen spelen','gaming','cooperative games','spelletjes','funny game','gamefestival','accessible games','indie studio','indiegame','Nederlandse gamestudio','playable demo','student game','co-op game','vernieuwend spel','indie game award','games for change','duurzaam spel','climate game','games for good','humor in games','accessibility game jam','retro game retrospective','kindvriendelijke games','games voor ouderen','family co-op game','intergenerational gaming','senior gamers'],
        'sport'=>['sportmaatjes','fun run','sport','wandelgroep','sportsmanship','vriendenteam','charity match','walking football','sportvereniging','jeugdsport','vrijwilligers sportclub','clubhuis','buurttoernooi','voetbal sportiviteit','football comeback','schaatsen','speed skating','tennis','basketbal','basketball milestone','sportheld'],
        'media'=>['comedy','cabaret','museum','laughter','humor','street art','buurtfeest','comedy festival','lokaal theater','filmclub','buurtbioscoop','amateurtheater','museumvrijwilligers'],
        'nature'=>['new species','dierenopvang','wildlife','playful','animal rescue','nieuwe diersoort','funny animals','terug in het wild','dierenasiel','egelopvang','vogelopvang','dier gered','dierenambulance','wildlife rehabilitation'],
        'energy'=>['repair café','community garden','sustainability','buurtmoestuin','upcycling','ruilwinkel','recycling','hergebruik','repaircafé','deelbibliotheek','buurtinitiatief','kledingruil','voedsel delen'],
        'people'=>['friendship','burenhulp','volunteers','vriendschap','kindness','maatjesproject','unexpected friends','glimlach','vrijwilligers gezocht','buurtinitiatief','dorpskrant','buurtkrant','vereniging','buurtvereniging','lokale held','samen eten'],
        'science'=>['curious animals','beter slapen','citizen science','happiness','animal behaviour','geluk','everyday science','laughter'],
    ];

    public function collect(): array
    {
        $counts = ['found'=>0,'queued'=>0,'errors'=>0,'last_http_error'=>null,'unverified_hosts'=>[]];
        $closed=app(\App\Services\DailyNewsStock::class)->closedCategories();
        $hour=intdiv(now()->timestamp,3600);
        foreach (self::SEARCHES as $category=>$terms) {
            if (in_array($category,$closed,true)) continue;
            $term=$terms[$hour % count($terms)];
            Cache::put('news-source-wire:'.$category,['at'=>now()->toIso8601String(),'term'=>$term],now()->addDay());
            try {
                $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(12)
                    ->get(self::ENDPOINT,['search'=>$term,'languages'=>'en,nl','page'=>1,'pageSize'=>25]);
                $results = $response->json('results');
                if (!$response->successful() || !is_array($results)) {
                    $counts['errors']++;
                    if (!$response->successful()) $counts['last_http_error']=$response->status();
                    if (in_array($response->status(),[403,429],true)) break;
                    continue;
                }
            } catch (\Exception) {$counts['errors']++;continue;}
            foreach (array_slice($results,0,50) as $result) {
                if (!is_array($result) || !is_string($url=$result['link']??null) || strlen($url)>2000) continue;
                $host=parse_url($url,PHP_URL_HOST);
                if (parse_url($url,PHP_URL_SCHEME)!=='https' || !is_string($host) || !preg_match('/^[a-z0-9.-]+$/Di',$host)) continue;
                $counts['found']++;
                $key=null;
                foreach (config('news-feeds.sources',[]) as $candidate=>$source) {
                    if (app(Pool::class)->approved($source) && app(FeedReader::class)->allowed($url,$source)) {$key=$candidate;break;}
                }
                if ($key===null) {$counts['unverified_hosts'][strtolower($host)]=true;continue;}
                $hash=hash('sha256',$url);
                if (DB::table('news_feed_entries')->where('url_hash',$hash)->exists()) continue;
                try {$original=app(Rights::class)->original($url);} catch (\Exception) {continue;}
                if (!$original || $original['published_at']->isFuture() || $original['published_at']->lt(CarbonImmutable::now()->subDays((int)config('news_stock.background_source_days',365)))) continue;
                $articleCategory=app(Pool::class)->categoryForSource($key,$original['title'],$original['body']);
                if (in_array($articleCategory,$closed,true)) continue;
                $counts['queued']+=DB::table('news_feed_entries')->insertOrIgnore([
                    'source_key'=>$key,'url_hash'=>$hash,'url'=>$url,'title'=>mb_substr($original['title'],0,1000),
                    'body'=>mb_substr($original['body'],0,12000),'author'=>mb_substr($original['author'],0,250),
                    'category'=>$articleCategory,
                    'regions'=>json_encode($original['attribution']['regions']??[]),'places'=>json_encode($original['attribution']['places']??[]),
                    'published_at'=>$original['published_at'],'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
        }
        $counts['unverified_hosts']=array_keys($counts['unverified_hosts']);
        sort($counts['unverified_hosts']);
        return $counts;
    }
}
