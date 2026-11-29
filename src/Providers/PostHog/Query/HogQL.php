<?php

namespace Nishtman\LaravelInsights\Providers\PostHog\Query;

final class HogQL
{
    private function __construct()
    {
    }

    /**
     * Encode a scalar as a HogQL string literal. Preset values are never
     * concatenated into a query without this escaping step.
     */
    public static function string(string $value): string
    {
        return "'".str_replace(
            ['\\', "'"],
            ['\\\\', "\\'"],
            $value,
        )."'";
    }
}
