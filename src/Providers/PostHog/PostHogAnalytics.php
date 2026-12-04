<?php

namespace Nishtman\LaravelInsights\Providers\PostHog;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Nishtman\LaravelInsights\Models\MetricRecord;
use Nishtman\LaravelInsights\Providers\PostHog\Data\UniqueVisitorAggregationResult;
use Nishtman\LaravelInsights\Providers\PostHog\Data\PostHogCollectionResult;
use Nishtman\LaravelInsights\Providers\PostHog\Http\PostHogRequest;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogPreset;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogPresetCatalog;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogPresetRegistry;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogPresetResult;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogHistoryQuery;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogUniqueVisitorQuery;
use Nishtman\LaravelInsights\Exceptions\PostHogInvalidRequestException;

final class PostHogAnalytics
{
    private const UNIQUE_AGGREGATE_SCOPE = 'aggregate:posthog:unique-visitors';

    public function __construct(
        private readonly PostHogConnection $connection,
        private readonly PostHogCollector $collector,
        private readonly PostHogPresetCatalog $presetCatalog,
        private readonly string $websiteKey,
        private readonly string $instanceKey,
        private readonly ?PostHogHistoryQuery $historyQuery = null,
        private readonly ?PostHogUniqueVisitorQuery $uniqueVisitorQuery = null,
    ) {
    }

    public function collect(?PostHogRequest $request = null): PostHogCollectionResult
    {
        return $this->collector->collect($this->websiteKey, $this->instanceKey, $request);
    }

    public function collectHistory(
        DateTimeInterface $periodStart,
        DateTimeInterface $periodEnd,
    ): PostHogCollectionResult {
        $historyQuery = $this->historyQuery ?? new PostHogHistoryQuery();
        $request = $historyQuery->request($this->connection, $periodStart, $periodEnd);

        return $this->collector->collectWindow(
            websiteKey: $this->websiteKey,
            instanceKey: $this->instanceKey,
            request: $request,
            periodStart: $periodStart instanceof DateTimeImmutable
                ? $periodStart
                : DateTimeImmutable::createFromInterface($periodStart),
            periodEnd: $periodEnd instanceof DateTimeImmutable
                ? $periodEnd
                : DateTimeImmutable::createFromInterface($periodEnd),
            granularity: '3h',
        );
    }

    /**
     * Collect the dimensional history requests for the same interval as the
     * overall historical request. These rows power page and traffic-source
     * reports without deriving dimensions from overall totals.
     *
     * @return list<PostHogCollectionResult>
     */
    public function collectHistoryBreakdowns(
        DateTimeInterface $periodStart,
        DateTimeInterface $periodEnd,
    ): array {
        $historyQuery = $this->historyQuery ?? new PostHogHistoryQuery();
        $start = DateTimeImmutable::createFromInterface($periodStart);
        $end = DateTimeImmutable::createFromInterface($periodEnd);
        $results = [];

        foreach ([
            $historyQuery->pageViews($this->connection, $start, $end),
            $historyQuery->trafficSources($this->connection, $start, $end),
        ] as $request) {
            $results[] = $this->collector->collectWindow(
                websiteKey: $this->websiteKey,
                instanceKey: $this->instanceKey,
                request: $request,
                periodStart: $start,
                periodEnd: $end,
                granularity: '3h',
            );
        }

        return $results;
    }

