<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\PositiveMoment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HeartNamesTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_verified_admins_can_see_names_on_visible_items(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin'=>true])->save();
        $author = User::factory()->create();
        $reader = User::factory()->create(['name'=>'Robin']);
        $suspended = User::factory()->create();
        $suspended->forceFill(['is_suspended'=>true])->save();
        $article = Article::create(['origin'=>'community','author_id'=>$author->id,
            'status'=>'published','fingerprint'=>hash('sha256','heart-names-test'),
            'source_title'=>'Test','source_name'=>'Community','source_url'=>'https://example.test/test',
            'category'=>'community']);
        $moment = PositiveMoment::create(['user_id'=>$author->id,'body'=>'Een kleine test.',
            'visibility'=>'public','status'=>'approved','moment_date'=>today(),'ai_accepted_at'=>now()]);
        foreach ([$reader, $suspended] as $user) {
            $heart = ['user_id'=>$user->id,'created_at'=>now()];
            DB::table('user_article_likes')->insert($heart+['article_id'=>$article->id]);
            DB::table('moment_hearts')->insert($heart+['moment_id'=>$moment->id]);
        }

        $urls = ['/hartjes/artikel/'.$article->id, '/hartjes/moment/'.$moment->id];
        foreach ($urls as $url) $this->getJson($url)->assertUnauthorized();
        foreach ($urls as $url) $this->actingAs($reader)->getJson($url)->assertForbidden();
        foreach ($urls as $url) $this->actingAs($admin)->getJson($url)->assertOk()
            ->assertExactJson(['members'=>[['name'=>'Robin','photo'=>null]],'next_page'=>null]);

        $moment->update(['visibility'=>'private']);
        $article->update(['hidden_at'=>now()]);
        foreach ($urls as $url) $this->getJson($url)->assertNotFound();
    }
}
