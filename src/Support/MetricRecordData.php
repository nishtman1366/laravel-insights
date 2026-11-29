<?php

namespace Nishtman\LaravelInsights\Support;

final readonly class MetricRecordData
{
    public function __construct(
        public string $metricKey,
        public int|float $value,
        public string $dimensionType,
        public string $dimensionKey,
        public ?string $dimensionLabel,
        public string $scopeKey,
        public ?string $pageUrl = null,
        public ?string $pageTitle = null,
        public ?string $unit = null,
    ) {
    }
}
