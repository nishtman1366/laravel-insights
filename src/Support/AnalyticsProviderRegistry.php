<?php

namespace Nishtman\LaravelInsights\Support;

use Nishtman\LaravelInsights\Contracts\AnalyticsProvider;

final class AnalyticsProviderRegistry
{
    /**
     * @var array<string, AnalyticsProvider>
     */
    private array $providers = [];

    /**
     * @param iterable<AnalyticsProvider> $providers
     */
    public function __construct(iterable $providers = [])
    {
        foreach ($providers as $provider) {
            $this->providers[$provider->key()] = $provider;
        }
    }

    public function get(string $key): ?AnalyticsProvider
    {
        return $this->providers[$key] ?? null;
    }

    public function has(string $key): bool
    {
        return isset($this->providers[$key]);
    }

    /**
     * @return array<string, AnalyticsProvider>
     */
    public function all(): array
    {
        return $this->providers;
    }
}
