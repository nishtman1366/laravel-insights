<?php

namespace Nishtman\LaravelInsights\Providers\PostHog;

use Illuminate\Contracts\Config\Repository;
use Nishtman\LaravelInsights\Contracts\AnalyticsConfiguration;
use Nishtman\LaravelInsights\Exceptions\PostHogConfigurationException;
use Nishtman\LaravelInsights\Exceptions\PostHogDisabledException;
use Nishtman\LaravelInsights\Exceptions\PostHogPersistenceException;
use Nishtman\LaravelInsights\Models\ProviderInstance;
use Nishtman\LaravelInsights\Models\Website;
use Throwable;

final class PostHogConnectionResolver
{
    public function __construct(
        private readonly AnalyticsConfiguration $configuration,
        private readonly Repository $config,
    ) {
    }

    public function resolve(string $websiteKey, string $instanceKey): PostHogConnection
    {
        $project = $this->configuration->project($websiteKey);

        if ($project === null) {
            throw new PostHogConfigurationException(
                sprintf('The configured analytics website does not exist: %s.', $websiteKey),
            );
        }

        if (($project['enabled'] ?? true) !== true) {
            throw new PostHogDisabledException(
                sprintf('The configured analytics website is disabled: %s.', $websiteKey),
            );
        }

        $instance = $this->configuration->providerInstances($websiteKey, 'posthog')[$instanceKey] ?? null;

        if (! is_array($instance)) {
            throw new PostHogConfigurationException(
                sprintf('The PostHog provider instance does not exist: %s.', $instanceKey),
            );
        }

        if (($instance['enabled'] ?? true) !== true) {
            throw new PostHogDisabledException(
                sprintf('The configured PostHog provider instance is disabled: %s.', $instanceKey),
            );
        }

        $defaults = $this->config->get('laravel-insights.providers.posthog', []);
        $resolvedConfiguration = $this->mergeConfiguration(
            is_array($defaults) ? $defaults : [],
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
                'provider' => 'posthog',
                'identifier' => $instanceKey,
            ]);
            $provider->fill([
                'enabled' => true,
                'external_identifier' => $resolvedConfiguration['project_id'] ?? null,
                'host' => $resolvedConfiguration['host'] ?? null,
            ]);
            $provider->save();
        } catch (Throwable $exception) {
            throw new PostHogPersistenceException(
                'The configured PostHog website and provider instance could not be resolved in storage.',
                previous: $exception,
            );
        }

        return new PostHogConnection($website, $provider, $resolvedConfiguration);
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
