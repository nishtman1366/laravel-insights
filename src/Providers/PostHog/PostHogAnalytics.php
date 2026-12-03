<?php

namespace Nishtman\LaravelInsights\Providers\PostHog;

use Nishtman\LaravelInsights\Providers\PostHog\Data\PostHogCollectionResult;
use Nishtman\LaravelInsights\Providers\PostHog\Http\PostHogRequest;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogPreset;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogPresetCatalog;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogPresetRegistry;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogPresetResult;
use Nishtman\LaravelInsights\Exceptions\PostHogInvalidRequestException;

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
