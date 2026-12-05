<?php
namespace App\Services\NewsFeeds;

use Carbon\CarbonImmutable;
use DOMDocument;
use DOMXPath;
use GuzzleHttp\Psr7\{Uri,UriResolver};

class PublisherArticles
{
    public function __construct(private FeedReader $reader) {}

    private function document(string $text, bool $xml=false): DOMXPath
    {
        $doc = new DOMDocument();
        if ($xml) {
            if (preg_match('/<!ENTITY/i',$text) || !@$doc->loadXML($text, LIBXML_NONET)) {
                throw new \RuntimeException('Ongeldige artikelgegevens.');
            }
        } else {
            @$doc->loadHTML('<?xml encoding="UTF-8">'.$text, LIBXML_NONET);
        }
        return new DOMXPath($doc);
    }

    public function discover(array $source): array
    {
        if (($source['editorial_markup']??null)==='govuk') {
            $links=[];
            $gamingOrganisation=$source['gaming_organisation']??null;
            $searches=$gamingOrganisation?[[$gamingOrganisation,'in-person gaming',1]]:[];
            if ($gamingOrganisation && config('news_stock.enabled')) {
                $searches=[...$searches,
                    ['department-for-culture-media-and-sport','video game accessibility',6],
                    ['department-for-culture-media-and-sport','video games heritage',6],
                    ['department-for-culture-media-and-sport','gaming clubs',6],
                    ['department-for-culture-media-and-sport','community sport',3],
                    ['department-for-culture-media-and-sport','museum volunteers',3],
                    ['department-for-culture-media-and-sport','community volunteering',3],
                    ['department-for-energy-security-and-net-zero','community energy',3],
                    ['environment-agency','wildlife recovery',3],
                ];
            }
            foreach ($source['organisations'] as $organisation) {
                if ($organisation==='environment-agency') {
                    $searches[]=[$organisation,'river restoration',3];
                    $searches[]=[$organisation,'fish released',3];
                }
                $searches[]=[$organisation,null,8];
            }
            foreach ($searches as [$organisation,$term,$count]) {
                $parameters=['filter_organisations'=>$organisation,'filter_content_store_document_type'=>'press_release',
                    'filter_public_timestamp'=>'from:'.now('UTC')->subDays(config('news_stock.enabled')?(int)config('news_stock.background_source_days',365):30)->toDateString(),'order'=>'-public_timestamp','count'=>$count];
                if ($term) {
                    $parameters['q']=$term;
                    unset($parameters['order']);
                }
                $query=http_build_query($parameters);
                try {$result=json_decode($this->reader->download($source['landing'].'?'.$query,$source),true,512,JSON_THROW_ON_ERROR);}
                catch (\Exception) {continue;}
                foreach ($result['results']??[] as $item) {
                    $url='https://www.gov.uk'.($item['link']??'');
                    if ($this->reader->allowed($url,$source)) $links[]=$url;
                }
            }
            return array_values(array_unique($links));
        }
        $links=[];
        foreach ($source['topic_landings']??[] as $topic) {
            try {$links=[...$links,...array_slice($this->linksOn($topic,$source),0,2)];}
            catch (\RuntimeException) {}
        }
        return array_values(array_unique([...$links,...$this->linksOn($source['landing'],$source)]));
    }

    private function linksOn(string $url,array $source): array
    {
        $page = $this->document($this->reader->download($url,$source));
        if (($source['editorial_markup']??null)==='rotterdam') {
            $data=json_decode($page->evaluate('string(//script[@id="__NEXT_DATA__"])'),true);
            return is_array($data)?$this->rotterdamNewsLinks($data,$source):[];
        }
        $links = [];
        $linksQuery=($source['editorial_markup']??null)==='us-doe'?'//main//a[@href]':'//a[@href]';
        foreach ($page->query($linksQuery) as $link) {
            try {$target=(string)UriResolver::resolve(new Uri($url), new Uri($link->getAttribute('href')))->withFragment('');}
            catch (\InvalidArgumentException) {continue;}
            if ($target === $url || !$this->reader->allowed($target,$source)) continue;
            if (in_array($source['editorial_markup']??null,['scp','government'],true) && !preg_match('~^/actueel/nieuws/\d{4}/\d{2}/\d{2}/[^/]+/?$~D',parse_url($target,PHP_URL_PATH))) continue;
            if (isset($source['journal'])) {
                if (parse_url($target,PHP_URL_PATH)!=='/'.$source['journal'].'/article') continue;
                parse_str(parse_url($target,PHP_URL_QUERY)??'', $query);
                if (!is_string($query['id']??null) || !preg_match('~^10\.1371/journal\.[a-z]+\.\d+$~D',$query['id'])) continue;
                $target='https://journals.plos.org/'.$source['journal'].'/article?id='.$query['id'];
            }
            $links[$target]=true;
        }
        return array_keys($links);
    }

