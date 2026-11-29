<?php

namespace Nishtman\LaravelInsights\Providers\Clarity;

use Illuminate\Contracts\Config\Repository;
use Nishtman\LaravelInsights\Contracts\AnalyticsConfiguration;
use Nishtman\LaravelInsights\Exceptions\ClarityConfigurationException;
use Nishtman\LaravelInsights\Exceptions\ClarityDisabledException;
use Nishtman\LaravelInsights\Exceptions\ClarityPersistenceException;
use Nishtman\LaravelInsights\Models\ProviderInstance;
use Nishtman\LaravelInsights\Models\Website;
use Throwable;

final class ClarityConnectionResolver
{
    public function __construct(
        private readonly AnalyticsConfiguration $configuration,
        private readonly Repository $config,
    ) {
    }

    public function resolve(string $websiteKey, string $instanceKey): ClarityConnection
    {
        $project = $this->configuration->project($websiteKey);

        if ($project === null) {
            throw new ClarityConfigurationException(
                sprintf('The configured analytics website does not exist: %s.', $websiteKey),
            );
        }

        if (($project['enabled'] ?? true) !== true) {
            throw new ClarityDisabledException(
                sprintf('The configured analytics website is disabled: %s.', $websiteKey),
            );
        }

        $instances = $this->configuration->providerInstances($websiteKey, 'clarity');
        $instance = $instances[$instanceKey] ?? null;

        if (! is_array($instance)) {
            throw new ClarityConfigurationException(
                sprintf('The Clarity provider instance does not exist: %s.', $instanceKey),
            );
        }

        if (($instance['enabled'] ?? true) !== true) {
            throw new ClarityDisabledException(
                sprintf('The configured Clarity provider instance is disabled: %s.', $instanceKey),
            );
        }

        $providerDefaults = $this->config->get('laravel-insights.providers.clarity', []);
        $resolvedConfiguration = $this->mergeConfiguration(
            is_array($providerDefaults) ? $providerDefaults : [],
            $instance,
        );

        try {
            $website = Website::query()->firstOrNew(['key' => $websiteKey]);
            $website->fill([
                'name' => $project['name'] ?? $websiteKey,
                'url' => is_string($project['url'] ?? null) ? $project['url'] : null,
                'timezone' => $project['timezone'] ?? $this->configuration->defaults()['timezone'] ?? 'UTC',
                'enabled' => true,
            ]);
            $website->save();

            $provider = ProviderInstance::query()->firstOrNew([
                'website_id' => $website->getKey(),
                'provider' => 'clarity',
                'identifier' => $instanceKey,
            ]);
            $provider->fill([
                'enabled' => true,
                'host' => $resolvedConfiguration['host'] ?? null,
            ]);
            $provider->save();
        } catch (Throwable $exception) {
            throw new ClarityPersistenceException(
                'The configured Clarity website and provider instance could not be resolved in storage.',
                previous: $exception,
            );
        }

        return new ClarityConnection($website, $provider, $resolvedConfiguration);
    }

    /**
     * @param array<string, mixed> $defaults
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function mergeConfiguration(array $defaults, array $overrides): array
    {
        foreach ($overrides as $key => $value) {
            if ($value === null) {
                continue;
            }

            if (is_array($value) && is_array($defaults[$key] ?? null)) {
                $defaults[$key] = $this->mergeConfiguration($defaults[$key], $value);
            } else {
                $defaults[$key] = $value;
            }
        }

        return $defaults;
    }
}
