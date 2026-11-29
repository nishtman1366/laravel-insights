<?php

namespace Nishtman\LaravelInsights;

use Nishtman\LaravelInsights\Providers\Clarity\ClarityCollector;
use Nishtman\LaravelInsights\Providers\Clarity\ClarityConnectionResolver;

final class InsightsManager
{
    public function __construct(
        private readonly ClarityConnectionResolver $clarityConnections,
        private readonly ClarityCollector $clarityCollector,
    ) {
    }

    public function website(string $websiteKey): WebsiteAnalytics
    {
        return new WebsiteAnalytics(
            websiteKey: $websiteKey,
            clarityConnections: $this->clarityConnections,
            clarityCollector: $this->clarityCollector,
        );
    }
}