    private function rotterdamNewsLinks(array $data,array $source): array
    {
        $links=[];
        $pending=[$data];
        while ($pending) {
            $node=array_pop($pending);
            if (($node['__typename']??null)==='News' && is_string($node['path']??null)
                && preg_match('~^/[a-z0-9]+(?:-[a-z0-9]+)+$~D',$node['path'])) {
                $url='https://www.rotterdam.nl'.$node['path'];
                if ($this->reader->allowed($url,$source)) $links[$url]=true;
            }
            foreach (array_reverse($node) as $child) if (is_array($child)) $pending[]=$child;
        }
        return array_keys($links);
    }

    public function read(string $url,array $source): ?array
    {
        if (!$this->reader->allowed($url,$source)) return null;
        if (($source['editorial_markup']??null)==='govuk') return $this->govUkArticle($url,$source);
        $frontiers=($source['editorial_markup']??null)==='frontiers';
        if ($frontiers || isset($source['journal'])) {
            parse_str(parse_url($url,PHP_URL_QUERY)??'', $params);
            $doi=$params['id']??null;
            if ($frontiers) {
                if (!preg_match('~^/(?:journals/computer-science/)?articles/(10\.3389/fcomp\.\d{4}\.\d+)(?:/full)?/?$~D',parse_url($url,PHP_URL_PATH),$match)) return null;
                $doi=$match[1];
                $xml='https://www.frontiersin.org/journals/computer-science/articles/'.$doi.'/xml';
            } else {
                if (!is_string($doi) || !preg_match('~^10\.1371/journal\.[a-z]+\.\d+$~D',$doi)) return null;
                $xml='https://journals.plos.org/'.$source['journal'].'/article/file?id='.$doi.'&type=manuscript';
            }
            $xp=$this->document($this->reader->download($xml,$source,$frontiers?null:$doi),true);
            $meta='/article/front/article-meta';
            if ($xp->evaluate("string($meta/article-id[@pub-id-type='doi'])")!==$doi || $xp->evaluate('string(/article/@article-type)')!=='research-article') return null;
            $license=$xp->evaluate("string($meta/permissions/license/@*[local-name()='href'])");
            $names=[];
            foreach ($xp->query("$meta/contrib-group/contrib[@contrib-type='author']") as $node) {
                $name=trim($xp->evaluate('string(name/given-names)',$node).' '.$xp->evaluate('string(name/surname)',$node));
                $names[]=$name?:trim($xp->evaluate('string(collab)',$node));
            }
            $title=$xp->evaluate("string($meta/title-group/article-title)");
            $body=$xp->evaluate("string($meta/abstract[1])");
            $date=$meta."/pub-date[@pub-type='epub'][1]";
            $published=implode('-',array_map(fn($part)=>$xp->evaluate("string($date/$part)"),['year','month','day']));
            if ($frontiers) {
                if ($xp->evaluate('string(/article/front/journal-meta/journal-title-group/journal-title)')!==$source['name']) return null;
                $license=$xp->evaluate("string($meta/permissions/license/*[local-name()='license_ref'])");
                $published=$xp->evaluate("string($meta/pub-date[@date-type='pub']/@iso-8601-date)");
            }
        } else {
            $xp=$this->document($this->reader->download($url,$source));
            if (isset($source['editorial_markup'])) return $this->editorialArticle($xp,$url,$source);
            foreach ($xp->query('//script[@type="application/ld+json"]') as $script) {
                $data=json_decode($script->textContent,true);
                if (!is_array($data)) continue;
                foreach ($data['@graph']??(array_is_list($data)?$data:[$data]) as $node) {
                    if (!is_array($node) || !array_intersect((array)($node['@type']??[]),['Article','NewsArticle','ScholarlyArticle','Report'])) continue;
                    $identity=$node['url']??$node['mainEntityOfPage']??null;
                    if (is_array($identity)) $identity=$identity['@id']??null;
                    if ($identity!==$url) continue;
                    $license=$node['license']??null;
                    if (is_array($license)) $license=$license['url']??$license['@id']??null;
                    $authors=$node['author']??[];
                    if (!is_array($authors)) continue;
                    $names=array_column(array_is_list($authors)?$authors:[$authors],'name');
                    $title=$node['headline']??''; $body=$node['description']??'';
                    $published=$node['datePublished']??'';
                    break 2;
                }
            }
        }
        $license=preg_replace('~^http://~','https://',is_string($license??null)?$license:'');
        if (!preg_match('~^https://creativecommons\.org/(licenses/by/(?:2\.0|2\.5|3\.0|4\.0)|publicdomain/zero/1\.0)/?$~D',$license,$m)) return null;
        if (!is_string($published??null) || !preg_match('/^\d{4}-\d{1,2}-\d{1,2}/',$published)) return null;
        try {$date=CarbonImmutable::parse($published);} catch (\Exception) {return null;}
        $author=implode(', ',array_filter($names??[],'is_string'));
        if (!$author || !is_string($title) || !is_string($body) || mb_strlen($body)<120) return null;
        return ['url'=>$url,'title'=>strip_tags($title),'body'=>strip_tags($body),'author'=>$author,'published_at'=>$date,
            'license_url'=>$license,'license'=>str_contains($m[1],'zero')?'CC0 1.0':'CC BY '.basename($m[1])];
    }

