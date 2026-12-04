# PostHog integration

The package collects PostHog analytics through the documented private Query API:

```text
POST {host}/api/projects/{project_id}/query
Authorization: Bearer <personal API key>
```

The request body is a `HogQLQuery` object containing the configured query and name. The package does not call undocumented event or dashboard endpoints.

## Configuration

Configure instances under the existing `projects` configuration. The package-level defaults are under `providers.posthog` and can be overridden per instance:

```php
'providers' => [
    'posthog' => [
        'host' => env('LARAVEL_INSIGHTS_POSTHOG_HOST', 'https://us.posthog.com'),
        'endpoints' => [
            'query' => '/api/projects/{project_id}/query',
        ],
        'request' => [
            'timeout' => 30,
            'connect_timeout' => 10,
        ],
        'collection' => [
            'period_days' => 1,
            'max_rows' => 1000,
        ],
        'query' => [
            'name' => 'laravel-insights-event-counts',
            'sql' => 'SELECT event, count() AS event_count FROM events GROUP BY event ORDER BY event_count DESC LIMIT 1000',
        ],
    ],
],

'projects' => [
    'website_1' => [
        'enabled' => true,
        'posthog' => [
            'main' => [
                'enabled' => true,
                'project_id' => env('LARAVEL_INSIGHTS_POSTHOG_WEBSITE_1_MAIN_PROJECT_ID'),
                'token' => env('LARAVEL_INSIGHTS_POSTHOG_WEBSITE_1_MAIN_TOKEN'),
                'host' => env('LARAVEL_INSIGHTS_POSTHOG_WEBSITE_1_MAIN_HOST', 'https://us.posthog.com'),
            ],
        ],
    ],
],
```

Suggested environment names are:

```dotenv
LARAVEL_INSIGHTS_POSTHOG_WEBSITE_1_MAIN_PROJECT_ID=
LARAVEL_INSIGHTS_POSTHOG_WEBSITE_1_MAIN_TOKEN=
LARAVEL_INSIGHTS_POSTHOG_WEBSITE_1_MAIN_HOST=https://us.posthog.com
LARAVEL_INSIGHTS_POSTHOG_WEBSITE_1_MAIN_QUERY_ENDPOINT=/api/projects/{project_id}/query
```

Use `https://eu.posthog.com` for EU projects, or the self-hosted project host. The token must be a Personal API Key (`phx_...`) with `query:read`, or another credential whose scopes explicitly permit Query API access. A public project token (`phc_...`) is not a private analytics-query credential. Credentials are only read at runtime and are not written to package tables.

## Collection and normalized metrics

Collection is called from host application code:

```php
$result = app(\Nishtman\LaravelInsights\InsightsManager::class)
    ->website('website_1')
    ->posthog('main')
    ->collect();
```

The default query is a bounded one-day rolling event breakdown. It is intentionally one query per collection and does not enumerate every event property or dimension. A custom query may be passed with `PostHogRequest`, but it should remain bounded and return the supported aliases documented below.

- `event_count`: numeric `event_count`, `count`, or `count()` result.
- `pageviews`: derived only for rows whose `event` is exactly `$pageview`.
- `unique_users`: only a numeric query column explicitly aliased as `unique_users`, `unique_visitors`, `distinct_users`, or `count_distinct_users`.

Other query columns are dimensions. `event`, `event_name`, `$current_url`, `current_url`, `url`, `host`, `browser`, `os`, `operating_system`, `device`, and `device_type` receive stable canonical keys. Other scalar columns are snake-cased. Null, missing, and empty values remain empty dimension components and are not changed to `unknown` or the string `null`.

Common normalized values are written to `insights_metric_records`. Query hash, query name, and normalized source dimensions are written to `insights_posthog_metrics`. Both use the provider instance and deterministic record hash, so repeating the same query for the same collection period updates the existing records. A completed identical query is skipped for a provider instance during the same UTC day.

## Historical three-hour data

The host application's historical command requests one complete three-hour
interval at a time and stores overall, page, and UTM-source rows:

```bash
php artisan analytics:collect-posthog-history --days=7
```

The current interval is excluded. Page and source records are only written
when PostHog returns those dimensions; overall values are never distributed
across dimensions.

## Exact unique visitor aggregates

Use the package API when a report needs the exact distinct visitor total for a
range. It queries `count(DISTINCT person_id)` for the complete range and stores
the result in `insights_metric_records` with `granularity = range` and a
range-specific identity. It never sums three-hour distinct counts.

```php
$result = app(\Nishtman\LaravelInsights\InsightsManager::class)
    ->aggregateUniqueVisitors(
        websiteKey: 'website_1',
        instanceKey: 'main',
        periodStart: new \DateTimeImmutable('2026-11-01 00:00:00', new \DateTimeZone('Asia/Tehran')),
        periodEnd: new \DateTimeImmutable('2026-11-16 00:00:00', new \DateTimeZone('Asia/Tehran')),
    );
```

Historical ranges reuse an existing exact aggregate. Ranges including the
current local calendar day refresh it and update the same record. A valid zero
is stored and returned as available; an empty or failed provider response is
not converted into zero.

The package command uses the same API:

```bash
php artisan insights:aggregate-unique-visitors --days=15
php artisan insights:aggregate-unique-visitors \
    --website=website_1 --start-date=2026-11-01 --end-date=2026-11-15
```

Use `--instance=main` to target one PostHog instance. The command is not
scheduled and does not delete or reset existing records.

## Errors and provider limits

Authentication (401), authorization/scope failures (403), rate limiting (429), connection failures, invalid JSON, malformed Query API results, normalization errors, and persistence failures are represented by package exceptions. A failed request creates a failed `insights_sync_runs` record and is not converted into an empty successful result. API tokens are not included in exception messages.

PostHog controls Query API rate limits, personal-key read budgets, query cost, and project permissions. The package does not retry, paginate an arbitrary query, or fan out over dimensions. The configured query should include its own appropriate `LIMIT` and should not request more than the package's configured 1,000-row maximum.
