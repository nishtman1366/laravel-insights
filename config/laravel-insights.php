<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Shared defaults
    |--------------------------------------------------------------------------
    |
    | Project-level settings may override these values. The package does not
    | use these settings to start synchronization in this phase; they define
    | the configuration boundary for future synchronization services.
    |
    */
    'defaults' => [
        'timezone' => env('ANALYTICS_TIMEZONE', 'UTC'),

        'sync' => [
            'enabled' => true,
            'frequency' => 'daily',
            'time' => '02:00',
        ],
    ],

    'providers' => [
        'clarity' => [
            'host' => env('LARAVEL_INSIGHTS_CLARITY_HOST', 'https://www.clarity.ms'),
            'endpoints' => [
                'project_live_insights' => env(
                    'LARAVEL_INSIGHTS_CLARITY_PROJECT_LIVE_INSIGHTS_ENDPOINT',
                    '/export-data/api/v1/project-live-insights',
                ),
            ],
            'request' => [
                'timeout' => env('LARAVEL_INSIGHTS_CLARITY_TIMEOUT', 30),
                'connect_timeout' => env('LARAVEL_INSIGHTS_CLARITY_CONNECT_TIMEOUT', 10),
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Analytics projects
    |--------------------------------------------------------------------------
    |
    | Add any number of developer-defined project identifiers. Each project
    | may contain any number of Clarity and PostHog instances.
    |
    */
    'projects' => [

        // 'website_1' => [
        //     'enabled' => true,
        //     'url' => env('LARAVEL_INSIGHTS_WEBSITE_1_URL'),
        //     'timezone' => env('LARAVEL_INSIGHTS_WEBSITE_1_TIMEZONE'),
        //     'sync' => [
        //         'enabled' => true,
        //         'frequency' => 'daily',
        //         'time' => '02:00',
        //     ],
        //     'clarity' => [
        //         'main' => [
        //             'enabled' => true,
        //             'token' => env('LARAVEL_INSIGHTS_CLARITY_WEBSITE_1_MAIN_TOKEN'),
        //             'host' => env('LARAVEL_INSIGHTS_CLARITY_WEBSITE_1_MAIN_HOST'),
        //             'endpoints' => [
        //                 'project_live_insights' => env('LARAVEL_INSIGHTS_CLARITY_WEBSITE_1_MAIN_ENDPOINT'),
        //             ],
        //             'request' => [
        //                 'timeout' => env('LARAVEL_INSIGHTS_CLARITY_WEBSITE_1_MAIN_TIMEOUT', 30),
        //                 'connect_timeout' => env('LARAVEL_INSIGHTS_CLARITY_WEBSITE_1_MAIN_CONNECT_TIMEOUT', 10),
        //             ],
        //         ],
        //     ],
        //     'posthog' => [
        //         'main' => [
        //             'enabled' => true,
        //             'project_id' => env('LARAVEL_INSIGHTS_POSTHOG_WEBSITE_1_MAIN_PROJECT_ID'),
        //             'token' => env('LARAVEL_INSIGHTS_POSTHOG_WEBSITE_1_MAIN_TOKEN'),
        //             'host' => env('LARAVEL_INSIGHTS_POSTHOG_WEBSITE_1_MAIN_HOST'),
        //             'endpoints' => [
        //                 'query' => env('LARAVEL_INSIGHTS_POSTHOG_WEBSITE_1_MAIN_QUERY_ENDPOINT'),
        //             ],
        //         ],
        //     ],
        // ],

    ],

];
