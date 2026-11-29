<?php

namespace Nishtman\LaravelInsights\Providers\PostHog;

use Nishtman\LaravelInsights\Models\ProviderInstance;
use Nishtman\LaravelInsights\Models\Website;

final readonly class PostHogConnection
{
    /**
     * @param array<string, mixed> $configuration
     */
    public function __construct(
        public Website $website,
        public ProviderInstance $providerInstance,
        public array $configuration,
        public string $instanceKey,
    ) {
    }
}
