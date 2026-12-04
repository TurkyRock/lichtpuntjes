<?php
namespace Tests\Feature;

use App\Models\{Article, User};
use App\Services\NewsPreferences;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class NewsPersonalisationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['news-feeds.strict_publisher_rights'=>false]);
    }

    private function story(array $extra = []): Article
    {
        $id = (string) Str::uuid();
        return Article::withoutEvents(fn()=>Article::create(array_merge([
            'fingerprint'=>hash('sha256', $id), 'source_title'=>'Test story',
            'source_name'=>'Test', 'source_url'=>'https://example.org/'.$id,
            'origin'=>'news', 'status'=>'published', 'category'=>'science',
            'published_at'=>now(), 'nl'=>['title'=>'Goed nieuws', 'teaser'=>'Nieuws', 'body'=>['Verhaal']],
            'en'=>['title'=>'Good news', 'teaser'=>'News', 'body'=>['Story']],
        ], $extra)));
    }

    private function member(array $extra = []): User
    {
        return User::forceCreate(['name'=>'Test', 'email'=>'test@example.org', 'password'=>'password',
            'email_verified_at'=>now(), 'community_accepted_at'=>now(),
            'news_preferences'=>array_merge(['enabled'=>true, 'geography'=>'mixed',
                'interests'=>array_values(array_diff(array_keys(NewsPreferences::TOPICS), ['science']))], $extra)]);
    }

    public function test_technology_does_not_promote_untagged_science(): void
    {
        $nature = $this->story(['category'=>'nature', 'interest_topics'=>['nature'], 'published_at'=>now()->subDay()]);
        $this->story();
        $this->story();
        $this->actingAs($this->member())->getJson('/news/feed?view=for-you')->assertOk()
            ->assertJsonPath('personalized', true)->assertJsonPath('articles.0.id', (string)$nature->id);
    }

    public function test_explicit_interests_come_before_category_variety_and_local_bonus(): void
    {
        $preferred = [];
        for ($i=0; $i<4; $i++) $preferred[] = (string)$this->story(['category'=>'nature', 'interest_topics'=>['nature'], 'published_at'=>now()->subDay()])->id;
        $this->story(['interest_topics'=>['science'], 'story_country'=>'NL', 'story_places'=>['arnhem'], 'audience_groups'=>['40-59']]);
        $items = $this->actingAs($this->member(['place'=>'Arnhem', 'age_group'=>'40-59', 'geography'=>'netherlands']))
            ->getJson('/news/feed?view=for-you')->assertOk()->json('articles');
        $this->assertEqualsCanonicalizing($preferred, array_column(array_slice($items, 0, 4), 'id'));
    }

    public function test_muted_topics_stay_below_later_rounds_of_preferred_stories(): void
    {
        for ($i=0; $i<4; $i++) $this->story(['category'=>'nature', 'interest_topics'=>['nature']]);
        $muted = $this->story(['interest_topics'=>['technology', 'science']]);
        $this->actingAs($this->member(['less_topics'=>['science']]))->getJson('/news/feed?view=for-you')
            ->assertOk()->assertJsonPath('articles.4.id', (string)$muted->id);
    }

    public function test_tagged_technology_can_still_match_and_all_view_ignores_preferences(): void
    {
        $technology = $this->story(['interest_topics'=>['technology'], 'published_at'=>now()->subDay()]);
        $science = $this->story(['interest_topics'=>['science']]);
        $this->actingAs($this->member())->getJson('/news/feed?view=for-you')->assertOk()
            ->assertJsonPath('articles.0.id', (string)$technology->id);
        $this->getJson('/news/feed?view=all')->assertOk()->assertJsonPath('personalized', false)
            ->assertJsonPath('articles.0.id', (string)$science->id);
    }
}
