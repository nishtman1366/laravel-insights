<?php

namespace Nishtman\LaravelInsights\Providers\Clarity\Data;

final readonly class ClarityPersistenceResult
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
