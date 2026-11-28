<?php

namespace Nishtman\LaravelInsights\Contracts;

interface AnalyticsConfiguration
{
    /**
     * @return array<string, mixed>
     */
    public function defaults(): array;

    /**
     * @return array<string, array<string, mixed>>
     */
    public function projects(): array;

    /**
     * @return array<string, mixed>|null
     */
    public function project(string $projectId): ?array;

    /**
     * @return array<string, array<string, mixed>>
     */
    public function providerInstances(string $projectId, string $provider): array;
}
