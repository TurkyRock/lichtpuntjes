<?php
namespace App\Console\Commands;

use App\Services\Maintenance\StorageUsage;
use App\Services\NewsFeeds\OpenNewswire;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class CollectOpenNewswire extends Command
{
    protected $signature = 'news:opennewswire {--status : Toon de laatste zoekronde}';
    protected $description = 'Zoek brongecontroleerde kandidaten via Open Newswire';

    public function handle(OpenNewswire $wire): int
    {
        $key='news-opennewswire:last';
        if ($this->option('status')) {
            $this->line(json_encode(Cache::get($key),JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
            return self::SUCCESS;
        }
        if (!config('news-feeds.opennewswire_enabled') || !config('news-feeds.enabled') || !app(StorageUsage::class)->importsAllowed()) return self::SUCCESS;
        $lock=Cache::lock('news-opennewswire:collect',900);
        if (!$lock->get()) return self::SUCCESS;
        try {
            $result=$wire->collect()+['checked_at'=>now()->toIso8601String()];
            Cache::put($key,$result,now()->addDays(2));
            $this->line(json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
            return $result['errors']===count(OpenNewswire::SEARCHES)||($result['found']===0&&$result['errors']>0)?self::FAILURE:self::SUCCESS;
        } finally {$lock->release();}
    }
}
