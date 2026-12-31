<?php
return [
 'enabled'=>env('NEWS_TEXT_PROVIDER','ollama')!=='openai' && (bool)env('LOCAL_AI_ENABLED',false),
 // UTC intake boundary. Existing articles keep their original model and request keys.
 'news_from'=>env('LOCAL_AI_NEWS_FROM','2026-12-31 13:40:00'),
 'vision_model'=>env('LOCAL_AI_VISION_MODEL','gemma3:4b'),
 'model'=>env('LOCAL_AI_MODEL','qwen3:8b'),
 'news_shadow'=>(bool)env('LOCAL_AI_NEWS_SHADOW',true),
 'news_repair'=>(bool)env('LOCAL_AI_NEWS_REPAIR',true),
 'token_hash'=>env('LOCAL_AI_TOKEN_HASH',''),
 'lease_seconds'=>180,
 'retention_hours'=>24,
 'max_claims'=>3,
 // Clear AI decisions can be applied automatically; uncertainty still routes to a person.
 'human_review'=>(bool)env('LOCAL_AI_HUMAN_REVIEW',false),
];
