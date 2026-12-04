<?php
return [
    'newsdata_key' => env('NEWSDATA_API_KEY'),
    // Explicit provider choice; an old NEWS_USE_LOCAL_TEXT_AI=false must not silently restore Gemini.
    'use_local_text_ai' => env('NEWS_TEXT_PROVIDER', 'ollama') !== 'gemini',
    'gemini_key' => env('GEMINI_API_KEY'),
    'gemini_model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
    // Two Dutch-source collection starts, then one worldwide, per category.
    'dutch_first' => (bool) env('NEWS_DUTCH_FIRST', true),
    'batch_size' => (int) env('NEWS_BATCH_SIZE', 5),
];
