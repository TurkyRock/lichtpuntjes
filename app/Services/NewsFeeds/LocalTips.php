<?php

namespace App\Services\NewsFeeds;

use App\Services\NewsEditorialQuality;
use Illuminate\Support\Facades\Cache;

/** Only discover topics. Local publishers are never added to the publication allowlist. */
final class LocalTips
{
    private const OUTLETS = [
        'sleutelstad.nl' => 'Sleutelstad · Leiden',
        'www.haarlemupdates.nl' => 'Haarlem updates',
        'www.rtvfocuszwolle.nl' => 'RTV Focus Zwolle',
        'www.oogtv.nl' => 'OOG Groningen',
        'www.deorkaan.nl' => 'De Orkaan · Zaanstreek',
        'www.tilburgers.nl' => 'Tilburgers',
    ];

    public function refresh(FeedReader $reader): void
    {
        $tips = [];
        $checks = [];
        foreach (self::OUTLETS as $host => $name) {
            $source = ['hosts'=>[$host], 'paths'=>['/']];
            $found = [];
            try {
                $xml = $reader->download("https://{$host}/feed/", $source);
                foreach ($reader->parse($xml, $source) as $entry) {
                    $title = $entry['title'];
                    if ($entry['published_at']->lt(now()->subDays(3))) continue;
                    if (NewsEditorialQuality::topicRank($title,$entry['body']??null)>1
                        && !NewsEditorialQuality::preferredTopic($title)
                        && !preg_match('/buurtfeest|inzamelingsactie|benefiet|jubileum|samenwerking|overwinning|kampioen|winterwereld|lichtjesfeest|speeltuin|opgeknapt|buurtbewoners|feestelijk|goede doel|adoptie|bloeit/iu', $title)) continue;
                    $url = explode('?', $entry['url'])[0];
                    $found[$url] = ['title'=>$title, 'outlet'=>$name, 'url'=>$url, 'timestamp'=>$entry['published_at']->timestamp];
                }
                $message = count($found).' lokale tips voor de redactie';
            } catch (\Exception $e) {
                $message = 'Lokale feed tijdelijk niet beschikbaar';
                $found = array_filter($this->all(), fn($tip)=>$tip['outlet']===$name);
            }
            $tips = array_merge($tips, array_values($found));
            $checks[] = ['source'=>$name, 'message'=>$message, 'time'=>now('Europe/Amsterdam')->format('H:i:s')];
        }
        Cache::put('news-local-tips', collect($tips)->sortByDesc('timestamp')->values()->all(), now()->addHours(4));
        Cache::put('news-local-checks', $checks, now('Europe/Amsterdam')->endOfDay());
    }

    public function all(): array
    {
        $since = now()->subDays(3)->timestamp;
        return array_filter(Cache::get('news-local-tips', []), fn($tip)=>$tip['timestamp'] >= $since);
    }

    public function keywords(string $title): array
    {
        preg_match_all('/\b\p{L}{5,}\b/u', mb_strtolower($title), $matches);
        return array_diff(array_unique($matches[0]), ['nieuwe','eerste','tweede','samen','wordt','worden','maakt','krijgt','komen','kunnen','hebben','tegen','tijdens','grote','steeds','opnieuw','vanaf','onder','tussen','meer']);
    }

    public function matches(string $title, array $topics): bool
    {
        $words = $this->keywords($title);
        foreach ($topics as $topic) {
            if (count(array_intersect($words, $topic)) >= 2) return true;
        }
        return false;
    }
}
