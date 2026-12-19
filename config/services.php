<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'base_uri' => env('OPENAI_API_BASE_URI', 'https://api.openai.com'),
        'model' => env('OPENAI_MODEL', 'gpt-4.1-mini'),
    ],

    'deepseek' => [
        'key' => env('DEEPSEEK_API_KEY'),
        'base_uri' => env('DEEPSEEK_API_BASE_URI', 'https://api.deepseek.com'),
        'model' => env('DEEPSEEK_MODEL', 'deepseek-chat'),
    ],

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'base_uri' => env('GEMINI_API_BASE_URI', 'https://generativelanguage.googleapis.com'),
        'model' => env('GEMINI_MODEL', 'gemini-2.5-flash'),
    ],

    'openrouter' => [
        'key' => env('OPENROUTER_API_KEY'),
        'base_uri' => env('OPENROUTER_API_BASE_URI', 'https://openrouter.ai/api'),
        // ⚠️ Di .env, model ID harus pakai kutip: OPENROUTER_MODEL="model-id:free"
        'model' => env('OPENROUTER_MODEL', 'particle-ai/particle-1:free'),
    ],
];
