<?php

namespace Nishtman\LaravelInsights;

use Nishtman\LaravelInsights\Providers\Clarity\ClarityAnalytics;
use Nishtman\LaravelInsights\Providers\Clarity\ClarityCollector;
use Nishtman\LaravelInsights\Providers\Clarity\ClarityConnectionResolver;

final class WebsiteAnalytics
{
    public function __construct(
        private readonly string $websiteKey,
        private readonly ClarityConnectionResolver $clarityConnections,
        private readonly ClarityCollector $clarityCollector,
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
}
