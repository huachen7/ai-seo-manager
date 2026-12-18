<?php

return [
    'google_client_id' => env('GOOGLE_CLIENT_ID'),
    'google_client_secret' => env('GOOGLE_CLIENT_SECRET'),
    'google_redirect_uri' => env('GOOGLE_REDIRECT_URI'),
    'google_scopes' => env('GOOGLE_OAUTH_SCOPES', 'https://www.googleapis.com/auth/webmasters.readonly https://www.googleapis.com/auth/analytics.readonly'),

    'worker_hmac_secret' => env('WORKER_HMAC_SECRET', ''),
    'worker_job_ttl_seconds' => (int) env('WORKER_JOB_TTL', 6 * 3600),

    'fixture_host' => env('FIXTURE_HOST', 'demo-fixture.aiseo.internal'),

    'ai_keys' => [
        'openai' => env('OPENAI_API_KEY'),
        'deepseek' => env('DEEPSEEK_API_KEY'),
        'anthropic' => env('ANTHROPIC_API_KEY'),
        'gemini' => env('GEMINI_API_KEY'),
        'custom' => env('CUSTOM_AI_API_KEY'),
    ],

    'gsc_row_limit' => (int) env('GSC_ROW_LIMIT', 5000),
    'gsc_revision_days' => (int) env('GSC_REVISION_DAYS', 5),
    'gsc_retention_days' => (int) env('GSC_RETENTION_DAYS', 14),
    'observation_days' => (int) env('OBSERVATION_DAYS', 14),

    'redis_prefix' => 'aiseo:',

    'rule_thresholds' => [
        'title_min' => 15,
        'title_max' => 60,
        'desc_min' => 50,
        'desc_max' => 160,
        'thin_words' => 150,
        'redirect_chain_max' => 3,
        'depth_max' => 4,
        'important_min_inlinks' => 2,
    ],

    'opportunity_thresholds' => [
        'low_ctr_impressions' => 1000,
        'low_ctr_max' => 0.02,
        'low_ctr_position_max' => 15,
        'striking_impressions' => 200,
        'striking_position_min' => 8,
        'striking_position_max' => 20,
        'click_drop_ratio' => 0.4,
        'click_drop_min_previous' => 30,
    ],
];
