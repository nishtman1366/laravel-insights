<?php

namespace Nishtman\LaravelInsights\Providers\Clarity\Query;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Nishtman\LaravelInsights\Exceptions\ClarityInvalidRequestException;
use Nishtman\LaravelInsights\Models\ClarityMetric;

final class ClarityProviderMetricQuery
{
    private Builder $query;

    public function __construct(int|string $providerInstanceId)
    {
        $this->query = ClarityMetric::query()
            ->where('provider_instance_id', $providerInstanceId);
    }

    public function dateRange(DateTimeInterface $from, DateTimeInterface $to): self
    {
        if ($from > $to) {
            throw new ClarityInvalidRequestException('The Clarity date range start must not be after its end.');
        }

        $this->query
            ->where('period_start', '>=', $from)
            ->where('period_end', '<=', $to);

        return $this;
    }

    public function whereDimension(string $type, string $key): self
    {
        if (trim($type) === '' || trim($key) === '') {
            throw new ClarityInvalidRequestException('Clarity dimension filters require a type and key.');
        }

        $this->query
            ->where('dimension_type', $type)
            ->where('dimension_key', $key);

        return $this;
    }

    public function sortBy(string $metricKey, string $direction = 'asc'): self
    {
        $direction = strtolower($direction);

        if (! in_array($direction, ['asc', 'desc'], true)) {
            throw new ClarityInvalidRequestException('Clarity sort direction must be asc or desc.');
        }

        if (trim($metricKey) === '') {
            throw new ClarityInvalidRequestException('A Clarity provider metric key is required.');
        }

        $this->query->where('metric_key', $metricKey)->orderBy('metric_value', $direction);

        return $this;
    }

    public function limit(int $limit): self
    {
        if ($limit < 1) {
            throw new ClarityInvalidRequestException('Clarity query limits must be greater than zero.');
        }

        $this->query->limit($limit);

        return $this;
    }

    /**
     * @return Collection<int, ClarityMetric>
     */
    public function get(): Collection
    {
        return $this->query->with('providerInstance')->get();
    }

    public function first(): ?ClarityMetric
    {
        return $this->query->with('providerInstance')->first();
    }
}
