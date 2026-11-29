<?php

namespace Nishtman\LaravelInsights\Providers\PostHog\Data;

use Nishtman\LaravelInsights\Models\SyncRun;

final readonly class PostHogCollectionResult
{
    public function __construct(
        public SyncRun $syncRun,
        public ?NormalizedPostHogData $data,
        public ?PostHogPersistenceResult $persistence,
        public bool $skipped = false,
    ) {
    }
}
