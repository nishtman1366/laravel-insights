<?php

namespace Nishtman\LaravelInsights\Providers\Clarity;

use Nishtman\LaravelInsights\Providers\Clarity\Data\ClarityCollectionResult;
use Nishtman\LaravelInsights\Providers\Clarity\Query\ClarityMetricQuery;
use Nishtman\LaravelInsights\Providers\Clarity\Query\ClarityPageQuery;
use Nishtman\LaravelInsights\Providers\Clarity\Query\ClarityProviderMetricQuery;
use Nishtman\LaravelInsights\Providers\Clarity\Http\ClarityRequest;

final class ClarityAnalytics
{
    public function __construct(
        private readonly ClarityConnection $connection,
        private readonly ClarityCollector $collector,
        private readonly string $websiteKey,
        private readonly string $instanceKey,
    ) {
    }

    public function metrics(): ClarityMetricQuery
    {
        return new ClarityMetricQuery($this->connection->providerInstance->getKey());
    }

    public function pages(): ClarityPageQuery
    {
        return new ClarityPageQuery($this->connection->providerInstance->getKey());
    }

    public function behavioral(): ClarityProviderMetricQuery
    {
        return new ClarityProviderMetricQuery($this->connection->providerInstance->getKey());
    }

    public function providerMetrics(): ClarityProviderMetricQuery
    {
        return $this->behavioral();
    }

    public function collect(ClarityRequest|int $request = 1, array $dimensions = []): ClarityCollectionResult
    {
        $request = $request instanceof ClarityRequest
            ? $request
            : new ClarityRequest($request, $dimensions);

        return $this->collector->collect($this->websiteKey, $this->instanceKey, $request);
    }

    public function websiteKey(): string
    {
        return $this->websiteKey;
    }

    public function instanceKey(): string
    {
        return $this->instanceKey;
    }
}
