# Database architecture

This document describes the Phase 2 schema for `nishtman/laravel-insights`.

## Relationships

- One `insights_websites` record has many `insights_provider_instances` records.
- One website can have multiple instances of the same provider; the unique key is `(website_id, provider, identifier)`.
- One website has many `insights_pages`; `(website_id, url_hash)` identifies a canonical page.
- One provider instance has many provider-independent `insights_metric_records` records.
- A metric record may point to a website page, or remain website-wide by using a global scope.
- One provider instance has many `insights_sync_runs` records.
- Provider-specific Clarity and PostHog records belong to a provider instance and are not required by the common reporting model.

## Common metric records

`insights_metric_records` is a normalized time-series fact table. It intentionally does not have one table or column for every metric. The `metric_key`, dimension fields, value, unit, period, and granularity describe the record.

Examples of common metric keys include:

- `pageviews`
- `unique_visitors`
- `sessions`
- `new_visitors`
- `returning_visitors`
- `engagement_time`
- `bounce_rate`

Traffic sources, page metrics, browser/device values, geographic values, and behavioral metrics are represented as dimensions and/or page associations. New metric keys do not require schema changes.

Dimension keys and labels are stored in unindexed 1024-character columns. Page URLs remain text values with a fixed-length URL hash for uniqueness, and normalized metric idempotency continues to use `record_hash`. This accommodates long percent-encoded URLs and dimension combinations without putting long utf8mb4 values into unique or composite indexes.

## Periods and collection time

Every metric record stores both the represented interval (`period_start` and `period_end`) and the collection timestamp (`collected_at`). `granularity` is a portable string such as `hourly`, `daily`, `weekly`, `monthly`, or `custom`.

Clarity rolling snapshots additionally store `observation_window_days` with values 1, 2, or 3 and use `granularity = rolling`. The value is part of the record identity so overlapping one-day and three-day snapshots are not confused with exact daily records.

This allows a provider response covering a rolling period to be distinguished from an exact calendar-day response. Timezone conversion belongs to the future normalization layer; the database does not assume UTC or a provider-specific timezone.

## Idempotency

`record_hash` is a fixed-length SHA-256 identity generated from the normalized metric identity. The unique `(provider_instance_id, record_hash)` constraint is intentionally short enough for MariaDB 10.3 and prevents duplicate records during retries.

`RecordIdentity` is a small package service for producing this identity consistently. It does not perform persistence or synchronization.

## Synchronization metadata

`insights_sync_runs` records requested and successfully collected ranges, lifecycle timestamps, request signature, Clarity request window/dimensions, request/record counters, retry count, and error information. It is history, not a scheduler. `last_successful_sync_at` on the provider-instance record is a denormalized lookup value maintained after a successful Clarity collection.

## Raw data policy

No raw provider response table is included in Phase 2. Normalized provider-specific details are limited to text fields in their respective extension tables. This keeps raw payload retention optional and allows a later phase to introduce a retention policy without coupling it to normalized reporting data.

## Migration loading

The package service provider calls `loadMigrationsFrom()` for `database/migrations`. Laravel discovers these migrations, but the host application controls when `php artisan migrate` is run. The same migration files may optionally be published under the `laravel-insights-migrations` tag; an application should use either package-loaded or published copies, not both.
