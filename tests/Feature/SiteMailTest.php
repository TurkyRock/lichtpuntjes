<?php

namespace Tests\Feature;

use App\Mail\SiteMail;
use App\Models\{Article, Comment, MomentReply, PositiveMoment, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Mail, URL};
use Tests\TestCase;

class SiteMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_update_goes_only_to_verified_opted_in_users_once_and_can_be_stopped(): void
    {
        config(['site-mail.enabled'=>true]);
        Mail::fake();
        $recipient=User::factory()->create();
        $recipient->forceFill(['site_mail_preferences'=>['locale'=>'nl','updates'=>now()->toIso8601String()]])->save();
        User::factory()->create();
        User::factory()->unverified()->create()->forceFill([
            'site_mail_preferences'=>['locale'=>'nl','updates'=>now()->toIso8601String()],
        ])->save();

        $options=['kind'=>'updates','--subject'=>'Nieuw bij Lichtpuntjes','--message'=>'Een nieuwe functie.'];
        $this->artisan('site:mail',$options)->assertSuccessful();
        Mail::assertNothingSent();
        $this->artisan('site:mail',$options+['--send'=>true])->assertSuccessful();
        $this->artisan('site:mail',$options+['--send'=>true])->assertSuccessful();
        Mail::assertSentCount(1);
        Mail::assertSent(SiteMail::class,fn(SiteMail $mail)=>$mail->hasTo($recipient->email));

        $url=URL::signedRoute('site-mail.unsubscribe',['user'=>$recipient->id,'kind'=>'updates']);
        $this->get($url)->assertOk();
        $this->assertArrayHasKey('updates',$recipient->fresh()->site_mail_preferences);
        $this->post($url)->assertOk();
        $this->assertArrayNotHasKey('updates',$recipient->fresh()->site_mail_preferences);
    }

    public function test_account_preferences_are_independent_opt_ins(): void
    {
        $member=User::factory()->create();
        $this->actingAs($member)->get('/profiel/mail')->assertOk()->assertSee('Mailvoorkeuren');
        $this->actingAs($member)->post('/profiel/mail',['site_mail'=>['daily'=>'1','replies'=>'1']])->assertRedirect();
        $this->assertArrayHasKey('daily',$member->fresh()->site_mail_preferences);
        $this->assertArrayHasKey('replies',$member->fresh()->site_mail_preferences);
        $this->assertArrayNotHasKey('updates',$member->fresh()->site_mail_preferences);
        $this->actingAs($member)->post('/profiel/mail',[])->assertRedirect();
        $this->assertArrayNotHasKey('daily',$member->fresh()->site_mail_preferences);
    }

    public function test_daily_highlights_and_only_approved_moment_replies_are_delivered(): void
    {
        config(['site-mail.enabled'=>true]);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-02 18:25:00','Europe/Amsterdam'));
        Mail::fake();
        $owner=User::factory()->create();
        $sender=User::factory()->create();
        $consentedAt=now()->subDay()->toIso8601String();
        $owner->forceFill(['site_mail_preferences'=>['locale'=>'nl','daily'=>$consentedAt,'replies'=>$consentedAt]])->save();
        $article=Article::create(['origin'=>'community','author_id'=>$owner->id,'status'=>'published','source_url'=>'https://example.test/story',
            'fingerprint'=>hash('sha256','site-mail-digest'),'source_title'=>'Test','source_name'=>'Community','category'=>'community',
            'nl'=>['title'=>'Een fijn bericht','body'=>['Een alinea.']],'en'=>['title'=>'A lovely story','body'=>['A paragraph.']]]);
        DB::table('daily_spotlights')->insert(['edition_date'=>'2026-12-02','article_id'=>$article->id]);
        DB::table('article_reads')->insert(['article_id'=>$article->id,'read_date'=>'2026-12-02','visitor_hash'=>str_repeat('a',64)]);
        DB::table('user_article_likes')->insert(['article_id'=>$article->id,'user_id'=>$sender->id,'created_at'=>now()->utc()]);
        $moment=PositiveMoment::create(['user_id'=>$owner->id,'body'=>'Een klein gelukje.','visibility'=>'public','status'=>'approved','moment_date'=>'2026-12-02','ai_accepted_at'=>now()]);
        $reply=MomentReply::create(['user_id'=>$sender->id,'moment_id'=>$moment->id,'body'=>'Een fijne reactie.']);
        $this->artisan('site:mail',['kind'=>'replies','--send'=>true])->assertSuccessful();
        Mail::assertNothingSent();
        $reply->update(['status'=>'approved','approved_at'=>now()->subHour()->utc()]);
        $this->artisan('site:mail',['kind'=>'replies','--send'=>true])->assertSuccessful();
        $this->artisan('site:mail',['kind'=>'daily','--send'=>true])->assertSuccessful();
        Mail::assertSentCount(2);
        Mail::assertSent(SiteMail::class,fn(SiteMail $mail)=>$mail->hasTo($owner->email) && count($mail->items)===1 && str_contains($mail->items[0]['url'],'/momentjes/'));
        Mail::assertSent(SiteMail::class,fn(SiteMail $mail)=>$mail->hasTo($owner->email) && count($mail->items)===3);
    }

    public function test_contextual_prompt_only_changes_the_selected_preference(): void
    {
        $member = User::factory()->create();
        $this->actingAs($member)->postJson('/profiel/mail/uitnodiging/daily', ['choice'=>'dismiss'])->assertNoContent();
        $this->postJson('/profiel/mail/uitnodiging/replies', ['choice'=>'subscribe'])->assertNoContent();
        $this->postJson('/profiel/mail/uitnodiging/updates', ['choice'=>'subscribe'])->assertNotFound();
        $member->refresh();
        $this->assertArrayNotHasKey('daily', $member->site_mail_preferences);
        $this->assertArrayNotHasKey('updates', $member->site_mail_preferences);
        $this->assertArrayHasKey('replies', $member->site_mail_preferences);
        $this->assertFalse(\App\Support\SiteMailPreferences::showPrompt($member, 'daily'));
        $this->post('/profiel/mail', [])->assertRedirect();
        $this->assertFalse(\App\Support\SiteMailPreferences::showPrompt($member->fresh(), 'replies'));
    }

    public function test_daily_invitation_is_inside_featured_articles_only(): void
    {
        $member = User::factory()->create();
        $articles = collect(range(1, 4))->map(fn ($number) => Article::create([
            'origin'=>'community','author_id'=>$member->id,'status'=>'published','category'=>'community',
            'source_url'=>"https://example.test/featured/$number",'fingerprint'=>hash('sha256',"featured-$number"),
            'source_title'=>"Verhaal $number",'source_name'=>'Community',
            'photo'=>['url'=>'/images/site-paper-sun.svg'],
            'nl'=>['title'=>"Verhaal $number",'body'=>["Een alinea over nummer $number."]],
            'en'=>['title'=>"Story $number",'body'=>["A paragraph about number $number."]],
        ]));
        $this->mock(\App\Services\DailySpotlight::class)
            ->shouldReceive('highlights')->andReturn($articles->take(3)->map(fn ($article) => [
                'kind'=>'daily','article'=>$article,
            ])->all());

        $home = $this->actingAs($member)->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('Morgen weer drie lichtpuntjes?', preg_replace('~<template\b[^>]*>.*?</template>~s','',$home));

        foreach ($articles as $index => $article) {
            $page = $this->get(\App\Support\StorySeo::path($article))->assertOk()->getContent();
            $visible = preg_replace('~<template\b[^>]*>.*?</template>~s','',$page);
            if ($index < 3) {
                $this->assertStringContainsString('Morgen weer drie lichtpuntjes?', $visible);
            } else {
                $this->assertStringNotContainsString('Morgen weer drie lichtpuntjes?', $visible);
            }
        }
    }

    public function test_account_groups_reactions_and_hearts_and_marks_replies_seen_on_open(): void
    {
        $owner = User::factory()->create(['created_at'=>now()->subDay()]);
        $sender = User::factory()->create(['name'=>'Een vriendelijke lezer']);
        $article = Article::create(['origin'=>'community','author_id'=>$owner->id,'status'=>'published',
            'source_url'=>'https://example.test/conversation','fingerprint'=>hash('sha256','site-reply-notification'),
            'source_title'=>'Test','source_name'=>'Community','category'=>'community',
            'nl'=>['title'=>'Een fijn gesprek','body'=>['Een alinea.']],'en'=>['title'=>'A lovely conversation','body'=>['A paragraph.']]]);
        $parent = Comment::create(['user_id'=>$owner->id,'article_id'=>$article->id,'body'=>'Een eerste reactie','status'=>'approved','approved_at'=>now()->subMinute()]);
        Comment::create(['user_id'=>$sender->id,'article_id'=>$article->id,'parent_id'=>$parent->id,'thread_root_id'=>$parent->id,
            'body'=>'Dank je voor je reactie!','status'=>'approved','approved_at'=>now()]);
        Comment::create(['user_id'=>$owner->id,'article_id'=>$article->id,'body'=>'Ook een ander gesprek','status'=>'approved']);
        Comment::create(['user_id'=>$sender->id,'article_id'=>$article->id,'body'=>'Rechtstreeks onder je artikel','status'=>'approved','approved_at'=>now()]);
        $moment = PositiveMoment::create(['user_id'=>$owner->id,'body'=>'Een klein gelukje.','visibility'=>'public',
            'status'=>'approved','moment_date'=>now()->toDateString(),'ai_accepted_at'=>now()]);
        MomentReply::create(['user_id'=>$sender->id,'moment_id'=>$moment->id,'body'=>'Wat leuk om te lezen!',
            'status'=>'approved','approved_at'=>now()]);
        MomentReply::create(['user_id'=>$sender->id,'moment_id'=>$moment->id,'body'=>'Nog in behandeling']);
        DB::table('user_article_likes')->insert(['article_id'=>$article->id,'user_id'=>$sender->id,'created_at'=>now()]);
        DB::table('comment_hearts')->insert(['comment_id'=>$parent->id,'user_id'=>$sender->id,'created_at'=>now()]);
        DB::table('moment_hearts')->insert(['moment_id'=>$moment->id,'user_id'=>$sender->id,'created_at'=>now()]);

        $this->actingAs($owner)->get('/profiel')->assertOk()->assertSee('Account, ongelezen reacties')
            ->assertSee('Mijn reacties, ongelezen reacties');
        $this->get('/profiel/reactiemeldingen')->assertRedirect('/profiel?section=comments&lang=nl');
        $page=$this->get('/profiel?section=comments')->assertOk()->assertDontSee('has-unread-replies')
            ->assertSee('Een vriendelijke lezer')->assertSee('Wat leuk om te lezen!')->assertSee('Dank je voor je reactie!')
            ->assertSee('Rechtstreeks onder je artikel')->assertSee('Ook een ander gesprek')->assertDontSee('Nog in behandeling')
            ->assertViewHas('receivedHearts',3)->assertSee('1 op jouw artikel')->assertSee('1 op jouw reacties');
        $this->assertSame(1,substr_count($page->getContent(),'id="activity-article-'.$article->id.'"'));
        $this->get('/profiel')->assertOk()->assertDontSee('has-unread-replies');
        $this->actingAs($sender)->get('/profiel?section=comments')->assertOk()->assertDontSee('Wat leuk om te lezen!');
    }
}
