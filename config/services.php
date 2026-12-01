<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    'fcm' => [
        'enabled' => env('FCM_ENABLED', false),
        'project_id' => env('FCM_PROJECT_ID'),
        'credentials' => env('GOOGLE_APPLICATION_CREDENTIALS'),
    ],

    'sparrow' => [
        'endpoint' => env('SPARROW_SMS_ENDPOINT', 'https://api.sparrowsms.com/v2/sms/'),
        'token' => env('SPARROW_SMS_TOKEN'),
        'sender' => env('SPARROW_SMS_SENDER'),
        'timeout' => env('SPARROW_SMS_TIMEOUT', 10),
    ],

    'frontend' => [
        'url' => env('FRONTEND_URL', 'spaapp://booking-history'),
    ],

    'esewa' => [
        'product_code' => env('ESEWA_PRODUCT_CODE'),
        'secret' => env('ESEWA_SECRET'),
        'checkout_url' => env('ESEWA_CHECKOUT_URL', 'https://rc-epay.esewa.com.np/api/epay/main/v2/form'),
        'status_url' => env('ESEWA_STATUS_URL', 'https://rc.esewa.com.np/api/epay/transaction/status/'),
    ],

    'khalti' => [
        'secret' => env('KHALTI_SECRET'),
        'initiate_url' => env('KHALTI_PAYMENT_URL', 'https://dev.khalti.com/api/v2/epayment/initiate/'),
        'lookup_url' => env('KHALTI_LOOKUP_URL', 'https://dev.khalti.com/api/v2/epayment/lookup/'),
        'website_url' => env('KHALTI_WEBSITE_URL', env('APP_URL', 'http://localhost')),
    ],

];
