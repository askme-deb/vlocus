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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'support_email' => env('SUPPORT_EMAIL'),

    'banku' => [
        'base_url' => env('BANKU_BASE_URL', 'https://app.banku.co.in'),
        'client_id' => env('BANKU_CLIENT_ID'),
        'client_secret' => env('BANKU_CLIENT_SECRET'),
        // Verifies signed BankU webhook events. Never send it as an Idempotency-Key.
        'encryption_key' => env('BANKU_ENCRYPTION_KEY'),
        'timeout' => env('BANKU_TIMEOUT', 15),
        'connect_timeout' => env('BANKU_CONNECT_TIMEOUT', 5),
        'retry_times' => env('BANKU_RETRY_TIMES', 1),
        'retry_delay_ms' => env('BANKU_RETRY_DELAY_MS', 200),
    ],

    'whatsapp' => [
        // Pinbot / WhatsApp Business cloud API. Disabled unless fully configured.
        'enabled' => env('WHATSAPP_ENABLED', false),
        'base_url' => env('WHATSAPP_API_URL', 'https://partnersv1.pinbot.ai/v3'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'api_key' => env('WHATSAPP_API_KEY'),
        // Pinbot identifies the template by name in the messages request.
        'template_id' => env('WHATSAPP_TEMPLATE_ID', '3740984'),
        'template_name' => env('WHATSAPP_TEMPLATE_NAME', 'ordernotification'),
        'template_language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'en'),
        'tracking_base_url' => env('WHATSAPP_TRACKING_BASE_URL', env('APP_URL')),
        // Prepended to bare 10-digit local numbers before sending.
        'default_country_code' => env('WHATSAPP_DEFAULT_COUNTRY_CODE', '91'),
        'timeout' => env('WHATSAPP_TIMEOUT', 15),
    ],

    // Google Maps Platform.
    //  - key: browser key (Maps JavaScript API + Maps Static API), restrict it
    //    to your site's HTTP referrers in Google Cloud.
    //  - server_key: Routes API, Places API (New), Geocoding API, called only
    //    from this server; restrict it to the server's IP. Falls back to key.
    'google_maps' => [
        'key' => env('GOOGLE_MAPS_API_KEY'),
        'server_key' => env('GOOGLE_MAPS_SERVER_KEY'),
    ],

];
