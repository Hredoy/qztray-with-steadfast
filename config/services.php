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
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'image_model' => env('GEMINI_IMAGE_MODEL', 'gemini-3.1-flash-image'),
    ],

    'steadfast' => [
        'base_url' => env('STEADFAST_BASE_URL', 'https://portal.steadfast.com.bd/api/v1'),
        'api_key' => env('STEADFAST_API_KEY'),
        'secret_key' => env('STEADFAST_SECRET_KEY'),
        // Printed on the packaging slip header, not used for API calls.
        'store_name' => env('STEADFAST_STORE_NAME', 'Happy Pixel'),
        'store_id' => env('STEADFAST_STORE_ID', '1669042'),
    ],

    'pathao' => [
        'base_url' => env('PATHAO_BASE_URL', 'https://courier-api-sandbox.pathao.com'),
        'client_id' => env('PATHAO_CLIENT_ID'),
        'client_secret' => env('PATHAO_CLIENT_SECRET'),
        'username' => env('PATHAO_USERNAME'),
        'password' => env('PATHAO_PASSWORD'),
        'store_id' => env('PATHAO_STORE_ID'),
        'store_name' => env('PATHAO_STORE_NAME'),
        'webhook_secret' => env('PATHAO_WEBHOOK_SECRET'),
    ],

    'carrybee' => [
        'base_url' => env('CARRYBEE_BASE_URL', 'https://sandbox.carrybee.com'),
        'client_id' => env('CARRYBEE_CLIENT_ID'),
        'client_secret' => env('CARRYBEE_CLIENT_SECRET'),
        'client_context' => env('CARRYBEE_CLIENT_CONTEXT'),
        'store_id' => env('CARRYBEE_STORE_ID'),
        'store_name' => env('CARRYBEE_STORE_NAME'),
        'webhook_secret' => env('CARRYBEE_WEBHOOK_SECRET'),
    ],

    'whatsapp' => [
        // Keep in step with the version shown in the Meta app dashboard.
        'graph_url' => env('WHATSAPP_GRAPH_URL', 'https://graph.facebook.com/v23.0'),
    ],

    'meta' => [
        // Messenger and Instagram; keep in step with the version shown in the Meta app dashboard.
        'graph_url' => env('META_GRAPH_URL', 'https://graph.facebook.com/v23.0'),
        // Hosts Meta serves attachments from (unverified list, adjust here without code changes).
        'media_hosts' => ['fbcdn.net', 'cdninstagram.com', 'facebook.com', 'fbsbx.com'],
    ],

    'movedrop' => [
        'base_url' => env('MOVEDROP_BASE_URL'),
        'api_token' => env('MOVEDROP_API_TOKEN'),
        'collection_url' => env('MOVEDROP_COLLECTION_URL', 'https://cdn.movedrop.global/storage/2025/11/movedrop-custom-store-postman-collection.json'),
        'markup_low' => (float) env('MOVEDROP_MARKUP_LOW', 30),
        'markup_mid' => (float) env('MOVEDROP_MARKUP_MID', 25),
        'markup_high' => (float) env('MOVEDROP_MARKUP_HIGH', 20),
        'mid_price_threshold' => (float) env('MOVEDROP_MID_PRICE_THRESHOLD', 1000),
        'high_price_threshold' => (float) env('MOVEDROP_HIGH_PRICE_THRESHOLD', 5000),
    ],

];
