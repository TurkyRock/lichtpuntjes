<?php
namespace App\Services;

use App\Models\Article;
use App\Services\NewsFeeds\Rights;
use App\Support\StorySeo;
use Illuminate\Support\Facades\{DB,File};

final class DailyNewsStock
{
    public const MISSING_COUNTRY='Land van het nieuwsfeit nog niet vastgesteld';
    public function day(): string {return now(config('news_stock.timezone'))->toDateString();}
    public function preparationDay(): string
    {
        $at=now(config('news_stock.timezone'));
        return ($at->hour>=22?$at->addDay():$at)->toDateString();
    }
    public function published(string $category): int {
        return DB::table('news_publication_slots')->where('publication_date',$this->day())->where('category',$category)->count();
    }
    public function sourceWindow($query)
    {
        return $query->where('published_at','<=',now())->where(fn($window)=>$window
            ->where('published_at','>=',now()->subDays((int)config('news_stock.source_days',60)))
            ->orWhere(fn($approved)=>$approved->where('status','news_ready')->whereNotNull('news_quality_hash'))
            ->orWhere('source_attribution->editorial_format','background'));
    }
    public function candidates(?string $category=null) {
        return $this->sourceWindow(Article::where('origin','news')->whereNull('hidden_at')->where('status','news_ready'))->when($category,fn($q)=>$q->where('category',$category));
    }
    public function ready(?string $category=null) {
        return $this->candidates($category)->orderBy('published_at')->orderBy('id')->get()->filter(fn($a)=>
            $this->readinessBlocker($a)===null);
    }

    public function readinessBlocker(Article $article): ?string
    {
        return match (true) {
            !StorySeo::readable($article) => 'Nederlandse of Engelse publicatietekst onvolledig',
            !app(NewsTextAudit::class)->current($article) => 'Tekstcontrole ontbreekt of is verouderd',
            !app(Rights::class)->permitted($article) => 'Bronrechten niet bevestigd',
            $this->needsCountry($article) => self::MISSING_COUNTRY,
            !app(ArticlePhotoFinder::class)->current($article) => 'Gekoppeld beeld ontbreekt of is niet meer geldig',
            default => null,
        };
    }
    public function remaining(string $category): int {return max(0,(int)config('news_stock.per_category',10)-$this->published($category));}

    public function needsCountry(Article $article): bool
    {
        return $article->category!=='games' && $this->geography($article)===null;
    }

    public function geography(Article $article): ?string
    {
        return match (true) {
            $article->story_country==='NL' => 'national',
            filled($article->story_country) => 'international',
            default => null,
        };
    }

    public function remainingByGeography(string $category, ?string $date=null): array
    {
        $published=DB::table('news_publication_slots as slots')->leftJoin('articles','articles.id','=','slots.article_id')
            ->where('slots.publication_date',$date??$this->day())->where('slots.category',$category)->get(['articles.story_country']);
        $target=(int)config('news_stock.per_category');
        $left=max(0,$target-$published->count());
        if ($category==='games') return ['any'=>$left];
        $national=min($target,(int)config('news_stock.national',7));
        $nl=min($left,max(0,$national-$published->where('story_country','NL')->count()));
        return ['national'=>$nl,'international'=>$left-$nl];
    }

    public function closedCategories(): array
    {
        if ($this->preparationDay() !== $this->day()) return [];
        $counts = app(NewsProductionLog::class)->suitableByCategory($this->day());
        $target = (int) config('news_stock.suitable_per_category', 20);
        return DB::table('news_publication_slots')->where('publication_date', $this->day())
            ->groupBy('category')->havingRaw('COUNT(*) >= ?', [(int) config('news_stock.per_category', 10)])
            ->pluck('category')->filter(fn ($category) => ($counts[$category] ?? 0) >= $target)->values()->all();
    }

    public function sourceCounts($articles): array
    {
        return $articles->countBy(fn(Article $article)=>$article->source_attribution['source_key']??$article->source_name)->all();
    }

    public function mixedCount($articles): int
    {
        return array_sum(array_map(fn(int $count)=>min(6,$count),$this->sourceCounts($articles)));
    }

    /** Keep publication counts when upgrading midway through a day. Called under the category lock. */
    public function importLegacy(string $category): void {
        $base=(string)config('news_hourly.state_file');
        $paths=[$base,dirname($base).'/categories/'.$category.'/state.json'];
        foreach([dirname($base).'/completed',dirname($base).'/categories/'.$category.'/completed'] as $directory){
            foreach(File::glob($directory.'/*.json') as $path)$paths[]=$path;
        }
        foreach($paths as $path){
            if(!File::exists($path))continue;
            $state=json_decode(File::get($path),true,512,JSON_THROW_ON_ERROR);
            if(!preg_match('/^\d{4}-\d{2}-\d{2}-\d{2}$/D',$state['hour']??''))continue;
            $at=\Carbon\CarbonImmutable::createFromFormat('!Y-m-d-H',$state['hour'],'UTC')->timezone(config('news_stock.timezone'));
            if($at->toDateString()!==$this->day())continue;
            foreach($state['selected']??[] as $id=>$selected){
                if($selected!==$category || !Article::whereKey($id)->where('status','published')->exists())continue;
                DB::table('news_publication_slots')->insertOrIgnore(['publication_date'=>$this->day(),'publication_hour'=>$at->hour,
                    'category'=>$category,'article_id'=>$id,'created_at'=>now()]);
            }
        }
    }

