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

    /*
    | HQ MIS staff auth bridge (cPanel admins table).
    | Same email/username + password as mis.visaconsultantcanada.com admin login.
    */
    'mis_staff_auth' => [
        'url' => env('MIS_STAFF_AUTH_URL', 'https://mis.visaconsultantcanada.com/api/staff_wa_auth.php'),
        'token' => env('MIS_STAFF_AUTH_TOKEN', ''),
    ],

    'mis_staff_list' => [
        'url' => env('MIS_STAFF_LIST_URL', 'https://mis.visaconsultantcanada.com/api/staff_wa_list.php'),
    ],

    'mis_staff_transfer_notify' => [
        'url' => env(
            'MIS_STAFF_TRANSFER_NOTIFY_URL',
            'https://mis.visaconsultantcanada.com/api/staff_wa_transfer_notify.php'
        ),
    ],

];
