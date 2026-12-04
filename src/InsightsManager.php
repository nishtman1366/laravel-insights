<?php

namespace Nishtman\LaravelInsights;

use DateTimeInterface;
use Nishtman\LaravelInsights\Providers\Clarity\ClarityCollector;
use Nishtman\LaravelInsights\Providers\PostHog\Data\UniqueVisitorAggregationResult;
use Nishtman\LaravelInsights\Providers\Clarity\ClarityConnectionResolver;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogCollector;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogConnectionResolver;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogPresetCatalog;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogHistoryQuery;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogUniqueVisitorQuery;

final class InsightsManager
{
    public function __construct(
        private readonly ClarityConnectionResolver $clarityConnections,
        private readonly ClarityCollector $clarityCollector,
        private readonly PostHogConnectionResolver $postHogConnections,
        private readonly PostHogCollector $postHogCollector,
        private readonly PostHogPresetCatalog $postHogPresetCatalog,
        private readonly ?PostHogHistoryQuery $postHogHistoryQuery = null,
        private readonly ?PostHogUniqueVisitorQuery $postHogUniqueVisitorQuery = null,
    ) {
    }

    public function website(string $websiteKey): WebsiteAnalytics
    {
        return new WebsiteAnalytics(
            websiteKey: $websiteKey,
            clarityConnections: $this->clarityConnections,
            clarityCollector: $this->clarityCollector,
            postHogConnections: $this->postHogConnections,
            postHogCollector: $this->postHogCollector,
            postHogPresetCatalog: $this->postHogPresetCatalog,
            postHogHistoryQuery: $this->postHogHistoryQuery,
            postHogUniqueVisitorQuery: $this->postHogUniqueVisitorQuery,
        );
    }

    public function aggregateUniqueVisitors(
        string $websiteKey,
        string $instanceKey,
        DateTimeInterface $periodStart,
        DateTimeInterface $periodEnd,
    ): UniqueVisitorAggregationResult {
        return $this->website($websiteKey)
            ->posthog($instanceKey)
            ->aggregateUniqueVisitors($periodStart, $periodEnd);
    }
}
