<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class OpenAiJson
{
    public function ask(string $system, array $data, array $schema, ?array $image = null): array
    {
        if (array_key_exists('__privacy_owner_id', $data) && !config('openai.community_enabled')) {
            throw new AiWaitException(now()->toImmutable()->addHour(), 'community_cloud_disabled');
        }
        if (array_key_exists('__privacy_owner_id', $data)
            && !ContributionConsent::permitsOpenAi((int)$data['__privacy_owner_id'], $data['__privacy_subjects'] ?? [])) {
            throw new AiWaitException(now()->toImmutable()->addDay(), 'community_openai_consent_required');
        }
        unset($data['__privacy_owner_id'], $data['__privacy_related_user_ids'], $data['__privacy_subjects']);
        $key = config('openai.key');
        if (!$key) throw new NewsServiceException('OPENAI_API_KEY ontbreekt.');

        app(AiAvailability::class)->check();
        $content = [['type'=>'input_text', 'text'=>json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]];
        if ($image !== null) {
            $content[] = ['type'=>'input_image', 'image_url'=>'data:'.$image['mime'].';base64,'.base64_encode($image['bytes'])];
        }
        try {
            $response = Http::withToken($key)->withOptions(['allow_redirects'=>false])->connectTimeout(8)->timeout(30)
                ->post('https://api.openai.com/v1/responses', [
                    'model'=>config('openai.model'), 'store'=>false, 'instructions'=>$system,
                    'input'=>[['role'=>'user','content'=>$content]],
                    'text'=>['format'=>['type'=>'json_schema','name'=>'editorial_result','strict'=>true,
                        'schema'=>$this->strictSchema(LocalAiSchema::convert($schema))]],
                ]);
        } catch (ConnectionException) {
            throw app(AiAvailability::class)->pause(503, []);
        }
        if (in_array($response->status(), [408, 429, 500, 502, 503, 504], true)) {
            throw app(AiAvailability::class)->pause($response->status(), [], $response->header('Retry-After'));
        }
        if (!$response->successful()) throw new NewsServiceException('OpenAI HTTP '.$response->status().'.');
        if ($response->json('status') !== 'completed') throw new NewsServiceException('OpenAI leverde geen volledig antwoord.');

        $text = collect($response->json('output', []))->where('type', 'message')->flatMap(fn ($item) => $item['content'] ?? [])
            ->where('type', 'output_text')->pluck('text')->implode('');
        $result = json_decode($text, true);
        if (!is_array($result) || !LocalAiSchema::valid($result, $schema)) {
            throw new NewsServiceException('OpenAI gaf geen bruikbaar antwoord volgens het gevraagde schema.');
        }
        return $result;
    }

    private function strictSchema(array $schema): array
    {
        if (isset($schema['properties'])) {
            foreach ($schema['properties'] as $name => $property) {
                $schema['properties'][$name] = $this->strictSchema($property);
            }
            $schema['required'] = array_keys($schema['properties']);
        }
        if (isset($schema['items'])) $schema['items'] = $this->strictSchema($schema['items']);
        return $schema;
    }
}
