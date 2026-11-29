<?php

namespace Nishtman\LaravelInsights\Tests\Unit;

use Nishtman\LaravelInsights\Exceptions\PostHogInvalidRequestException;
use Nishtman\LaravelInsights\Providers\PostHog\Http\PostHogRequest;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PostHogRequestTest extends TestCase
{
    #[Test]
    public function it_builds_the_documented_hogql_query_payload(): void
    {
        $request = new PostHogRequest('SELECT event, count() AS event_count FROM events', 'events');

        self::assertSame([
            'query' => [
                'kind' => 'HogQLQuery',
                'query' => 'SELECT event, count() AS event_count FROM events',
                'name' => 'events',
            ],
        ], $request->payload());
    }

    #[Test]
    public function it_rejects_an_empty_query(): void
    {
        $this->expectException(PostHogInvalidRequestException::class);

        new PostHogRequest(' ');
    }
}