    public function next(string $category): ?Article {
        $published=DB::table('news_publication_slots')->join('articles','articles.id','=','news_publication_slots.article_id')
            ->where('publication_date',$this->day())->get(['articles.source_attribution','articles.source_name','articles.story_country']);
        $counts=$published->countBy(fn($row)=>(json_decode($row->source_attribution??'{}',true)['source_key']??$row->source_name));
        $remaining=$this->remainingByGeography($category);
        $retroLimitReached=$category==='games' && DB::table('news_publication_slots')->join('articles','articles.id','=','news_publication_slots.article_id')
            ->where('publication_date',$this->day())->where('news_publication_slots.category','games')
            ->where('articles.source_attribution->retro_game_feature',true)->count()>=2;
        $eligible=$this->ready($category)->filter(fn($a)=>($remaining['any']??$remaining[$this->geography($a)]??0)>0
            && (!$retroLimitReached || empty($a->source_attribution['retro_game_feature'])))
            ->sortBy(fn($a)=>[
                (int)($counts[$a->source_attribution['source_key']??$a->source_name]??0),
                (int)(($a->source_attribution['editorial_format']??null)==='background'),
                NewsEditorialQuality::topicRank((string)$a->source_title,$a->source_description),
            ]);
        // Give older approvals their turn even when fresh stories keep arriving.
        $overdue=$eligible->filter(fn($a)=>$a->updated_at?->lte(now()->subDay()))
            ->sortBy(fn($a)=>[$a->updated_at->timestamp,$a->id])->first();
        if($overdue)return $overdue;
        $first=$eligible->first();
        if($first===null || $this->geography($first)!=='international')return $first;

        $countryCounts=$published->whereNotNull('story_country')->countBy('story_country');
        return $eligible->filter(fn($article)=>$this->geography($article)==='international')
            ->sortBy(fn($article)=>$countryCounts->get($article->story_country,0))->first();
    }
    public function snapshot(): array {
        $ready=$this->ready()->groupBy('category');$categories=[];
        $target=(int)config('news_stock.per_category',10);
        $preparationDate=$this->preparationDay();
        $suitable = app(NewsProductionLog::class)->suitableByCategory($this->day());
        $suitableTarget = (int) config('news_stock.suitable_per_category', 20);
        foreach(NewsCategoryBalance::CATEGORIES as $category){
            $prepared=$ready->get($category,collect());
            $published=$this->published($category);$count=$prepared->count();
            $remaining=$this->remainingByGeography($category);
            $toPrepare=$preparationDate===$this->day()?$remaining:$this->remainingByGeography($category,$preparationDate);
            $groups=$prepared->groupBy(fn(Article $article)=>$this->geography($article));
            $readyByGeography=[];
            foreach(['national','international'] as $geography){
                $readyByGeography[$geography]=$groups->get($geography,collect())->count();
            }
            foreach($toPrepare as $geography=>$amount){
                $toPrepare[$geography]=max(0,$amount-($readyByGeography[$geography]??$count));
            }
            $waiting=$this->sourceWindow(Article::where('origin','news')->whereNull('hidden_at')->where('category',$category))->whereIn('status',['pending','error','news_ready'])->count();
            $categories[$category]=['label'=>StorySeo::CATEGORIES[$category][0],'ready'=>$count,'published_today'=>$published,'target'=>$target,
                'suitable_today'=>$suitable[$category]??0,'suitable_target'=>$suitableTarget,
                'remaining_by_geography'=>$remaining,'ready_by_geography'=>$readyByGeography,'needed_for_preparation'=>$toPrepare,
                'background_ready'=>$prepared->filter(fn($article)=>($article->source_attribution['editorial_format']??null)==='background')->count(),
                'sources'=>count($this->sourceCounts($prepared)),'mixed_ready'=>$this->mixedCount($prepared),
                'needed'=>array_sum($toPrepare),'processing'=>max(0,$waiting-$count)];
        }
        return ['date'=>$this->day(),'hour'=>now(config('news_stock.timezone'))->format('Y-m-d H:00'),'preparation_date'=>$preparationDate,'publication_hours'=>config('news_stock.publication_hours'),'publication_mode'=>'hourly',
            'suitable_today'=>array_sum($suitable),'suitable_target'=>$suitableTarget*count(NewsCategoryBalance::CATEGORIES),
            'target'=>$target*count(NewsCategoryBalance::CATEGORIES),'categories'=>$categories];
    }
}
