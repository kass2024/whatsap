<?php

return [

    'graph_version' => env('META_GRAPH_VERSION', env('WHATSAPP_GRAPH_VERSION', 'v21.0')),

    'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),

    'access_token' => env('WHATSAPP_ACCESS_TOKEN'),

    'business_id' => env('WHATSAPP_BUSINESS_ID'),

    'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),

    'app_secret' => env('WHATSAPP_APP_SECRET'),

    'timeout' => (int) env('WHATSAPP_TIMEOUT', 30),

    'media_disk' => env('WHATSAPP_MEDIA_DISK', 'public'),

    'media_directory' => env('WHATSAPP_MEDIA_DIRECTORY', 'wa-media'),

    /*
    | Smart templates for staff (outside the 24h customer session window).
    | Names must match approved Meta WhatsApp templates on this WABA.
    */
    'smart_templates' => [
        'session_followup' => [
            'key' => 'session_followup',
            'name' => env('WA_STAFF_FOLLOWUP_TEMPLATE', 'pcvc_staff_followup'),
            'language' => env('WA_STAFF_FOLLOWUP_TEMPLATE_LANG', 'en'),
            'label' => 'Staff follow-up (24h expired)',
            'description' => 'Re-open the chat after the 24-hour window. Asks the customer to reply so staff can continue.',
            'body_param_count' => 2,
            'hidden' => true,
        ],
        /*
         | Auto-used when staff types a normal message outside the 24h window.
         | UTILITY wording: {{1}} customer first name, {{2}} staff note.
         */
        'outbound_text' => [
            'key' => 'outbound_text',
            'name' => env('WA_OUTBOUND_TEXT_TEMPLATE', 'pcvc_staff_update'),
            'language' => env('WA_OUTBOUND_TEXT_TEMPLATE_LANG', 'en'),
            'label' => 'Staff message',
            'description' => 'Send a support update outside the 24h window.',
            'body_param_count' => 2,
            'hidden' => true,
        ],
        /*
         | Transfer alert to MIS staff WhatsApp.
         | {{1}} staff name, {{2}} student name, {{3}} open URL.
         */
        'staff_transfer' => [
            'key' => 'staff_transfer',
            'name' => env('WA_TRANSFER_CHAT_TEMPLATE_NAME', 'pcvc_staff_transfer_link'),
            'language' => env('WA_TRANSFER_CHAT_TEMPLATE_LANG', 'en'),
            'label' => 'Staff transfer assign',
            'description' => 'Notify staff that a student chat was assigned to them (includes open link).',
            'body_param_count' => 3,
            'hidden' => true,
        ],
        'document_share' => [
            'key' => 'document_share',
            'name' => env('WA_DOCUMENT_TEMPLATE', 'pcvc_document_share'),
            'language' => env('WA_DOCUMENT_TEMPLATE_LANG', 'en'),
            'label' => 'Send document (template)',
            'description' => 'Share a PDF or document with the customer when the 24-hour window has expired (Meta document header template).',
            'body_param_count' => 1,
            'header_type' => 'DOCUMENT',
            'hidden' => true,
        ],
        'image_share' => [
            'key' => 'image_share',
            'name' => env('WA_IMAGE_TEMPLATE', 'pcvc_image_share'),
            'language' => env('WA_IMAGE_TEMPLATE_LANG', 'en'),
            'label' => 'Send image (template)',
            'description' => 'Share an image outside the 24h window.',
            'body_param_count' => 1,
            'header_type' => 'IMAGE',
            'hidden' => true,
        ],
    ],

];
