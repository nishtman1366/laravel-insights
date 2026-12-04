<?php

namespace Nishtman\LaravelInsights\Providers\PostHog\Query;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Nishtman\LaravelInsights\Exceptions\PostHogConfigurationException;
use Nishtman\LaravelInsights\Exceptions\PostHogInvalidRequestException;
use Nishtman\LaravelInsights\Providers\PostHog\Http\PostHogRequest;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogConnection;

final class PostHogHistoryQuery
{
    public function request(
        PostHogConnection $connection,
        DateTimeInterface $periodStart,
        DateTimeInterface $periodEnd,
    ): PostHogRequest {
        $websiteHost = $connection->configuration['website_host'] ?? null;

        if (! is_string($websiteHost) || trim($websiteHost) === '') {
            throw new PostHogConfigurationException(
                'PostHog historical collection requires a website host.',
            );
        }

        $start = DateTimeImmutable::createFromInterface($periodStart)
            ->setTimezone(new DateTimeZone('UTC'));
        $end = DateTimeImmutable::createFromInterface($periodEnd)
            ->setTimezone(new DateTimeZone('UTC'));

        if ($end <= $start) {
            throw new PostHogInvalidRequestException(
                'PostHog historical collection intervals must end after they start.',
            );
        }

        $query = <<<'HOGQL'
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
    AND timestamp >= toDateTime({{period_start}}, 'UTC')
    AND timestamp < toDateTime({{period_end}}, 'UTC')
HOGQL;

        $query = str_replace(
            ['{{host}}', '{{period_start}}', '{{period_end}}'],
            [
                HogQL::string(trim($websiteHost)),
                HogQL::string($start->format('Y-m-d H:i:s')),
                HogQL::string($end->format('Y-m-d H:i:s')),
            ],
            $query,
        );

        return new PostHogRequest($query, 'laravel-insights.history.3h');
    }

    public function pageViews(
        PostHogConnection $connection,
        DateTimeInterface $periodStart,
        DateTimeInterface $periodEnd,
    ): PostHogRequest {
        return $this->dimensionRequest(
            connection: $connection,
            periodStart: $periodStart,
            periodEnd: $periodEnd,
            query: <<<'HOGQL'
SELECT
    properties.$pathname AS page_path,
    count() AS views_count,
    count(DISTINCT person_id) AS unique_users
FROM events
WHERE
    event = '$pageview'
    AND properties.$host = {{host}}
    AND timestamp >= toDateTime({{period_start}}, 'UTC')
    AND timestamp < toDateTime({{period_end}}, 'UTC')
GROUP BY page_path
ORDER BY views_count DESC
LIMIT 50
HOGQL,
            name: 'laravel-insights.history.3h.pages',
        );
    }

    public function trafficSources(
        PostHogConnection $connection,
        DateTimeInterface $periodStart,
        DateTimeInterface $periodEnd,
    ): PostHogRequest {
        return $this->dimensionRequest(
            connection: $connection,
            periodStart: $periodStart,
            periodEnd: $periodEnd,
            query: <<<'HOGQL'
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
    AND timestamp >= toDateTime({{period_start}}, 'UTC')
    AND timestamp < toDateTime({{period_end}}, 'UTC')
GROUP BY
    utm_source,
    utm_medium,
    utm_campaign
ORDER BY sessions DESC
LIMIT 30
HOGQL,
            name: 'laravel-insights.history.3h.traffic-sources',
        );
    }

    private function dimensionRequest(
        PostHogConnection $connection,
        DateTimeInterface $periodStart,
        DateTimeInterface $periodEnd,
        string $query,
        string $name,
    ): PostHogRequest {
        $websiteHost = $connection->configuration['website_host'] ?? null;

        if (! is_string($websiteHost) || trim($websiteHost) === '') {
            throw new PostHogConfigurationException(
                'PostHog historical collection requires a website host.',
            );
        }

        $start = DateTimeImmutable::createFromInterface($periodStart)->setTimezone(new DateTimeZone('UTC'));
        $end = DateTimeImmutable::createFromInterface($periodEnd)->setTimezone(new DateTimeZone('UTC'));

        if ($end <= $start) {
            throw new PostHogInvalidRequestException(
                'PostHog historical collection intervals must end after they start.',
            );
        }

        return new PostHogRequest(
            str_replace(
                ['{{host}}', '{{period_start}}', '{{period_end}}'],
                [
                    HogQL::string(trim($websiteHost)),
                    HogQL::string($start->format('Y-m-d H:i:s')),
                    HogQL::string($end->format('Y-m-d H:i:s')),
                ],
                $query,
            ),
            $name,
        );
    }
}
