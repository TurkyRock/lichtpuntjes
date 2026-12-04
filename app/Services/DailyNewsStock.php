<?php
namespace App\Services;

use App\Models\Article;
use App\Services\NewsFeeds\Rights;
use App\Support\StorySeo;
use Illuminate\Support\Facades\{DB,File};

final class DailyNewsStock
{
    public function day(): string {return now(config('news_stock.timezone'))->toDateString();}
    public function published(string $category): int {
        return DB::table('news_publication_slots')->where('publication_date',$this->day())->where('category',$category)->count();
    }
    public function candidates(?string $category=null) {
        return Article::where('origin','news')->whereNull('hidden_at')->where('status','news_ready')
            ->whereBetween('published_at',[now()->subDays(config('news_stock.enabled')?(int)config('news_stock.source_days',60):30),now()])->when($category,fn($q)=>$q->where('category',$category));
    }
    public function ready(?string $category=null) {
        $photos=app(ArticlePhotoFinder::class);$rights=app(Rights::class);$audit=app(NewsTextAudit::class);
        return $this->candidates($category)->orderBy('published_at')->orderBy('id')->get()->filter(fn($a)=>
            StorySeo::readable($a) && $audit->current($a) && $rights->permitted($a) && $photos->current($a));
    }
    public function remaining(string $category): int {return max(0,(int)config('news_stock.per_category',10)-$this->published($category));}

    public function sourceCounts($articles): array
    {
        return $articles->countBy(fn(Article $article)=>$article->source_attribution['source_key']??$article->source_name)->all();
    }

    public function mixedCount($articles): int
    {
        return array_sum(array_map(fn(int $count)=>min(6,$count),$this->sourceCounts($articles)));
    }

    public function released(): bool
    {
        return \Illuminate\Support\Facades\Cache::has('news-stock-release-v1:'.$this->day());
    }

    public function releaseReady(): bool
    {
        $key='news-stock-release-v1:'.$this->day();
        if ($this->released()) return true;
        $ready=$this->ready()->groupBy('category');
        foreach (NewsCategoryBalance::CATEGORIES as $category) {
            if ($this->mixedCount($ready->get($category,collect()))<(int)config('news_stock.per_category',10)) return false;
        }
        \Illuminate\Support\Facades\Cache::put($key,true,now()->addDays(2));
        return true;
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

    /** Prefer a publisher used least today, then the oldest still-current story. */
    public function next(string $category): ?Article {
        $counts=DB::table('news_publication_slots')->join('articles','articles.id','=','news_publication_slots.article_id')
            ->where('publication_date',$this->day())->get(['articles.source_attribution','articles.source_name'])
            ->countBy(fn($row)=>(json_decode($row->source_attribution??'{}',true)['source_key']??$row->source_name));
        return $this->ready($category)->sortBy(fn($a)=>$counts[$a->source_attribution['source_key']??$a->source_name]??0)->first();
    }
    public function snapshot(): array {
        $ready=$this->ready()->groupBy('category');$categories=[];
        foreach(NewsCategoryBalance::CATEGORIES as $category){
            $published=$this->published($category);$count=$ready->get($category)?->count()??0;
            $waiting=Article::where('origin','news')->whereNull('hidden_at')->where('category',$category)
                ->whereBetween('published_at',[now()->subDays(config('news_stock.enabled')?(int)config('news_stock.source_days',60):30),now()])->whereIn('status',['pending','error','news_ready'])->count();
            $categories[$category]=['ready'=>$count,'published_today'=>$published,'target'=>10,
                'sources'=>count($this->sourceCounts($ready->get($category,collect()))),'mixed_ready'=>$this->mixedCount($ready->get($category,collect())),
                'needed'=>max(0,10-$published-$this->mixedCount($ready->get($category,collect()))),'processing'=>max(0,$waiting-$count)];
        }
        return ['date'=>$this->day(),'publication_hours'=>config('news_stock.publication_hours'),
            'target'=>70,'categories'=>$categories];
    }
}
