# Provider coverage strategy

This document records the package-level coverage boundary established during
the Phase 3.2 audit. It is a collection strategy, not a reporting or date
range aggregation layer.

## Recommended ownership

| Capability | Preferred source | Stored form | Important limitation |
| --- | --- | --- | --- |
| Total page views | PostHog `overall_traffic` | One aggregate snapshot | Do not sum overlapping rolling snapshots. |
| Unique visitors | PostHog `overall_traffic` | One aggregate snapshot | Distinct `person_id`; do not sum dimensional groups or daily snapshots. |
| Sessions | PostHog `overall_traffic` | One aggregate snapshot | Distinct `properties.$session_id`; depends on session capture. |
| Most visited pages | PostHog `most_visited_pages` | Bounded page breakdown | Uses pageview events and is limited to the top 50 paths. |
| UTM campaigns | PostHog `utm_performance` | Bounded attribution breakdown | Depends on UTM properties being captured; missing values are grouped as `none`. |
| Acquisition channel/source | Clarity dimensions or a project-specific PostHog query | Dimensional snapshot | Dimensional values are not an overall visitor total. |
| Browser, device, OS | Clarity dimensions | Dimensional snapshot | Useful breakdowns, but values overlap and must not be added into totals. |
| Country | Clarity `Country/Region` dimension | Dimensional snapshot | Optional because it consumes a request and is not required for core reporting. |
| Behavioral signals | Clarity provider metrics | Provider-specific snapshot | Examples include rage clicks, dead clicks, excessive scroll, and errors. |

PostHog is therefore the preferred source for aggregate traffic metrics and
UTM performance. Clarity remains useful for behavioral and visitor/device
breakdowns. Similar names do not make metrics from the two providers
interchangeable.

## Collection request budget

The package sends one request for each explicit `collect()` call. It does not
silently fan out over dimensions or create a second persistence path.

For Clarity, the API permits at most three dimensions per request. A host
collection plan with six dimensions therefore requires two requests per
project and cycle. A plan with nine dimensions (for example Browser, Device,
Country/Region, OS, Source, Medium, Campaign, Channel, and URL) requires
three. An empty-dimension `ClarityRequest` is supported and is the request to
use when the provider supplies an overall aggregate. The package does not
assume that a dimensional response can replace that aggregate.

When requests are budgeted, prioritize:

1. an empty-dimension aggregate, if the Clarity project returns reliable
   overall values;
2. Browser, Device, and OS;
3. Source, Medium, Channel, Campaign, and URL;
4. Country/Region only when the remaining quota justifies it.

Clarity synchronization records enforce the existing daily request limit and
idempotency by request signature. The package does not retry or deliberately
exceed that limit.

For PostHog, each built-in preset is one bounded Query API request. The
optional `PostHogAnalytics::collectPresets()` method runs only the selected
presets through the existing collector, normalizer, persistence, and
idempotency flow. A four-preset run is four requests; it is not a single
combined query.

## Snapshot and aggregation rules

Clarity exports are rolling 1–3 day windows and PostHog presets are rolling
collection windows. Both are snapshots, not daily additive facts. Consumers
must retain the period and provider-instance identity and must not sum
overlapping snapshots. Dimensional rows must not be summed to calculate
unique visitors because the same visitor can occur in multiple groups.

PostHog preset snapshots are aggregate results, not raw events. They remain
separate from other normalized metric records through their query hash and
provider-specific metadata. An empty, valid PostHog result is a completed
collection with zero persisted metrics; it is not treated as a provider
failure. Completed runs record a compact result summary in synchronization
metadata so an empty result is distinguishable from an unprocessed run.

## Audit conclusions for the current host dataset

The development database audit found that all existing core metric records
were from Clarity, while the PostHog provider-specific table was empty. The
stored PostHog synchronization runs completed with zero records and did not
retain the Query API response, so the exact upstream reason for the empty
results cannot be proved from persisted data alone. The package client accepts
the configured EU Query API host and the configured credentials; a future
collection run with result metadata or provider logs is required to identify
whether the cause is project data, event retention/schema, query filtering, or
provider-side behavior.

The Clarity normalizer now canonicalizes both `Pages Views`/`pages_views` to
`pageviews` and `Distinct User Count`/`distinct_user_count` to
`unique_visitors`. This corrects metric identity for future collections. It
does not convert a provider-returned zero into a positive value and does not
alter existing records.

The host application must explicitly use the aggregate Clarity request and/or
the PostHog preset API in its collection orchestration. The package cannot
make an arbitrary host-configured HogQL query website-scoped without changing
its meaning, so custom queries must include their own project/site filter.
