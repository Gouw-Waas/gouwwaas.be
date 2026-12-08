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

    // Online payments for activities. A test_… key gives test payments.
    'mollie' => [
        'key' => env('MOLLIE_API_KEY'),
    ],

    // Logging in with the scouts account (Scouts en Gidsen Vlaanderen's Keycloak).
    'keycloak' => [
        'client_id' => env('KEYCLOAK_CLIENT_ID', 'O3000P'),
        'client_secret' => env('KEYCLOAK_CLIENT_SECRET'),
        'redirect' => '/login/scouts/callback',
        'base_url' => env('KEYCLOAK_BASE_URL', 'https://login.scoutsengidsenvlaanderen.be'),
        'realms' => env('KEYCLOAK_REALM', 'scouts'),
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

];
