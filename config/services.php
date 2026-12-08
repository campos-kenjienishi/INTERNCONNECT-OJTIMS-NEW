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

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'local_ai' => [
        'endpoint' => env('LOCAL_AI_ENDPOINT', ''),
        'model' => env('LOCAL_AI_MODEL', 'mistral'),
    ],

    'ai' => [
        'provider' => env('AI_PROVIDER', 'gemini'),
        'model' => env('AI_MODEL', 'gemini-2.5-flash'),
        'gemini_endpoint' => env('GEMINI_API_ENDPOINT', ''),
        'gemini_api_key' => env('GEMINI_API_KEY', ''),
        'openai_endpoint' => env('OPENAI_API_ENDPOINT', 'https://api.openai.com/v1/responses'),
        'openai_api_key' => env('OPENAI_API_KEY', ''),
        'openai_model' => env('OPENAI_MODEL', env('AI_MODEL', 'gpt-4.1-mini')),
        'cache_ttl' => (int) env('AI_CACHE_TTL', 300),
        'auto_insights' => filter_var(env('AI_AUTO_INSIGHTS', false), FILTER_VALIDATE_BOOL),
    ],

    'idp' => [
        'enabled'       => filter_var(env('IDP_ENABLED', false), FILTER_VALIDATE_BOOL),
        'base_url'      => env('IDP_BASE_URL', 'https://identity-provider.isaxbsit2027.com'),
        'authorize_url' => env('IDP_AUTH_URL', env('IDP_BASE_URL', 'https://identity-provider.isaxbsit2027.com') . '/api/v1/auth/authorize'),
        'token_url'     => env('IDP_TOKEN_URL', env('IDP_BASE_URL', 'https://identity-provider.isaxbsit2027.com') . '/api/v1/auth/token'),
        'me_url'        => env('IDP_ME_URL', env('IDP_BASE_URL', 'https://identity-provider.isaxbsit2027.com') . '/api/v1/me'),
        'jwks_url'      => env('IDP_BASE_URL', 'https://identity-provider.isaxbsit2027.com') . '/.well-known/jwks.json',
        'logout_url'    => env('IDP_BASE_URL', 'https://identity-provider.isaxbsit2027.com') . '/api/v1/auth/logout',
        'client_id'     => env('IDP_CLIENT_ID'),
        'client_secret' => env('IDP_CLIENT_SECRET'),
        'admin_access_token' => env('IDP_ADMIN_ACCESS_TOKEN'),
        'session_cookie' => env('IDP_SESSION_COOKIE'),
        'callback_url'  => env('IDP_CALLBACK_URL', env('APP_URL', 'http://127.0.0.1:8000') . '/auth/callback'),
        'verify_tls'    => filter_var(env('IDP_VERIFY_TLS', true), FILTER_VALIDATE_BOOL),
        'enforce_state' => filter_var(env('IDP_ENFORCE_STATE', true), FILTER_VALIDATE_BOOL),
        'allow_missing_state' => filter_var(env('IDP_ALLOW_MISSING_STATE', false), FILTER_VALIDATE_BOOL),
        'login_attempt_seconds' => (int) env('IDP_LOGIN_ATTEMPT_SECONDS', 600),
    ],

    'guisis' => [
        'website_url' => env('GUISIS_WEBSITE_URL', 'https://www.guisis.dllbsit2027.com/'),
        'base_url' => env('GUISIS_BASE_URL', 'https://api-guisis.dllbsit2027.com/api/v1'),
        'api_key' => env('GUISIS_API_KEY', ''),
        'client_id' => env('GUISIS_CLIENT_ID', ''),
        'client_secret' => env('GUISIS_CLIENT_SECRET', ''),
        'verify_tls' => filter_var(env('GUISIS_VERIFY_TLS', true), FILTER_VALIDATE_BOOL),
    ],

    'flss' => [
        'base_url' => env('FLSS_BASE_URL', 'https://flss.alquatrilixbsit2027.com'),
        'api_key'  => env('FLSS_API_KEY', ''),
    ],

    'puptas' => [
        'base_url'      => env('PUPTAS_BASE_URL', 'https://puptas.undraftedbsit2027.com'),
        'client_id'     => env('PUPTAS_CLIENT_ID', ''),
        'client_secret' => env('PUPTAS_CLIENT_SECRET', ''),
        'scope'         => env('PUPTAS_SCOPE', 'program-read'),
        'cache_ttl'     => (int) env('PUPTAS_CACHE_TTL', 86400),
        'verify_tls'    => filter_var(env('PUPTAS_VERIFY_TLS', true), FILTER_VALIDATE_BOOL),
    ],

];
