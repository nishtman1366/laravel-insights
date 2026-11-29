<?php

namespace Nishtman\LaravelInsights\Providers\PostHog\Query;

use Nishtman\LaravelInsights\Providers\PostHog\Data\PostHogCollectionResult;
use Nishtman\LaravelInsights\Providers\PostHog\Http\PostHogRequest;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogCollector;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogConnection;

final class PostHogPreset
{
    public function __construct(
        private readonly PostHogPresetDefinition $definition,
        private readonly PostHogConnection $connection,
        private readonly PostHogCollector $collector,
    ) {
    }

    public function definition(): PostHogPresetDefinition
    {
        return $this->definition;
    }

    public function request(): PostHogRequest
    {
        return $this->definition->request($this->connection);
    }

    public function collect(): PostHogPresetResult
    {
        return new PostHogPresetResult(
            preset: $this->definition,
            collection: $this->collector->collect(
                websiteKey: $this->connection->website->key,
                instanceKey: $this->connection->instanceKey,
                request: $this->request(),
            ),
        );
    }
}
