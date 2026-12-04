<?php

namespace Nishtman\LaravelInsights\Providers\PostHog\Data;

use DateTimeImmutable;

final readonly class UniqueVisitorAggregationResult
{
    public function __construct(
        public string $websiteKey,
        public string $instanceKey,
        public DateTimeImmutable $periodStart,
        public DateTimeImmutable $periodEnd,
        public string $timezone,
        public int|float|null $value,
        public bool $available,
        public bool $queried,
        public bool $refreshed,
        public string $status,
    ) {
    }
}
