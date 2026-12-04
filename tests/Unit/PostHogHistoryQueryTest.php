<?php

namespace Nishtman\LaravelInsights\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Nishtman\LaravelInsights\Models\ProviderInstance;
use Nishtman\LaravelInsights\Models\Website;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogConnection;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogHistoryQuery;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PostHogHistoryQueryTest extends TestCase
{
    #[Test]
    public function it_generates_a_half_open_utc_three_hour_query(): void
    {
        $request = (new PostHogHistoryQuery())->request(
            $this->connection(),
            new DateTimeImmutable('2026-12-03 09:00:00', new DateTimeZone('Asia/Tehran')),
            new DateTimeImmutable('2026-12-03 12:00:00', new DateTimeZone('Asia/Tehran')),
        );

        self::assertSame('laravel-insights.history.3h', $request->name);
        self::assertStringContainsString("properties.\$host = 'example.test'", $request->query);
        self::assertStringContainsString("timestamp >= toDateTime('2026-12-03 05:30:00', 'UTC')", $request->query);
        self::assertStringContainsString("timestamp < toDateTime('2026-12-03 08:30:00', 'UTC')", $request->query);
        self::assertStringContainsString('count(DISTINCT person_id)', $request->query);
        self::assertStringContainsString('count(DISTINCT properties.$session_id)', $request->query);
    }

    private function connection(): PostHogConnection
    {
        return new PostHogConnection(
            website: new Website(['key' => 'website_1']),
            providerInstance: new ProviderInstance(['identifier' => 'main']),
            configuration: ['website_host' => 'example.test'],
            instanceKey: 'main',
        );
    }
}
