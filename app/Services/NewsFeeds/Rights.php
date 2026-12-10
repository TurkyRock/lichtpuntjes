<?php
namespace App\Services\NewsFeeds;

use App\Models\Article;

class Rights
{
    public function original(string $url, ?string $sourceKey=null): ?array
    {
        $sources=config('news-feeds.sources',[]);
        if ($sourceKey!==null) $sources=array_intersect_key($sources,[$sourceKey=>true]);
        foreach ($sources as $key=>$source) {
            if (!app(Pool::class)->approved($source) || !app(FeedReader::class)->allowed($url,$source)) continue;
            $entry=app(PublisherArticles::class)->read($url,$source);
            if (!$entry) return null;
            $entry['attribution']=[
                'source_key'=>$key,'original_url'=>$url,'original_title'=>$entry['title'],
                'original_date'=>$entry['published_at']->toDateString(),'author'=>$entry['author'],
                'license'=>$entry['license'],'license_url'=>$entry['license_url'],
                'credit'=>$key==='eurostat'
                    ? 'First published in English by Eurostat on the European Union’s official website Europa · © European Union, '.$entry['published_at']->year.'. Dutch translation and summary by Jouw Lichtpuntjes, © '.now()->year.'. Jouw Lichtpuntjes is solely responsible for this adaptation. In case of discrepancy, the original text prevails.'
                    : ($source['credit']??$source['name']).' · '.$entry['published_at']->toDateString()
                        .(!empty($source['credit_retrieval_date'])?' · Informatie overgenomen op '.now('Europe/Amsterdam')->toDateString():'')
                        .(isset($entry['citation'])?' · '.$entry['citation']:''),
                'no_endorsement'=>$source['no_endorsement']??false,
                'regions'=>$source['regions']??[],'places'=>$source['places']??[],
                'reviewed'=>$source['reviewed'],'verified_item'=>true,
                'text_hash'=>hash('sha256',mb_substr($entry['body'],0,12000)),
            ];
            return $entry;
        }
        return null;
    }

    public function permitted(Article $a):bool
    {
        if ($a->origin==='community') return true;
        $at=$a->source_attribution??[];
        $source=config('news-feeds.sources.'.($at['source_key']??''));
        return $source && ($at['verified_item']??false)===true && !empty($at['author'])
            && ($at['original_url']??null)===$a->source_url && app(Pool::class)->approved($source)
            && app(FeedReader::class)->allowed($a->source_url,$source)
            && ($at['text_hash']??null)===hash('sha256',(string)$a->source_description);
    }
}
