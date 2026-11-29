<?php

namespace Nishtman\LaravelInsights\Providers\Clarity\Data;

final readonly class NormalizedMetric
{
    /**
     * @param array<string, mixed> $providerDetails
     */
    public function __construct(
        public string $metricKey,
        public int|float $value,
        public string $dimensionType,
        public string $dimensionKey,
        public ?string $dimensionLabel,
        public string $scopeKey,
        public ?string $pageUrl,
        public ?string $pageTitle,
        public string $providerMetricName,
        public string $providerMetricField,
        public array $providerDetails = [],
    ) {
    }
}
