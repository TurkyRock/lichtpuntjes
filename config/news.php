<?php
return [
    'newsdata_key' => env('NEWSDATA_API_KEY'),
    // Explicit provider choice; an old NEWS_USE_LOCAL_TEXT_AI=false must not silently restore Gemini.
    'use_local_text_ai' => true,
    'gemini_enabled' => env('NEWS_TEXT_PROVIDER', 'ollama') === 'gemini',
    'gemini_community_enabled' => (bool)env('GEMINI_COMMUNITY_ENABLED', false),
    'gemini_key' => env('NEWS_TEXT_PROVIDER', 'ollama') === 'gemini' ? env('GEMINI_API_KEY') : null,
    'gemini_model' => env('GEMINI_MODEL', 'gemini-3.1-flash-lite'),
    // Only opt in after verifying Free Tier for the project behind this key.
    'free_translation_key' => env('NEWS_GEMINI_FREE_TIER_CONFIRMED', false) === true
        ? env('GEMINI_API_KEY') : null,
    // Two Dutch-source collection starts, then one worldwide, per category.
    'dutch_first' => (bool) env('NEWS_DUTCH_FIRST', true),
    'batch_size' => (int) env('NEWS_BATCH_SIZE', 5),
];
