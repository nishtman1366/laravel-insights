<?php

namespace Nishtman\LaravelInsights\Providers\PostHog\Data;

final readonly class NormalizedPostHogMetric
{
    /**
     * @param array<string, mixed> $metadata
     */
    public function __construct(
        public string $metricKey,
        public int|float $value,
        public string $dimensionType,
        public string $dimensionKey,
        public ?string $dimensionLabel,
        public string $scopeKey,
        public ?string $pageUrl,
        public array $metadata = [],
    ) {
    }
}
