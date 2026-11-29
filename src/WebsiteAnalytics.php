<?php

namespace Nishtman\LaravelInsights;

use Nishtman\LaravelInsights\Providers\Clarity\ClarityAnalytics;
use Nishtman\LaravelInsights\Providers\Clarity\ClarityCollector;
use Nishtman\LaravelInsights\Providers\Clarity\ClarityConnectionResolver;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogAnalytics;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogCollector;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogConnectionResolver;

final class WebsiteAnalytics
{
    public function __construct(
        private readonly string $websiteKey,
        private readonly ClarityConnectionResolver $clarityConnections,
        private readonly ClarityCollector $clarityCollector,
        private readonly PostHogConnectionResolver $postHogConnections,
        private readonly PostHogCollector $postHogCollector,
    ) {
    }

    public function clarity(string $instanceKey): ClarityAnalytics
    {
        return new ClarityAnalytics(
            connection: $this->clarityConnections->resolve($this->websiteKey, $instanceKey),
            collector: $this->clarityCollector,
            websiteKey: $this->websiteKey,
            instanceKey: $instanceKey,
        );
    }

    public function posthog(string $instanceKey): PostHogAnalytics
    {
        return new PostHogAnalytics(
            connection: $this->postHogConnections->resolve($this->websiteKey, $instanceKey),
            collector: $this->postHogCollector,
            websiteKey: $this->websiteKey,
            instanceKey: $instanceKey,
        );
    }
}