    private function govUkArticle(string $url,array $source): ?array
    {
        $path=parse_url($url,PHP_URL_PATH);
        if (!preg_match('~^/government/news/[a-z0-9-]+$~D',$path)) return null;
        $item=json_decode($this->reader->download('https://www.gov.uk/api/content'.$path,$source),true,512,JSON_THROW_ON_ERROR);
        if (($item['base_path']??null)!==$path || ($item['document_type']??null)!=='press_release') return null;
        $organisations=array_filter($item['links']['organisations']??[],fn($org)=>in_array(basename($org['base_path']??''),$source['organisations'],true));
        $authors=array_filter(array_column($organisations,'title'),'is_string');
        $title=$item['title']??null;
        $html=$item['details']['body']??null;
        $date=$item['first_published_at']??null;
        if (!$authors || !is_string($title) || !is_string($html) || !is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}T/',$date)) return null;
        $xp=$this->document($html);
        if ($xp->query('//a[@rel="license"]')->length) return null;
        $paragraphs=[];
        foreach ($xp->query('//p[not(ancestor::blockquote or ancestor::figure or ancestor::aside)]') as $paragraph) {
            $paragraphs[]=trim(preg_replace('/\s+/u',' ',$paragraph->textContent));
        }
        $body=implode("\n\n",$paragraphs);
        if (mb_strlen($body)<120 || preg_match('/©|all rights reserved|third.party copyright|not covered by|not licensed|non.commercial use/iu',$body)) return null;
        return ['url'=>$url,'title'=>$title,'body'=>$body,'author'=>implode(', ',$authors),'published_at'=>CarbonImmutable::parse($date),
            'license'=>$source['license'],'license_url'=>$source['license_url']];
    }

