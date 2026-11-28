<?php

namespace Nishtman\LaravelInsights\Providers\PostHog;

use Nishtman\LaravelInsights\Contracts\AnalyticsProvider;

final class PostHogProvider implements AnalyticsProvider
{
    public function key(): string
    {
        return 'posthog';
    }
}
