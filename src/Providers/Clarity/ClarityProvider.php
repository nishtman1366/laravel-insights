<?php

namespace Nishtman\LaravelInsights\Providers\Clarity;

use Nishtman\LaravelInsights\Contracts\AnalyticsProvider;

final class ClarityProvider implements AnalyticsProvider
{
    public function key(): string
    {
        return 'clarity';
    }
}
