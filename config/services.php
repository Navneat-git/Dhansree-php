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

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/account/auth/google/callback'),
        'site_verification' => env('GOOGLE_SITE_VERIFICATION', env('GOOGLE_SEARCH_CONSOLE')),
        'analytics_id' => env('GOOGLE_ANALYTICS_ID', env('GA_MEASUREMENT_ID')),
        'ads_id' => env('GOOGLE_ADS_ID', 'AW-18539949937'),
    ],

    'facebook' => [
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect' => env('FACEBOOK_REDIRECT_URI', '/account/auth/facebook/callback'),
    ],

    'meta' => [
        'pixel_id' => env('META_PIXEL_ID', env('FACEBOOK_PIXEL_ID')),
        'domain_verification' => env('META_DOMAIN_VERIFICATION', env('FACEBOOK_DOMAIN_VERIFICATION')),
        'capi_access_token' => env('META_CAPI_ACCESS_TOKEN'),
        'test_event_code' => env('META_TEST_EVENT_CODE'),
    ],

    'microsoft_clarity' => [
        'project_id' => env('MICROSOFT_CLARITY_ID'),
    ],

    'openai' => [
        'api_key' => env('OPENAI_API_KEY', ''),
        'model' => env('OPENAI_MODEL', 'gpt-6.2-sol'),
        'image_model' => env('OPENAI_IMAGE_MODEL', 'gpt-image-2'),
        'image_fallback_models' => env('OPENAI_IMAGE_FALLBACK_MODELS', 'gpt-image-2.6-sunburst,gpt-image-2.5-sunburst'),
        'timeout' => (int) env('OPENAI_TIMEOUT', 120),
        'responses_url' => env('OPENAI_RESPONSES_URL', 'https://api.openai.com/v1/responses'),
        'images_edits_url' => env('OPENAI_IMAGES_EDITS_URL', 'https://api.openai.com/v1/images/edits'),
    ],

    'ai_generator' => [
        'provider' => env('AI_LISTING_PROVIDER', 'gemini'),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY', ''),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'fallback_models' => env('GEMINI_FALLBACK_MODELS', 'gemini-3.1-flash-lite,gemini-3.6-flash'),
        'image_model' => env('GEMINI_IMAGE_MODEL', 'gemini-3.1-flash-image'),
        'image_fallback_models' => env('GEMINI_IMAGE_FALLBACK_MODELS', 'gemini-2.5-flash-image,gemini-3-pro-image'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 120),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
    ],

];
