<?php

namespace Nishtman\LaravelInsights\Providers\PostHog\Data;

final readonly class PostHogPersistenceResult
{
    public function __construct(
        public int $recordsCreated,
        public int $recordsUpdated,
        public int $providerRecordsCreated,
        public int $providerRecordsUpdated,
    ) {
    }

    public function processedRecords(): int
    {
        return $this->recordsCreated
            + $this->recordsUpdated
            + $this->providerRecordsCreated
            + $this->providerRecordsUpdated;
    }
}
