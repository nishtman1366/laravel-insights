# Built-in PostHog presets

PostHog presets are a provider-specific query catalog layered on top of the existing `PostHogRequest` and `PostHogCollector` flow. They do not create a second HTTP client, synchronization path, normalizer, or persistence mechanism.

## Public API

```php
$posthog = app(\Nishtman\LaravelInsights\InsightsManager::class)
    ->website('website_1')
    ->posthog('main');

$definitions = $posthog->presets()->all();
$result = $posthog->preset('overall_traffic')->collect();

foreach ($result->rows() as $row) {
    // Row fields are the stable aliases declared by the preset definition.
}
```

`presets()->all()` returns metadata definitions. Each definition contains `id`, `name`, `description`, `fields`, and `limitations`. `preset($id)->request()` exposes the generated `PostHogRequest` for advanced inspection. `preset($id)->collect()` executes it through the normal PostHog collection pipeline and returns a `PostHogPresetResult`.

For a deliberate coverage run, use `collectPresets([...])` on `PostHogAnalytics`. It returns an array keyed by preset ID and executes each selected preset through that same pipeline. This is intentionally opt-in: each preset is a separate Query API request, so callers should select only the reports needed for the collection cycle.

Unknown preset IDs raise `PostHogInvalidRequestException`.

## Execution and storage

`collect()` is a collection operation, not a query-only operation. It resolves the configured website and PostHog instance, builds the preset HogQL request, checks same-day synchronization idempotency, calls the Query API when needed, validates and normalizes the response, persists normalized values, and completes an `insights_sync_runs` record.

Preset metrics are written to the existing `insights_metric_records` table. They are not raw PostHog events; they are provider-returned aggregate snapshots. The records use `granularity = snapshot`, the collection period, provider instance, and a query-hash-prefixed scope. The corresponding `insights_posthog_metrics` records store the query hash and provider metadata, including the preset query name, query text, and source output field. This keeps preset snapshots distinguishable from other PostHog queries without adding another storage system.

If the same preset query is executed again successfully during the same UTC day, no HTTP request or duplicate persistence occurs. The package reconstructs the previously stored normalized rows from `insights_posthog_metrics`, so `rows()` remains usable and `skipped()` is `true`. If the same query is intentionally run for a new period, changed values update the same logical snapshot when the identity is unchanged; a different time window creates a distinct snapshot identity. Different websites and provider instances remain isolated. A valid empty result completes successfully and creates no metric records.

The returned `PostHogPresetResult` is the host-facing result object. Its `preset` property contains definition metadata, `rows()` returns stable output aliases, `skipped()` reports idempotent reuse, and `collection` exposes synchronization context for advanced callers. Host applications do not need to parse PostHog’s HTTP response structure.

For completed PostHog runs, `insights_sync_runs.request_dimensions` retains the request identity and adds a compact result summary: `result_rows`, `result_columns`, `normalized_metrics`, and `empty_result`. An empty result is a valid completed query with no persisted metric records; it is not treated as a collection failure.

## Preset catalog

| ID | Output fields | Meaning |
| --- | --- | --- |
| `overall_traffic` | `total_pageviews`, `unique_visitors`, `total_sessions`, `pages_per_session` | One aggregate row for pageviews on the configured website host. |
| `new_returning_visitors` | `new_users`, `returning_users` | Pageview visitors classified by first retained pageview. |
| `most_visited_pages` | `page_path`, `views_count`, `unique_users` | Top 50 page paths by pageviews and distinct person IDs. |
| `utm_performance` | `utm_source`, `utm_medium`, `utm_campaign`, `unique_visitors`, `sessions` | Top 30 UTM attribution groups by distinct visitors. |

The SQL aliases are preserved in `PostHogPresetResult::rows()`. For persistence, the existing provider-agnostic normalizer maps them to common metric keys: pageview aliases become `pageviews`, visitor aliases become `unique_users`, session aliases become `sessions`, and visitor classification aliases become `new_visitors` and `returning_visitors`.

## Host context and safe query construction

Preset filters use the event host stored in `properties.$host`. The value is resolved in this order:

1. `projects.<website>.posthog.<instance>.website_host`.
2. `projects.<website>.website_host`.
3. The hostname extracted from `projects.<website>.url`.

The PostHog API host (`providers.posthog.host` or the instance override) is not used as the event website host. A missing website host causes a configuration exception rather than an unfiltered cross-site query. The resolved value is escaped as a HogQL string literal before a preset request is created.

The default period is one day, controlled by the existing `providers.posthog.collection.period_days` setting and limited to 31 days. This is a collection window, not a public date-range/reporting API. The page and UTM presets retain bounded `LIMIT 50` and `LIMIT 30` clauses. The package does not automatically fan out across dimensions or paginate preset queries.

## Metric semantics and limitations

- `unique_visitors`, `unique_users`, and the visitor classifications use distinct `person_id` values. They are not browser-level or anonymous-cookie counts.
- `total_sessions` and `sessions` use distinct `properties.$session_id` values and depend on PostHog session capture.
- `pages_per_session` is rounded to two decimal places and is `NULL` when no session exists.
- New/returning classification uses `min(timestamp)` over retained pageview history. If the person visited before PostHog’s retention boundary, the query cannot know that history and may classify them as new.
- Missing or empty UTM properties are grouped as `none` by the query.
- PostHog property names and retention settings are project-dependent. Preset results therefore remain subject to the project’s event schema and retention policy.
