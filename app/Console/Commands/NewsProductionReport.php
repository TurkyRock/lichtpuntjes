<?php

namespace App\Console\Commands;

use App\Models\Article;
use App\Services\{NewsCategoryBalance, NewsProductionLog};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class NewsProductionReport extends Command
{
    protected $signature = 'news:production-report {date? : Datum in JJJJ-MM-DD} {--summary : Toon alleen de aantallen en uurvakken}';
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
        $slots = DB::table('news_publication_slots')->join('articles','articles.id','=','news_publication_slots.article_id')
            ->where('publication_date',$date)->whereIn('article_id',Article::visible()->select('articles.id'))
            ->get(['news_publication_slots.category','publication_hour','article_id','story_country'])->groupBy('category');
        $at = now(config('news_stock.timezone'));
        $elapsed = array_filter(config('news_stock.publication_hours'),fn(int $hour)=>
            $date < $at->toDateString() || ($date === $at->toDateString() && $hour < $at->hour));
        $categories = collect(NewsCategoryBalance::CATEGORIES)->map(function (string $category) use ($slots,$elapsed,$target): array {
            $rows=$slots->get($category,collect());
            $articles=$rows->unique('article_id');
            $national=$articles->where('story_country','NL')->count();
            $international=$articles->filter(fn($item)=>filled($item->story_country) && $item->story_country!=='NL')->count();
            $total=$articles->count();
            $hours=$rows->groupBy('publication_hour');
            $formatHours=fn($values)=>implode(', ',array_map(fn($hour)=>sprintf('%02d:00',$hour),$values))?:'–';
            return [$category,$total,$national,$international,$total-$national-$international,max(0,$target-$total),
                $formatHours(array_diff($elapsed,$hours->keys()->all())),
                $formatHours($hours->filter(fn($items)=>$items->unique('article_id')->count()>1)->keys()->all())];
        });
        $this->info(sprintf('%s · %d/%d live', $date, $categories->sum(1), $target * count(NewsCategoryBalance::CATEGORIES)));
        $this->table(['Categorie','Live','NL','Internationaal','Land onbekend','Tekort','Gemiste uren','Meer dan één'],$categories);
        if ($this->option('summary')) return self::SUCCESS;

        $path = $log->path($date);
        if (!is_file($path)) {
            $this->line('Voor deze datum zijn geen gebeurtenissen vastgelegd.');
            return self::SUCCESS;
        }
        foreach (new \SplFileObject($path) as $line) {
            $event = json_decode($line, true);
            if (!is_array($event)) continue;
            $this->line(rtrim($line), null, 'v');
            if (!$this->output->isVerbose() && in_array($event['event'] ?? null,['schaduwcontrole','tekstherstel','herbeoordeling'],true)) {
                $this->line(sprintf('%s · artikel #%s · %s · %s · %s',
                    ucfirst($event['event']), $event['article_id'], $event['model'], $event['status'],
                    isset($event['extra_ms']) ? number_format($event['extra_ms'] / 1000, 1, ',', '').' s extra rekentijd' : 'duur onbekend'));
                if (isset($event['decision'])) $this->line('  Tweede oordeel · '.$event['decision']);
                foreach ($event['eerste_controle'] ?? [] as $note) {
                    $this->line('  Eerste controle · '.str_replace(["\r","\n"],' ',$note));
                }
                foreach ($event['verschillen'] ?? [] as $check => $note) {
                    $this->line('  '.$check.' · '.str_replace(["\r","\n"],' ',$note));
                }
                if (isset($event['reason'])) $this->line('  Fout · '.$event['reason']);
                continue;
            }
            if (!$this->output->isVerbose() && in_array($event['status'] ?? null, ['rejected','insufficient','draft','error','hidden','failed','queued'], true)) {
                $this->line(sprintf('%s · %s · artikel #%s · %s · %s', $event['time'], $event['event'],
                    $event['article_id'], $event['status'], str_replace(["\r","\n"],' ', $event['reason'] ?? 'Geen reden geregistreerd.')));
            }
        }
        return self::SUCCESS;
    }
}
