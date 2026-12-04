<?php

namespace Nishtman\LaravelInsights\Providers\PostHog\Query;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Nishtman\LaravelInsights\Exceptions\PostHogConfigurationException;
use Nishtman\LaravelInsights\Exceptions\PostHogInvalidRequestException;
use Nishtman\LaravelInsights\Providers\PostHog\Http\PostHogRequest;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogConnection;

final class PostHogUniqueVisitorQuery
{
    public function request(
        PostHogConnection $connection,
        DateTimeInterface $periodStart,
        DateTimeInterface $periodEnd,
    ): PostHogRequest {
        $websiteHost = $connection->configuration['website_host'] ?? null;

        if (! is_string($websiteHost) || trim($websiteHost) === '') {
            throw new PostHogConfigurationException(
                'PostHog unique visitor aggregation requires a website host.',
            );
        }

        $start = DateTimeImmutable::createFromInterface($periodStart)->setTimezone(new DateTimeZone('UTC'));
        $end = DateTimeImmutable::createFromInterface($periodEnd)->setTimezone(new DateTimeZone('UTC'));

        if ($end <= $start) {
            throw new PostHogInvalidRequestException(
                'PostHog unique visitor aggregation intervals must end after they start.',
            );
        }

        $query = <<<'HOGQL'
SELECT
    count(DISTINCT person_id) AS unique_visitors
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

        return new PostHogRequest($query, 'laravel-insights.aggregate.unique-visitors');
    }
}
