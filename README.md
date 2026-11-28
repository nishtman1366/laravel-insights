# Laravel Insights

Laravel Insights is a reusable Laravel package for configuring and storing analytics from multiple websites, Microsoft Clarity instances, and PostHog instances.

Phase 2 adds the provider-independent database foundation. It does not make provider API requests, schedule collection, normalize external responses, or expose reporting endpoints.

## Installation

```bash
composer require nishtman/laravel-insights
```

Laravel auto-discovery registers `Nishtman\LaravelInsights\LaravelInsightsServiceProvider`.

Publish configuration when application-level customization is needed:

```bash
php artisan vendor:publish --tag=laravel-insights-config
```

The package migrations are loaded automatically by Laravel's migration system. Installation does not change the host database. Run them only when the host application is ready:

```bash
php artisan migrate
```

If the host application prefers copied migrations, they can be published instead:

```bash
php artisan vendor:publish --tag=laravel-insights-migrations
```

Do not run both the package-loaded and copied versions of the same migrations in one application.

## Configuration

The package configuration remains server-side. Credentials are read from environment variables and are not exposed by the package's database models or any frontend-oriented output.

Project and provider-instance identifiers are stable application-defined keys. They map to database records through `insights_websites.key` and the `(provider, identifier)` pair on `insights_provider_instances`.

```php
'projects' => [
    'website_1' => [
        'enabled' => true,
        'url' => env('LARAVEL_INSIGHTS_WEBSITE_1_URL'),
        'timezone' => env('LARAVEL_INSIGHTS_WEBSITE_1_TIMEZONE'),

        'clarity' => [
            'main' => [
                'enabled' => true,
                'token' => env('LARAVEL_INSIGHTS_CLARITY_WEBSITE_1_MAIN_TOKEN'),
                'host' => env('LARAVEL_INSIGHTS_CLARITY_WEBSITE_1_MAIN_HOST'),
                'endpoints' => [
                    'data' => env('LARAVEL_INSIGHTS_CLARITY_WEBSITE_1_MAIN_DATA_ENDPOINT'),
                ],
            ],
        ],

        'posthog' => [
            'main' => [
                'enabled' => true,
                'project_id' => env('LARAVEL_INSIGHTS_POSTHOG_WEBSITE_1_MAIN_PROJECT_ID'),
                'token' => env('LARAVEL_INSIGHTS_POSTHOG_WEBSITE_1_MAIN_TOKEN'),
                'host' => env('LARAVEL_INSIGHTS_POSTHOG_WEBSITE_1_MAIN_HOST'),
                'endpoints' => [
                    'query' => env('LARAVEL_INSIGHTS_POSTHOG_WEBSITE_1_MAIN_QUERY_ENDPOINT'),
                ],
            ],
        ],
    ],
],
```

Any number of website keys and provider instance keys may be added. Database synchronization logic is not implemented yet, so Phase 2 does not automatically copy configuration into the database or store credentials there.

## Database architecture

All package tables use the `insights_` prefix to reduce collisions with host application tables.

| Table | Purpose |
| --- | --- |
| `insights_websites` | Stable website records and website-level status/timezone. |
| `insights_provider_instances` | Provider type and instance identifier for each website. |
| `insights_pages` | Website-scoped canonical pages, titles, and URL hashes. |
| `insights_metric_records` | Provider-independent time-series metrics and dimensions. |
| `insights_sync_runs` | Future synchronization history, requested/collected ranges, counters, retries, and errors. |
| `insights_clarity_metrics` | Clarity-only metrics that do not fit the common schema. |
| `insights_posthog_metrics` | PostHog-only metrics and query metadata that do not fit the common schema. |

The common storage path is:

```text
Website -> ProviderInstance -> MetricRecord
Website -> Page -----------> MetricRecord
ProviderInstance ----------> SyncRun
ProviderInstance ----------> ClarityMetric / PostHogMetric
```

`MetricRecord` stores a metric key such as `pageviews`, `unique_visitors`, `sessions`, `new_visitors`, `returning_visitors`, `engagement_time`, or `bounce_rate`. Its `dimension_type` and `dimension_key` support traffic sources, browsers, devices, geographic values, behavioral metrics, and future dimensions without a migration for every metric. Page metrics additionally use `page_id` and `scope_key`.

The record stores `period_start`, `period_end`, `granularity`, and `collected_at` separately. This preserves the difference between the period represented by a provider response and the time that response was collected. The host application or future collector is responsible for converting provider timestamps into the configured reporting timezone before persistence.

Pages store the canonical URL as text and a fixed-length `url_hash` for uniqueness. URL normalization is intentionally not performed by the package in this phase; future collectors should normalize query strings according to the host application's chosen policy before creating a page record.

## Idempotency

Normalized records use a deterministic `record_hash` and a unique constraint on `(provider_instance_id, record_hash)`. This prevents a repeated collection of the same normalized metric period from creating duplicates while allowing the same metric identity to exist for different provider instances.

The package registers `Nishtman\LaravelInsights\Support\RecordIdentity`, which produces the hash from the metric, dimension, scope, granularity, and period boundaries. Future persistence code should use it consistently. Provider-specific metric tables use the same idempotency strategy.

## Provider-specific storage

The common table is the intended source for future package reporting. Clarity and PostHog tables are separate extension points for metrics or metadata that cannot be represented usefully as common records. They reference `insights_provider_instances`, so provider-specific data remains associated with both its website and its configured provider instance without placing provider-specific columns in the common table.

Raw provider responses are not stored in Phase 2. This avoids making raw payload retention mandatory and avoids accidentally persisting credentials or authentication headers. A future opt-in raw-response table can be added independently if troubleshooting or reprocessing requires it.

## Database compatibility

The migrations use Laravel's schema abstraction, portable strings, decimals, timestamps, text fields, foreign keys, and fixed-length hashes. They do not use JSON querying, enums, generated columns, vendor-specific SQL, or database-specific indexes.

Long URL values are kept in a text column and indexed through a 64-character hash. Other indexed strings are deliberately bounded to remain compatible with MariaDB 10.3 and utf8mb4 index-length limits. The package does not change the host database charset, collation, or server configuration.

## Intended future workflow

Future collection components are expected to:

1. Resolve a configured website and provider instance.
2. Create a `SyncRun` for the requested period.
3. Fetch provider data and normalize common metrics into `MetricRecord` values.
4. Persist provider-specific values in the relevant extension table when needed.
5. Use deterministic record identities to make retries idempotent.
6. Complete the `SyncRun` with collected ranges, counters, timestamps, and errors.

No collection, scheduling, reporting, or dashboard implementation is included in this phase.
