<?php

namespace Tests\Feature;

use App\Services\{AiAvailability, AiWaitException, GeminiJson, LocalAi};
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OpenAiJsonTest extends TestCase
{
    private const SCHEMA = ['type'=>'OBJECT','properties'=>['decision'=>['type'=>'STRING']]];

    public function test_both_existing_ai_entry_points_route_to_openai(): void
    {
        config(['openai.enabled'=>true, 'openai.key'=>'test-key', 'local-ai.enabled'=>true]);
        $this->mock(AiAvailability::class)->shouldReceive('check')->twice();
        Http::preventStrayRequests();
        Http::fake(['https://api.openai.com/v1/responses'=>Http::response([
            'status'=>'completed',
            'output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>'{"decision":"approve"}']]]],
        ])]);

        foreach ([GeminiJson::class, LocalAi::class] as $entryPoint) {
            $this->assertSame(['decision'=>'approve'], app($entryPoint)->ask('Review', ['title'=>'News'], self::SCHEMA));
        }
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request['store'] === false
            && $request['text']['format']['schema']['required'] === ['decision']);
    }

    public function test_community_text_stays_queued_until_cloud_processing_is_enabled(): void
    {
        config(['openai.enabled'=>true, 'openai.community_enabled'=>false]);
        Http::fake();
        try {
            app(GeminiJson::class)->ask('Review', ['__privacy_owner_id'=>1, 'text'=>'Community text'], self::SCHEMA);
            $this->fail('Community text should wait.');
        } catch (AiWaitException $e) {
            $this->assertSame('community_cloud_disabled', $e->reason);
        }
        Http::assertNothingSent();
    }
}
