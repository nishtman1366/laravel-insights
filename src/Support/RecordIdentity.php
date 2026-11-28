<?php

namespace Nishtman\LaravelInsights\Support;

use DateTimeInterface;

final class RecordIdentity
{
    public function hash(
        string $metricKey,
        string $dimensionType,
        string $dimensionKey,
        string $scopeKey,
        string $granularity,
        DateTimeInterface $periodStart,
        DateTimeInterface $periodEnd,
        ?int $observationWindowDays = null,
    ): string {
        return hash('sha256', implode("\0", [
            $metricKey,
            $dimensionType,
            $dimensionKey,
            $scopeKey,
            $granularity,
            $periodStart->format('Y-m-d H:i:sP'),
            $periodEnd->format('Y-m-d H:i:sP'),
            $observationWindowDays === null ? '' : (string) $observationWindowDays,
        ]));
    }
}
