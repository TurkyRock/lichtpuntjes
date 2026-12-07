<?php
namespace App\Services\NewsFeeds;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class FeedReader
{
    public function allowed(string $url,array $source,bool $feed=false):bool {
        $parts=parse_url($url);
        if(!$parts || ($parts['scheme']??'')!=='https' || isset($parts['user']) || isset($parts['pass']) || (isset($parts['port'])&&$parts['port']!==443))return false;
        $hosts=$feed?array_merge($source['hosts'],$source['feed_hosts']??[]):$source['hosts'];
        if(!in_array(strtolower($parts['host']??''),$hosts,true))return false;
        if($feed)return true;
        foreach($source['paths'] as $path)if(str_starts_with($parts['path']??'/',$path))return true;
        return false;
    }
    public function download(string $url,array $source,?string $plosDoi=null):string {
        if(!$this->allowed($url,$source,true))throw new RuntimeException('Bronadres niet toegelaten.');
        // No cookies, account locations, secrets or private preferences go to publishers.
        $request=Http::withHeaders(['User-Agent'=>'JouwLichtpuntjes/1.0 (+https://jouwlichtpuntjes.nl/werkwijze)','Accept'=>'application/rss+xml, application/atom+xml, application/xml, text/xml, text/html, application/json'])
            ->withOptions(['allow_redirects'=>false,'stream'=>true])->connectTimeout(5)->timeout(12);
        $r=$request->get($url);
        if ($plosDoi && $r->redirect()) {
            $target=$r->header('Location');
            $prefix='https://corpus-prod.f505aadad1e46610c8f8563037eb3c4b.r2.cloudflarestorage.com/'.$plosDoi.'/';
            if (preg_match('~^'.preg_quote($prefix,'~').'[0-9]+/[a-z0-9.]+\.xml(?:\?|$)~',$target)) {
                $r=$request->get($target);
            }
        }
        if(!$r->successful())throw new RuntimeException('Bron HTTP '.$r->status().'.');
        $stream=$r->toPsrResponse()->getBody();$body='';
        while(!$stream->eof()){
            $chunk=$stream->read(min(65536,2097153-strlen($body)));
            if($chunk==='' && $stream->eof())break;
            if($chunk==='')throw new RuntimeException('Geen volledige respons van de bron ontvangen.');
            $body.=$chunk;
            if(strlen($body)>2097152)throw new RuntimeException('Feed te groot; niet verwerkt.');
        }
        return $body;
    }
    public function parse(string $xml,array $source):array {
        if(preg_match('/<html\b/i',substr($xml,0,2000)))throw new RuntimeException('Geen geldige RSS-feed ontvangen; bron gaf een webpagina.');
        if(preg_match('/<!DOCTYPE|<!ENTITY/i',$xml))throw new RuntimeException('Onveilige XML; niet verwerkt.');
        $before=libxml_use_internal_errors(true);
        try{$root=simplexml_load_string($xml,\SimpleXMLElement::class,LIBXML_NONET|LIBXML_NOCDATA);}
        finally{libxml_clear_errors();libxml_use_internal_errors($before);}
        if(!$root || $root->getName()!=='rss')throw new RuntimeException('Geen geldige RSS-feed ontvangen.');
        $entries=[];
        foreach($root->channel->item as $item){
            if(count($entries)>=30)break;
            $url=trim((string)$item->link);
            if (($source['editorial_markup']??null)==='creative-commons-open-culture') $url=strtok($url,'?');
            if(!$this->allowed($url,$source))continue;
            $content=(string)$item->children('http://purl.org/rss/1.0/modules/content/')->encoded;
            $body=$this->text($content ?: (string)$item->description);
            $title=$this->text((string)$item->title);
            if (isset($source['journal_title_filter']) && !preg_match($source['journal_title_filter'],$title)) continue;
            $rights=(string)$item->children('http://purl.org/dc/elements/1.1/')->rights;
            // Do not import exceptions, sponsored text, non-derivative licences or externally copyrighted stories.
            if(preg_match('/all rights reserved|rights reserved|no derivatives|no.derivatives|CC.BY.(?:NC|ND)|sponsored|gesponsord|advertorial/iu',$rights.' '.$body))continue;
            $author=mb_substr(trim((string)$item->children('http://purl.org/dc/elements/1.1/')->creator),0,250);
            // This feed discovers links; the original article supplies the author, text and licence.
            if(mb_strlen($title)<5)continue;
            $published=trim((string)($item->pubDate ?? $item->pubdate));
            if ($published==='') continue;
            try{
                if (isset($source['feed_date_locale'])) {
                    $published=preg_replace('/^[^,]+,\s*/u','',$published);
                    $months=match($source['feed_date_locale']){
                        'es'=>['ene','feb','mar','abr','may','jun','jul','ago','sep','oct','nov','dic'],
                        'pt'=>['jan','fev','mar','abr','mai','jun','jul','ago','set','out','nov','dez'],
                        default=>[],
                    };
                    if ($months!==[]) {
                        $english=array_combine($months,['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']);
                        $published=preg_replace_callback('/^(\d{1,2}\s+)([a-z]{3})\.?\s+/i',fn($match)=>$match[1].($english[strtolower($match[2])]??$match[2]).' ',$published);
                    }
                }
                $date=\Carbon\CarbonImmutable::parse($published);
            }catch(\Throwable $e){continue;}
            if($date->isFuture()||$date->lt(now()->subDays(config('news_stock.enabled')?(int)config('news_stock.background_source_days',365):30)))continue;
            $entries[]=['url'=>$url,'title'=>mb_substr($title,0,1000),'body'=>mb_substr($body,0,12000),'author'=>$author?:null,'published_at'=>$date];
        }
        return $entries;
    }
    private function text(string $html):string {
        $html=preg_replace('~<(script|style)\b[^>]*>.*?</\1>~is','',$html);
        $html=preg_replace('~</(?:p|div|li|h[1-6])>|<br\s*/?>~i',"\n",$html);
        return trim(preg_replace('/[\t ]+/u',' ',html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8')));
    }
}
