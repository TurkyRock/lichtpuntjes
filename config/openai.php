<?php

return [
    'enabled' => env('NEWS_TEXT_PROVIDER', 'ollama') === 'openai',
    'key' => env('OPENAI_API_KEY'),
    'model' => env('OPENAI_MODEL', 'gpt-4.1-mini'),
    'community_enabled' => (bool) env('OPENAI_COMMUNITY_ENABLED', false),
];
