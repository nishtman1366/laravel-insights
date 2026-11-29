<?php

namespace Nishtman\LaravelInsights\Providers\Clarity\Data;

use Nishtman\LaravelInsights\Models\SyncRun;

final readonly class ClarityCollectionResult
{
    public function __construct(
        public SyncRun $syncRun,
        public ?NormalizedClarityData $data,
        public ?ClarityPersistenceResult $persistence,
        public bool $skipped = false,
    ) {
    }
}
