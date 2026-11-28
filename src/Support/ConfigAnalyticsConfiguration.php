<?php

namespace Nishtman\LaravelInsights\Support;

use Illuminate\Contracts\Config\Repository;
use Nishtman\LaravelInsights\Contracts\AnalyticsConfiguration;

final class ConfigAnalyticsConfiguration implements AnalyticsConfiguration
{
    public function __construct(
        private readonly Repository $config,
        private readonly string $configKey = 'laravel-insights',
    ) {
    }

    public function defaults(): array
    {
        return $this->arrayValue('defaults');
    }

    public function projects(): array
    {
        return $this->arrayValue('projects');
    }

    public function project(string $projectId): ?array
    {
        $project = $this->projects()[$projectId] ?? null;

        return is_array($project) ? $project : null;
    }

    public function providerInstances(string $projectId, string $provider): array
    {
        $project = $this->project($projectId);
        $instances = $project[$provider] ?? [];

        return is_array($instances) ? $instances : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function arrayValue(string $key): array
    {
        $value = $this->config->get($this->configKey.'.'.$key, []);

        return is_array($value) ? $value : [];
    }
}
