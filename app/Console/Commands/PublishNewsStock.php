<?php
namespace App\Console\Commands;

use App\Models\Article;
use App\Services\{DailyNewsStock,NewsCategoryBalance,NewsDuplicates,NewsImportLock};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PublishNewsStock extends Command
{
    protected $signature='news:publish-stock {--category= : Publiceer alleen deze categorie} {--refill : Vul daarna de voorraad aan}';
    protected $description='Publiceer maximaal één gecontroleerd artikel per categorie per publicatie-uur';
    public function handle(DailyNewsStock $stock): int {
        if(!config('news_stock.enabled'))return self::SUCCESS;
        $requestedCategory=$this->option('category');
        $category=$requestedCategory;
        if($category!==null && !in_array($category,NewsCategoryBalance::CATEGORIES,true))return self::INVALID;
        $publicationFailed=false;
        foreach($category===null?NewsCategoryBalance::CATEGORIES:[$category] as $category){
            $lock=null;
            try {
                // Leave the category lock available for preparation once this hour is filled.
                $now=now(config('news_stock.timezone'));
                if(DB::table('news_publication_slots')->where([
                    'publication_date'=>$now->toDateString(),'publication_hour'=>$now->hour,'category'=>$category,
                ])->exists())continue;
                $candidateLock=new NewsImportLock(120,$category);
                if(!$candidateLock->get())continue;
                $lock=$candidateLock;
                $at=now(config('news_stock.timezone'));
                if(!in_array($at->hour,config('news_stock.publication_hours'),true))continue;
                $stock->importLegacy($category);
                $slot=['publication_date'=>$at->toDateString(),'publication_hour'=>$at->hour,'category'=>$category];
                if(DB::table('news_publication_slots')->where($slot)->exists())continue;
                if($stock->remaining($category)===0)continue;
                $article=$stock->next($category);
                if(!$article){$this->line($category.': wacht op een volledig goedgekeurd voorraadartikel.');continue;}
                if(app(NewsDuplicates::class)->hideIfDuplicate($article)){$article->save();continue;}
                DB::transaction(function()use($article,$slot,$stock,$category){
                    $locked=Article::whereKey($article->id)->lockForUpdate()->firstOrFail();
                    if($locked->status!=='news_ready' || $locked->hidden_at || $locked->category!==$category
                        || $stock->readinessBlocker($locked)!==null)return;
                    $at=now(config('news_stock.timezone'));
                    if($at->toDateString()!==$slot['publication_date'] || $at->hour!==$slot['publication_hour'] || $stock->remaining($category)===0)return;
                    if(DB::table('news_publication_slots')->where($slot)->exists())return;
                    if(!DB::table('news_publication_slots')->insertOrIgnore($slot+['scheduled_hour'=>true,'article_id'=>$locked->id,'created_at'=>now()]))return;
                    $attribution=$locked->source_attribution??[];
                    $attribution['original_published_at']??=$locked->published_at?->toIso8601String();
                    $locked->update(['status'=>'published','published_at'=>now(),'source_attribution'=>$attribution]);
                    if($locked->fresh()->status!=='published')throw new \RuntimeException('Publicatiecontrole hield artikel tegen.');
                });
            } catch (\Exception $error) {
                if (!$this->option('refill')) throw $error;
                report($error);
                $this->error($category.': publicatie mislukt. Voorraadverwerking gaat verder.');
                $publicationFailed=true;
            } finally {$lock?->release();}
        }
        if ($this->option('refill')) {
            $options = ['--refill'=>true];
            if ($requestedCategory !== null) $options['--category'] = $requestedCategory;
            $refillStatus=$this->call('news:reserve', $options);
            return $publicationFailed ? self::FAILURE : $refillStatus;
        }
        return self::SUCCESS;
    }
}
