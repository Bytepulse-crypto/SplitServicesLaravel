<?php

/*
| Inventory proof of concept only.
| These values are not read by the rest of the site.
*/

return [

    'shopify' => [
        'store' => env('SHOPIFY_STORE', ''),
        'token' => env('SHOPIFY_ACCESS_TOKEN', ''),
        'client_id' => env('SHOPIFY_CLIENT_ID', ''),
        'client_secret' => env('SHOPIFY_CLIENT_SECRET', ''),
        'webhook_secret' => env('SHOPIFY_WEBHOOK_SECRET', ''),
        'version' => env('SHOPIFY_API_VERSION', '2026-10'),
        'location_id' => env('SHOPIFY_LOCATION_ID', ''),
    ],

    'faire' => [
        'token' => env('FAIRE_ACCESS_TOKEN', ''),
        'app_id' => env('FAIRE_APP_ID', ''),
        'app_secret' => env('FAIRE_APP_SECRET', ''),
        'base_url' => env('FAIRE_API_BASE', 'https://www.faire.com/external-api/v2'),
        'taxonomy_type_id' => env('FAIRE_TAXONOMY_TYPE_ID', ''),
        'country' => env('FAIRE_COUNTRY', 'USA'),
        'currency' => env('FAIRE_CURRENCY', 'USD'),
    ],

];
