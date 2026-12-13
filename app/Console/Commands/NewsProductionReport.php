<?php

namespace App\Console\Commands;

use App\Services\{NewsCategoryBalance, NewsProductionLog};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class NewsProductionReport extends Command
{
    protected $signature = 'news:production-report {date? : Datum in JJJJ-MM-DD}';
    protected $description = 'Toon het publicatiedoel en de geregistreerde oorzaken voor een nieuwsdag';

    public function handle(NewsProductionLog $log): int
    {
        $date = $this->argument('date') ?? now('Europe/Amsterdam')->toDateString();
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            $this->error('Gebruik een geldige datum in JJJJ-MM-DD.');
            return self::INVALID;
        }

        $target = (int) config('news_stock.per_category');
        $published = DB::table('news_publication_slots')->where('publication_date', $date)
            ->selectRaw('category, COUNT(DISTINCT article_id) AS total')->groupBy('category')->pluck('total', 'category');
        $this->info(sprintf('%s · %d/%d gepubliceerd', $date, $published->sum(), $target * count(NewsCategoryBalance::CATEGORIES)));
        $this->table(['Categorie', 'Gepubliceerd', 'Tekort'], collect(NewsCategoryBalance::CATEGORIES)->map(
            fn ($category) => [$category, $published[$category] ?? 0, max(0, $target - ($published[$category] ?? 0))]
        ));

        $path = $log->path($date);
        if (!is_file($path)) {
            $this->line('Voor deze datum zijn geen gebeurtenissen vastgelegd.');
            return self::SUCCESS;
        }
        foreach (new \SplFileObject($path) as $line) {
            $event = json_decode($line, true);
            if (!is_array($event)) continue;
            $this->line(str_replace(['\r', '\n'], ' ', $line), null, 'v');
            if (!$this->output->isVerbose() && in_array($event['status'] ?? null, ['rejected','insufficient','draft','error','hidden','failed','queued'], true)) {
                $this->line(sprintf('%s · %s · artikel #%s · %s · %s', $event['time'], $event['event'],
                    $event['article_id'], $event['status'], str_replace(["\r","\n"],' ', $event['reason'] ?? 'Geen reden geregistreerd.')));
            }
        }
        return self::SUCCESS;
    }
}
