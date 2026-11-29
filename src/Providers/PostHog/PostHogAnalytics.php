<?php

namespace Nishtman\LaravelInsights\Providers\PostHog;

use Nishtman\LaravelInsights\Providers\PostHog\Data\PostHogCollectionResult;
use Nishtman\LaravelInsights\Providers\PostHog\Http\PostHogRequest;

final class PostHogAnalytics
{
    public function __construct(
        private readonly PostHogConnection $connection,
        private readonly PostHogCollector $collector,
        private readonly string $websiteKey,
        private readonly string $instanceKey,
    ) {
    }

    public function collect(?PostHogRequest $request = null): PostHogCollectionResult
    {
        return $this->collector->collect($this->websiteKey, $this->instanceKey, $request);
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
