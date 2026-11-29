<?php

namespace Nishtman\LaravelInsights\Providers\PostHog\Data;

use DateTimeImmutable;

final readonly class NormalizedPostHogData
{
    /**
     * @param list<NormalizedPostHogMetric> $metrics
     */
    public function __construct(
        public array $metrics,
        public DateTimeImmutable $periodStart,
        public DateTimeImmutable $periodEnd,
        public DateTimeImmutable $collectedAt,
        public int $rowCount,
    ) {
    }
}