    private function editorialArticle(DOMXPath $xp,string $url,array $source): ?array
    {
        $type=$source['editorial_markup'];
        $path=parse_url($url,PHP_URL_PATH);
        $scope=match($type){
            'nsw-office-of-sport'=>preg_match('~^/departments-and-agencies/office-of-sport/news-media/[a-z0-9-]+/?$~D',$path)?'//main[.//h1]':null,
            'pbl'=>'//main[@id="main-content"][.//div[contains(@class,"node-article-full__published-date")]]',
            'eea'=>'//main[.//h1[contains(@class,"documentFirstHeading")] and .//time[@datetime]]',
            'us-doe'=>preg_match('~^/(?:[a-z-]+/)*articles/[a-z0-9-]+$~D',$path)?'//main[@id="main-content"][.//article[@typeof="schema:Article" and @about="'.$path.'"]]':null,
            'gamesphere'=>preg_match('~^/20\d{2}/\d{2}/\d{2}/[a-z0-9-]+/$~D',$path)?'//article[contains(concat(" ",normalize-space(@class)," ")," type-post ") and .//h1 and .//time]':null,
            'game-preservation-society'=>preg_match('~^/en/20\d{2}/\d{2}/\d{2}/case\d+/$~D',$path)?'//article[contains(concat(" ",normalize-space(@class)," ")," category-post-en ") and .//h1 and .//time]':null,
            'creative-commons-open-culture'=>preg_match('~^/20\d{2}/\d{2}/\d{2}/[a-z0-9-]+/$~D',$path)?'//main[.//h1 and .//span[@class="categories"]/a[contains(@href,"/category/open-culture/")]]':null,
            'horizon'=>'//main//article[contains(concat(" ",normalize-space(@class)," ")," hm-article ")]',
            'cbs'=>preg_match('~^/nl-nl/nieuws/\d{4}/\d{1,2}/[^/]+$~D',$path)?'//main//article[.//h1 and .//time]':null,
            'utrecht'=>preg_match('~^/nieuws/nieuwsbericht-gemeente-utrecht/[^/]+/?$~D',$path)?'//article[.//h1 and .//time]':null,
            'scp','government'=>preg_match('~^/actueel/nieuws/\d{4}/\d{2}/\d{2}/[^/]+/?$~D',$path)?'//main[contains(concat(" ",normalize-space(@class)," ")," is-news-document ")]':null,
            'knmi'=>preg_match('~^/over-het-knmi/nieuws/[^/]+/?$~D',$path)?'//main//div[contains(concat(" ",normalize-space(@class)," ")," datacenter-detail__main ")]':null,
            'rijkswaterstaat'=>preg_match('~^/nieuws/archief/\d{4}/\d{2}/[^/]+/?$~D',$path)?'//div[contains(concat(" ",normalize-space(@class)," ")," page-detail__content ")]':null,
            'eurostat'=>preg_match('~^/eurostat/(?:en/)?web/products-eurostat-news/w/ddn-\d{8}-\d+$~D',$path)?'//*[@id="content"][.//h1]':null,
            'rotterdam'=>preg_match('~^/[a-z0-9]+(?:-[a-z0-9]+)+/?$~D',$path)?'//main[.//p[contains(@class,"_meta") and contains(.,"Leestijd:")]]':null,
            'onderzoek-amsterdam'=>preg_match('~^/artikel/[a-z0-9-]+$~D',$path)?'//main[@id="main"][.//h1]':null,
            'owid'=>preg_match('~^/(?:data-insights/)?[a-z0-9]+(?:-[a-z0-9]+)+$~D',$path)?'//div[contains(concat(" ",normalize-space(@class)," ")," standalone-post-body ")]':null,
        };
        if (!$scope || !($article=$xp->query($scope)->item(0))) return null;
        $title=trim($xp->evaluate('string((.//h1)[1])',$article));
        if (!$title && in_array($type,['scp','government'],true)) $title=trim($xp->evaluate('string((//h1[contains(concat(" ",normalize-space(@class)," ")," nav-bar__page-title ")])[1])'));
        $date=trim($xp->evaluate('string((.//time[@datetime])[1]/@datetime)',$article));
        if (in_array($type,['us-doe','nsw-office-of-sport','creative-commons-open-culture'],true)) $date=$xp->evaluate('string(//meta[@property="article:published_time"]/@content)');
        if ($type==='onderzoek-amsterdam') {
            $props=json_decode($xp->evaluate('string(//script[@id="__NEXT_DATA__"])'),true)['props']['pageProps']??[];
            $date=!empty($props['showDate'])&&is_string($props['publicationDate']??null)?$props['publicationDate']:'';
        }
        if ($type==='owid') {
            if ($xp->evaluate('string(//meta[@name="citation_journal_title"]/@content)')!=='Our World in Data') return null;
            $date=str_replace('/','-',$xp->evaluate('string(//meta[@name="citation_publication_date"]/@content)'));
        }
        if ($type==='eurostat') $date=$xp->evaluate('string(//meta[@property="article:published_time"]/@content)');
        if (!$date && in_array($type,['knmi','rijkswaterstaat','rotterdam'],true)) {
            $dateClass=match($type){'knmi'=>'publication-author','rijkswaterstaat'=>'intro__meta','rotterdam'=>'u-0EjG_meta'};
            $dateText=$xp->evaluate('string((.//*[contains(concat(" ",normalize-space(@class)," ")," '.$dateClass.' ")])[1])',$article);
            if (preg_match('/\b\d{1,2}\s+[a-z]+\s+\d{4}\b/iu',$dateText,$parts)) {
                try {$date=CarbonImmutable::parseFromLocale($parts[0],'nl')->toDateString();} catch (\Exception) {return null;}
            }
        }
        if (!$date && in_array($type,['scp','government'],true) && preg_match('~^/actueel/nieuws/(\d{4})/(\d{2})/(\d{2})/~',$path,$parts)) {
            $date=implode('-',array_slice($parts,1));
        }
        if (!$date && $type==='utrecht') {
            $entries=$this->reader->parse($this->reader->download($source['feed'],$source),$source);
            foreach ($entries as $entry) {
                if ($entry['url']===$url) {$date=$entry['published_at']->toIso8601String();break;}
            }
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}/',$date)) return null;
        $author=match($type){
            'pbl','eea','us-doe','nsw-office-of-sport'=>$source['name'],
            'game-preservation-society'=>trim($xp->evaluate('substring-after(string((.//p/text()[starts-with(normalize-space(.),"Writing:")])[1]),"Writing:")',$article)),
            'creative-commons-open-culture'=>trim($xp->evaluate('string((.//span[@class="byline" and count(a)=1]/a[starts-with(@href,"https://creativecommons.org/person/")])[1])',$article)),
            'gamesphere'=>trim($xp->evaluate('string((.//*[contains(concat(" ",normalize-space(@class)," ")," vcard ")])[1])',$article)),
            'horizon'=>trim($xp->evaluate('string((.//*[contains(concat(" ",normalize-space(@class)," ")," article--author_name ")])[1])',$article)),
            'utrecht'=>trim($xp->evaluate('string(//meta[@name="author"]/@content)'))==='Gemeente Utrecht'?'Gemeente Utrecht':'',
            'cbs'=>trim($xp->evaluate('string(//meta[@name="DCTERMS.authority"]/@content)'))==='Centraal Bureau voor de Statistiek'?'CBS':'',
            'scp','government','knmi','rijkswaterstaat','eurostat','rotterdam'=>$source['name'],
            'onderzoek-amsterdam'=>is_string($props['author']??null)?trim($props['author']):'',
            'owid'=>implode(', ',array_map(fn($node)=>trim($node->getAttribute('content')),iterator_to_array($xp->query('//meta[@name="citation_author"]')))),
        };
        $paragraphs=[];
        if ($type==='game-preservation-society' && !$xp->query('.//p[starts-with(normalize-space(.),"Article text")]/a[@href="https://creativecommons.org/licenses/by/4.0/"]',$article)->length) return null;
        $paragraphQuery=match($type){
            'pbl'=>'.//div[contains(@class,"node-article-full__content")]//p[ancestor::div[contains(@class,"paragraph-text-partial__body-item") or contains(@class,"node-article-full__body-item text-basic-html")] and not(ancestor::blockquote or ancestor::figure or .//q)]',
            'eea'=>'.//p[(ancestor::div[contains(@class,"documentDescription") or contains(@class,"column-blocks-wrapper")]) and not(ancestor::figure or ancestor::blockquote or ancestor::aside or .//q)]',
            'us-doe'=>'.//article[@typeof="schema:Article"]//div[contains(@class,"field--name-field-text")]//p[not(ancestor::figure or ancestor::blockquote or ancestor::aside or .//q)]',
            'gamesphere'=>'.//div[contains(concat(" ",normalize-space(@class)," ")," entry-content ")]/p[not(.//q or .//cite)]',
            'game-preservation-society'=>'.//div[contains(concat(" ",normalize-space(@class)," ")," entry-content ")]/p[following-sibling::p[strong[normalize-space(.)="Credits"]] and not(.//q or .//cite or .//img or .//iframe)]',
            'creative-commons-open-culture'=>'.//div[@class="content"]/p[not(.//q or .//cite or .//img or .//iframe)]',
            'eurostat'=>'.//p[contains(concat(" ",normalize-space(@class)," ")," ecl-u-type-paragraph ") and not(ancestor::article or ancestor::figure)]',
            'owid'=>'.//p[contains(concat(" ",normalize-space(@class)," ")," article-block__text ") and not(ancestor::figure)]',
            'onderzoek-amsterdam'=>'.//p[(contains(concat(" ",normalize-space(@class)," ")," mb-40 ") or contains(concat(" ",normalize-space(@class)," ")," mb-56 ")) and not(ancestor::figure)]',
            default=>'.//p[not(ancestor::figure or ancestor::aside or ancestor::footer or ancestor::nav or ancestor::blockquote or contains(@class,"image-block__credits"))]',
        };
        foreach($xp->query($paragraphQuery,$article) as $p){
            if ($type==='game-preservation-society' && preg_match('/©|copyright|rights reserved|courtesy of|the manual (?:begins|says)|catch phrase:/iu',$p->textContent)) continue;
            $paragraphs[]=trim(preg_replace('/\s+/u',' ',$p->textContent));
        }
        $body=implode("\n\n",$paragraphs);
        if (in_array($type,['pbl','eea','us-doe','nsw-office-of-sport'],true) && (
            preg_match('/third.party|third.party content|guest (?:post|author)|auteursrecht van derden|overgenomen van|not covered by|non.commercial|no derivatives/iu',$body)
            || $xp->query('.//*[contains(@class,"byline") or contains(@class,"guest-author")]',$article)->length
        )) return null;
        if ($type==='gamesphere' && ($date<'2026-10-01' || preg_match('/rights reserved|copyright|licen[cs]e terms|licensed under|courtesy of|quoted from|disclosure|sponsor|affiliate/iu',$article->textContent))) return null;
        if ($type==='owid' && (preg_match('/\b(?:data|figures|estimates|statistics) (?:from|by|provided by)\b|\b(?:IRENA|World Bank|UNICEF|WHO|third.party)\b/iu',$body)
            || $xp->query('.//iframe|.//figure',$article)->length)) return null;
        if ($type==='eurostat' && (preg_match('/third.party|external source|copyright|non.commercial|national statistical (?:office|institute)/iu',$body)
            || !preg_match('/\bsource dataset:\s*[a-z0-9_]+/iu',$body))) return null;
        $rightsText=$type==='creative-commons-open-culture'?str_ireplace('Creative Commons ','',$body):$body;
        if (!$title || !$author || mb_strlen($body)<120 || preg_match('/©|all rights reserved|alle rechten voorbehouden|auteursrechtelijke uitzondering|geen toestemming|persbureau|advertorial|gesponsord|creative commons|CC[ -]BY/iu',$rightsText)) return null;
        foreach ($xp->query('.//a[@rel="license"]',$article) as $link) {
            if (rtrim($link->getAttribute('href'),'/')!==rtrim($source['license_url'],'/')) return null;
        }
        try {$published=CarbonImmutable::parse($date);} catch (\Exception) {return null;}
        return ['url'=>$url,'title'=>$title,'body'=>$body,'author'=>$author,'published_at'=>$published,'license'=>$source['license'],'license_url'=>$source['license_url']];
    }
}
