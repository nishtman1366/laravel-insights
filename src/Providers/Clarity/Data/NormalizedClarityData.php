<?php

namespace Nishtman\LaravelInsights\Providers\Clarity\Data;

use DateTimeImmutable;

final readonly class NormalizedClarityData
{
    /**
     * @param list<NormalizedMetric> $metrics
     * @param list<NormalizedProviderMetric> $providerMetrics
     */
    public function __construct(
        public array $metrics,
        public array $providerMetrics,
        public int $observationWindowDays,
        public DateTimeImmutable $periodStart,
        public DateTimeImmutable $periodEnd,
        public DateTimeImmutable $collectedAt,
        public int $rowCount,
    ) {
    }
}
