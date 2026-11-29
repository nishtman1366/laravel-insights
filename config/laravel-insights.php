<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Shared defaults
    |--------------------------------------------------------------------------
    |
    | Project-level settings may override these values. Collection services use
    | provider-specific settings below; scheduling remains the responsibility
    | of the host application.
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
        'posthog' => [
            // Personal API keys (phx_...) with query:read are intended for
            // private Query API integrations. Project tokens (phc_...) are
            // public ingestion credentials and cannot query project data.
            'host' => env('LARAVEL_INSIGHTS_POSTHOG_HOST', 'https://us.posthog.com'),
            'endpoints' => [
                'query' => env(
                    'LARAVEL_INSIGHTS_POSTHOG_QUERY_ENDPOINT',
                    '/api/projects/{project_id}/query',
                ),
            ],
            'request' => [
                'timeout' => env('LARAVEL_INSIGHTS_POSTHOG_TIMEOUT', 30),
                'connect_timeout' => env('LARAVEL_INSIGHTS_POSTHOG_CONNECT_TIMEOUT', 10),
            ],
            'collection' => [
                'period_days' => env('LARAVEL_INSIGHTS_POSTHOG_PERIOD_DAYS', 1),
                'max_rows' => env('LARAVEL_INSIGHTS_POSTHOG_MAX_ROWS', 1000),
            ],
            'query' => [
                'name' => env('LARAVEL_INSIGHTS_POSTHOG_QUERY_NAME', 'laravel-insights-event-counts'),
                'sql' => env(
                    'LARAVEL_INSIGHTS_POSTHOG_QUERY',
                    'SELECT event, properties.$current_url AS current_url, count() AS event_count FROM events WHERE timestamp >= now() - INTERVAL 1 DAY GROUP BY event, current_url ORDER BY event_count DESC LIMIT 1000',
                ),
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
        //             // Optional when the project URL is not the host stored in PostHog.
        //             'website_host' => env('LARAVEL_INSIGHTS_POSTHOG_WEBSITE_1_MAIN_WEBSITE_HOST'),
        //             'request' => [
        //                 'timeout' => env('LARAVEL_INSIGHTS_POSTHOG_WEBSITE_1_MAIN_TIMEOUT', 30),
        //                 'connect_timeout' => env('LARAVEL_INSIGHTS_POSTHOG_WEBSITE_1_MAIN_CONNECT_TIMEOUT', 10),
        //             ],
        //             'endpoints' => [
        //                 'query' => env(
        //                     'LARAVEL_INSIGHTS_POSTHOG_WEBSITE_1_MAIN_QUERY_ENDPOINT',
        //                     '/api/projects/{project_id}/query',
        //                 ),
        //             ],
        //             'query' => [
        //                 'name' => 'website-1-event-counts',
        //                 'sql' => 'SELECT event, count() AS event_count FROM events GROUP BY event ORDER BY event_count DESC LIMIT 1000',
        //             ],
        //         ],
        //     ],
        // ],

    ],

];
