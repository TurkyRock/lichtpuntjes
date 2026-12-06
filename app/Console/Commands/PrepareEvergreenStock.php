<?php
namespace App\Console\Commands;

use App\Models\Article;
use App\Services\Maintenance\StorageUsage;
use App\Services\NewsCategoryBalance;
use App\Services\NewsDuplicates;
use App\Services\NewsFeeds\Rights;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class PrepareEvergreenStock extends Command
{
    protected $signature = 'news:evergreen {--verify : Controleer de bronlinks zonder artikelen op te slaan}';
    protected $description = 'Controleer geselecteerde achtergrondbronnen en zet nieuwe kandidaten klaar voor redactie';

    public function handle(Rights $rights, NewsDuplicates $duplicates): int
    {
        $verify = $this->option('verify');
        if (!$verify && (!config('news_stock.enabled') || !app(StorageUsage::class)->importsAllowed())) return self::SUCCESS;
        $closed = $verify ? [] : app(\App\Services\DailyNewsStock::class)->closedCategories();
        foreach (config('news_evergreen', []) as $category => $urls) {
            if (!in_array($category, NewsCategoryBalance::CATEGORIES, true)) continue;
            if (in_array($category, $closed, true)) continue;
            foreach ($urls as $url) {
                $fingerprint = hash('sha256', $url);
                if (!$verify && (Article::where('fingerprint',$fingerprint)->exists() || Cache::has('evergreen-retry:'.$fingerprint))) continue;
                try {
                    $source = $rights->original($url);
                } catch (\Exception) {
                    $source = null;
                }
                if (!$source || $source['published_at']->isFuture()) {
                    if (!$verify) Cache::put('evergreen-retry:'.$fingerprint,true,now()->addHours(12));
                    $this->warn($category.': broncontrole niet geslaagd voor '.$url);
                    continue;
                }
                if ($verify) {$this->line($category.': gecontroleerd — '.$source['title']);continue;}
                $values = [
                    'origin'=>'news','status'=>'pending','category'=>$category,'source_url'=>$url,
                    'source_name'=>config('news-feeds.sources.'.$source['attribution']['source_key'].'.name'),
                    'source_title'=>mb_substr($source['title'],0,1000),'source_description'=>mb_substr($source['body'],0,12000),
                    'source_attribution'=>$source['attribution']+['editorial_format'=>'background'],
                    'published_at'=>$source['published_at'],
                ];
                Cache::lock('lichtpunt-news-title-import',30)->block(3,function()use($duplicates,$values,$fingerprint){
                    if ($duplicates->find(new Article($values))) {Cache::put('evergreen-retry:'.$fingerprint,true,now()->addDay());return;}
                    $article = Article::firstOrCreate(['fingerprint'=>$fingerprint], $values);
                    if ($article->wasRecentlyCreated) $this->line('#'.$article->id.' wacht op redactie en beeld.');
                });
            }
        }
        return self::SUCCESS;
    }
}
