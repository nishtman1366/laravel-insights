<?php

namespace Nishtman\LaravelInsights\Support;

final readonly class MetricRecordPersistenceResult
{
    public function __construct(
        public int $recordsCreated,
        public int $recordsUpdated,
    ) {
    }
}
