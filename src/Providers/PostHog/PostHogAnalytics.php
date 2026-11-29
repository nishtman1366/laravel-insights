<?php

namespace Nishtman\LaravelInsights\Providers\PostHog;

use Nishtman\LaravelInsights\Providers\PostHog\Data\PostHogCollectionResult;
use Nishtman\LaravelInsights\Providers\PostHog\Http\PostHogRequest;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogPreset;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogPresetCatalog;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogPresetRegistry;

final class PostHogAnalytics
{
    public function __construct(
        private readonly PostHogConnection $connection,
        private readonly PostHogCollector $collector,
        private readonly PostHogPresetCatalog $presetCatalog,
        private readonly string $websiteKey,
        private readonly string $instanceKey,
    ) {
    }

    public function collect(?PostHogRequest $request = null): PostHogCollectionResult
    {
        return $this->collector->collect($this->websiteKey, $this->instanceKey, $request);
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
