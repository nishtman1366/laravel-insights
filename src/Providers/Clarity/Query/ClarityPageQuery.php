<?php

namespace Nishtman\LaravelInsights\Providers\Clarity\Query;

final class ClarityPageQuery extends ClarityMetricQuery
{
    public function __construct(int|string $providerInstanceId)
    {
        parent::__construct($providerInstanceId);

        $this->query->whereNotNull('page_id');
    }
}
