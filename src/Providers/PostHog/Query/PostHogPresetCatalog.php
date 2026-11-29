<?php

namespace Nishtman\LaravelInsights\Providers\PostHog\Query;

final class PostHogPresetCatalog
{
    /**
     * @return list<PostHogPresetDefinition>
     */
    public function all(): array
    {
        return [
            new PostHogPresetDefinition(
                id: 'overall_traffic',
                name: 'Overall traffic',
                description: 'Pageviews, unique visitors, sessions, and pages per session for the configured website host.',
                fields: ['total_pageviews', 'unique_visitors', 'total_sessions', 'pages_per_session'],
                limitations: [
                    'Unique visitors are distinct PostHog person IDs.',
                    'Sessions are distinct $session_id values and depend on PostHog session capture.',
                ],
                queryTemplate: <<<'HOGQL'
SELECT
    count() AS total_pageviews,
    count(DISTINCT person_id) AS unique_visitors,
    count(DISTINCT properties.$session_id) AS total_sessions,
    round(
        count() / nullIf(count(DISTINCT properties.$session_id), 0),
        2
    ) AS pages_per_session
FROM events
WHERE
    event = '$pageview'
    AND properties.$host = {{host}}
    AND timestamp >= now() - INTERVAL {{period_days}} DAY
HOGQL,
            ),
            new PostHogPresetDefinition(
                id: 'new_returning_visitors',
                name: 'New and returning visitors',
                description: 'Classifies pageview visitors by their first observed pageview in the available PostHog event history.',
                fields: ['new_users', 'returning_users'],
                limitations: [
                    'A visitor is new when their first retained pageview is inside the collection window.',
                    'PostHog retention limits mean this cannot prove that a person never visited before the retained history.',
                ],
                queryTemplate: <<<'HOGQL'
WITH first_seen AS (
    SELECT
        person_id,
        min(timestamp) AS first_ts
    FROM events
    WHERE
        event = '$pageview'
        AND properties.$host = {{host}}
    GROUP BY person_id
)
SELECT
    count(DISTINCT if(
        f.first_ts >= now() - INTERVAL {{period_days}} DAY,
        e.person_id,
        NULL
    )) AS new_users,
    count(DISTINCT if(
        f.first_ts < now() - INTERVAL {{period_days}} DAY,
        e.person_id,
        NULL
    )) AS returning_users
FROM events e
INNER JOIN first_seen f
    ON e.person_id = f.person_id
WHERE
    e.event = '$pageview'
    AND e.properties.$host = {{host}}
    AND e.timestamp >= now() - INTERVAL {{period_days}} DAY
HOGQL,
            ),
            new PostHogPresetDefinition(
                id: 'most_visited_pages',
                name: 'Most visited pages',
                description: 'Ranks page paths by pageviews and distinct visitors for the configured website host.',
                fields: ['page_path', 'views_count', 'unique_users'],
                limitations: [
                    'The result is limited to the top 50 page paths.',
                    'The path is read from PostHog properties.$pathname.',
                ],
                queryTemplate: <<<'HOGQL'
SELECT
    properties.$pathname AS page_path,
    count() AS views_count,
    count(DISTINCT person_id) AS unique_users
FROM events
WHERE
    event = '$pageview'
    AND properties.$host = {{host}}
    AND timestamp >= now() - INTERVAL {{period_days}} DAY
GROUP BY page_path
ORDER BY views_count DESC
LIMIT 50
HOGQL,
            ),
            new PostHogPresetDefinition(
                id: 'utm_performance',
                name: 'UTM performance',
                description: 'Ranks pageview attribution by UTM source, medium, and campaign.',
                fields: ['utm_source', 'utm_medium', 'utm_campaign', 'unique_visitors', 'sessions'],
                limitations: [
                    'Missing or empty UTM properties are grouped under the literal value none.',
                    'The result is limited to the top 30 attribution groups.',
                ],
                queryTemplate: <<<'HOGQL'
SELECT
    coalesce(nullIf(properties.utm_source, ''), 'none') AS utm_source,
    coalesce(nullIf(properties.utm_medium, ''), 'none') AS utm_medium,
    coalesce(nullIf(properties.utm_campaign, ''), 'none') AS utm_campaign,
    count(DISTINCT person_id) AS unique_visitors,
    count(DISTINCT properties.$session_id) AS sessions
FROM events
WHERE
    event = '$pageview'
    AND properties.$host = {{host}}
    AND timestamp >= now() - INTERVAL {{period_days}} DAY
GROUP BY
    utm_source,
    utm_medium,
    utm_campaign
ORDER BY unique_visitors DESC
LIMIT 30
HOGQL,
            ),
        ];
    }
}
