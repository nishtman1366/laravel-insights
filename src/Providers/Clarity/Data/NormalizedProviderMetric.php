<?php

namespace Nishtman\LaravelInsights\Providers\Clarity\Data;

final readonly class NormalizedProviderMetric
{
    /**
     * @param array<string, mixed> $details
     */
    public function __construct(
        public string $metricKey,
        public int|float $value,
        public string $dimensionType,
        public string $dimensionKey,
        public string $providerMetricName,
        public string $providerMetricField,
        public array $details = [],
    ) {
    }
}
