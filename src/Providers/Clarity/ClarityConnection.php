<?php

namespace Nishtman\LaravelInsights\Providers\Clarity;

use Nishtman\LaravelInsights\Models\ProviderInstance;
use Nishtman\LaravelInsights\Models\Website;

final readonly class ClarityConnection
{
    /**
     * @param array<string, mixed> $configuration
     */
    public function __construct(
        public Website $website,
        public ProviderInstance $providerInstance,
        public array $configuration,
    ) {
    }
}
