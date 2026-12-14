<?php
namespace Tests\Feature;

use App\Services\NewsFeeds\{FeedReader,LocalTips};
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LocalTipsTest extends TestCase
{
    public function test_local_headlines_are_only_hints_for_approved_sources(): void
    {
        $date=now()->subHour()->toRssString();
        $old=now()->subDays(4)->toRssString();
        Http::fake([
            'https://sleutelstad.nl/feed/'=>Http::response("<rss><channel>
            <item><title>Vrijwilligers openen speeltuin in Leiden</title><link>https://sleutelstad.nl/feest/?utm_source=test</link><pubDate>$date</pubDate></item>
            <item><title>Vrijwilligers openen speeltuin</title><link>https://example.org/fout</link><pubDate>$date</pubDate></item>
            <item><title>Benefiet in Leiden</title><link>https://sleutelstad.nl/oud/</link><pubDate>$old</pubDate></item>
            </channel></rss>"),
            '*'=>Http::response('',503),
        ]);
        $tips=app(LocalTips::class);
        $tips->refresh(app(FeedReader::class));
        $this->assertSame(['https://sleutelstad.nl/feest/'],array_column($tips->all(),'url'));
        $topics=[$tips->keywords($tips->all()[0]['title'])];
        $this->assertTrue($tips->matches('Nieuwe speeltuin voor kinderen in Leiden',$topics));
        $this->assertFalse($tips->matches('Nieuwe woningen in Leiden',$topics));
        Http::assertSentCount(6);
    }
}
