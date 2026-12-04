<?php
namespace App\Console\Commands;

use App\Models\Article;
use App\Services\{DailyNewsStock,NewsCategoryBalance,NewsDuplicates,NewsImportLock};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PublishNewsStock extends Command
{
    protected $signature='news:publish-stock {--category= : Publiceer alleen deze categorie}';
    protected $description='Publiceer per uur een gecontroleerd voorraadartikel per categorie, maximaal tien per dag';
    public function handle(DailyNewsStock $stock): int {
        if(!config('news_stock.enabled'))return self::SUCCESS;
        $at=now(config('news_stock.timezone'));
        if(!in_array($at->hour,config('news_stock.publication_hours'),true))return self::SUCCESS;
        $category=$this->option('category');
        if($category!==null && !in_array($category,NewsCategoryBalance::CATEGORIES,true))return self::INVALID;
        if (!$stock->releaseReady()) return self::SUCCESS;
        foreach($category===null?NewsCategoryBalance::CATEGORIES:[$category] as $category){
            $lock=new NewsImportLock(120,$category);if(!$lock->get())continue;
            try {
                $stock->importLegacy($category);
                $slot=['publication_date'=>$at->toDateString(),'publication_hour'=>$at->hour,'category'=>$category];
                if($stock->remaining($category)===0 || DB::table('news_publication_slots')->where($slot)->exists())continue;
                $article=$stock->next($category);
                if(!$article){$this->line($category.': wacht op een volledig goedgekeurd voorraadartikel.');continue;}
                if(app(NewsDuplicates::class)->hideIfDuplicate($article)){$article->save();continue;}
                if(now(config('news_stock.timezone'))->format('Y-m-d-H')!==$at->format('Y-m-d-H'))continue;
                DB::transaction(function()use($article,$slot){
                    $locked=Article::whereKey($article->id)->lockForUpdate()->firstOrFail();
                    if($locked->status!=='news_ready' || $locked->hidden_at)return;
                    if(!DB::table('news_publication_slots')->insertOrIgnore($slot+['article_id'=>$locked->id,'created_at'=>now()]))return;
                    $changes=['status'=>'published'];
                    if (($locked->source_attribution['editorial_format']??null)==='background') $changes['published_at']=now();
                    $locked->update($changes);
                    if($locked->fresh()->status!=='published')throw new \RuntimeException('Publicatiecontrole hield artikel tegen.');
                });
            } finally {$lock->release();}
        }
        return self::SUCCESS;
    }
}
