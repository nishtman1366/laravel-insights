<?php

namespace Nishtman\LaravelInsights;

use Nishtman\LaravelInsights\Providers\Clarity\ClarityCollector;
use Nishtman\LaravelInsights\Providers\Clarity\ClarityConnectionResolver;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogCollector;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogConnectionResolver;

final class InsightsManager
{
    public function __construct(
        private readonly ClarityConnectionResolver $clarityConnections,
        private readonly ClarityCollector $clarityCollector,
        private readonly PostHogConnectionResolver $postHogConnections,
        private readonly PostHogCollector $postHogCollector,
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
        );
    }
}
