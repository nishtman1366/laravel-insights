<?php

namespace Nishtman\LaravelInsights\Providers\PostHog\Query;

use Nishtman\LaravelInsights\Exceptions\PostHogInvalidRequestException;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogCollector;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogConnection;

final class PostHogPresetRegistry
{
    /**
     * @param list<PostHogPresetDefinition> $definitions
     */
    public function __construct(
        private readonly array $definitions,
        private readonly PostHogConnection $connection,
        private readonly PostHogCollector $collector,
    ) {
    }

    /**
     * @return list<PostHogPresetDefinition>
     */
    public function all(): array
    {
        return $this->definitions;
    }

    public function has(string $presetId): bool
    {
        foreach ($this->definitions as $definition) {
            if ($definition->id === $presetId) {
                return true;
            }
        }

        return false;
    }

    public function get(string $presetId): PostHogPreset
    {
        foreach ($this->definitions as $definition) {
            if ($definition->id === $presetId) {
                return new PostHogPreset($definition, $this->connection, $this->collector);
            }
        }

        throw new PostHogInvalidRequestException(
            sprintf('Unknown PostHog analytics preset: %s.', $presetId),
        );
    }
}