    public function aggregateUniqueVisitors(
        DateTimeInterface $periodStart,
        DateTimeInterface $periodEnd,
    ): UniqueVisitorAggregationResult {
        $start = DateTimeImmutable::createFromInterface($periodStart)->setTimezone(new DateTimeZone('UTC'));
        $end = DateTimeImmutable::createFromInterface($periodEnd)->setTimezone(new DateTimeZone('UTC'));
        $timezone = (string) ($this->connection->website->timezone ?: 'UTC');
        $localEnd = $end->setTimezone(new DateTimeZone($timezone));
        $currentDayStart = (new DateTimeImmutable('now', new DateTimeZone($timezone)))->setTime(0, 0, 0);
        $historical = $localEnd <= $currentDayStart;

        $existing = $this->collector->findPersistedRecord(
            connection: $this->connection,
            metricKey: 'unique_users',
            dimensionType: 'overall',
            dimensionKey: 'overall',
            scopePrefix: self::UNIQUE_AGGREGATE_SCOPE,
            granularity: 'range',
            periodStart: $start,
            periodEnd: $end,
        );

        if ($historical && $existing !== null) {
            return $this->aggregationResult(
                record: $existing,
                periodStart: $start,
                periodEnd: $end,
                timezone: $timezone,
                queried: false,
                refreshed: false,
            );
        }

        $query = ($this->uniqueVisitorQuery ?? new PostHogUniqueVisitorQuery())->request(
            connection: $this->connection,
            periodStart: $start,
            periodEnd: $end,
        );
        $this->collector->collectWindow(
            websiteKey: $this->websiteKey,
            instanceKey: $this->instanceKey,
            request: $query,
            periodStart: $start,
            periodEnd: $end,
            granularity: 'range',
            scopePrefix: self::UNIQUE_AGGREGATE_SCOPE,
        );

        $record = $this->collector->findPersistedRecord(
            connection: $this->connection,
            metricKey: 'unique_users',
            dimensionType: 'overall',
            dimensionKey: 'overall',
            scopePrefix: self::UNIQUE_AGGREGATE_SCOPE,
            granularity: 'range',
            periodStart: $start,
            periodEnd: $end,
        );

        if ($record === null) {
            return new UniqueVisitorAggregationResult(
                websiteKey: $this->websiteKey,
                instanceKey: $this->instanceKey,
                periodStart: $start,
                periodEnd: $end,
                timezone: $timezone,
                value: null,
                available: false,
                queried: true,
                refreshed: $existing !== null,
                status: 'unavailable',
            );
        }

        return $this->aggregationResult(
            record: $record,
            periodStart: $start,
            periodEnd: $end,
            timezone: $timezone,
            queried: true,
            refreshed: $existing !== null,
        );
    }

    private function aggregationResult(
        MetricRecord $record,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        string $timezone,
        bool $queried,
        bool $refreshed,
    ): UniqueVisitorAggregationResult {
        $value = is_numeric($record->metric_value) ? (float) $record->metric_value : null;
        $value = $value !== null && fmod($value, 1.0) === 0.0 ? (int) $value : $value;

        return new UniqueVisitorAggregationResult(
            websiteKey: $this->websiteKey,
            instanceKey: $this->instanceKey,
            periodStart: $periodStart,
            periodEnd: $periodEnd,
            timezone: $timezone,
            value: $value,
            available: $value !== null,
            queried: $queried,
            refreshed: $refreshed,
            status: $value === null ? 'unavailable' : 'available',
        );
    }

    /**
     * Collect one or more built-in presets through the normal PostHog
     * collector. The returned array is keyed by preset identifier so callers
     * can preserve the distinction between aggregate and dimensional results.
     *
     * @param list<string>|null $presetIds
     * @return array<string, PostHogPresetResult>
     */
    public function collectPresets(?array $presetIds = null): array
    {
        $presetIds ??= array_map(
            static fn ($definition): string => $definition->id,
            $this->presets()->all(),
        );

        if (! array_is_list($presetIds)) {
            throw new PostHogInvalidRequestException('PostHog preset identifiers must be provided as a list.');
        }

        $results = [];

        foreach ($presetIds as $presetId) {
            if (! is_string($presetId) || trim($presetId) === '') {
                throw new PostHogInvalidRequestException(
                    'PostHog preset identifiers must be non-empty strings.',
                );
            }

            $results[$presetId] = $this->preset($presetId)->collect();
        }

        return $results;
    }

    public function presets(): PostHogPresetRegistry
    {
        return new PostHogPresetRegistry(
            definitions: $this->presetCatalog->all(),
            connection: $this->connection,
            collector: $this->collector,
        );
    }

    public function preset(string $presetId): PostHogPreset
    {
        return $this->presets()->get($presetId);
    }

    public function websiteKey(): string
    {
        return $this->websiteKey;
    }

    public function instanceKey(): string
    {
        return $this->instanceKey;
    }
}
