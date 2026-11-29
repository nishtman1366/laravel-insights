<?php

namespace Nishtman\LaravelInsights\Tests\Unit;

use Illuminate\Config\Repository;
use Illuminate\Http\Client\Factory;
use Nishtman\LaravelInsights\Exceptions\PostHogAuthenticationException;
use Nishtman\LaravelInsights\Exceptions\PostHogAuthorizationException;
use Nishtman\LaravelInsights\Exceptions\PostHogNetworkException;
use Nishtman\LaravelInsights\Exceptions\PostHogRateLimitException;
use Nishtman\LaravelInsights\Exceptions\PostHogResponseException;
use Nishtman\LaravelInsights\Providers\PostHog\Http\PostHogClient;
use Nishtman\LaravelInsights\Providers\PostHog\Http\PostHogRequest;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

final class PostHogClientTest extends TestCase
{
    #[Test]
    public function it_sends_bearer_auth_to_the_project_query_endpoint(): void
    {
        $captured = null;
        $http = new Factory();
        $http->fake(function ($request) use (&$captured) {
            $captured = $request;

            return Factory::response([
                'columns' => ['event', 'event_count'],
                'results' => [['signup', 4]],
            ]);
        });

        $payload = $this->client($http)->query(
            ['project_id' => '123', 'token' => 'private-token'],
            new PostHogRequest('SELECT event, count() AS event_count FROM events'),
        );

        self::assertSame('https://eu.posthog.com/api/projects/123/query', $captured->url());
        self::assertSame(['Bearer private-token'], $captured->header('Authorization'));
        self::assertSame('application/json', $captured->header('Content-Type')[0]);
        self::assertSame('HogQLQuery', $captured->data()['query']['kind']);
        self::assertSame('signup', $payload['results'][0][0]);
    }

    #[Test]
    public function it_maps_documented_http_errors_without_exposing_credentials(): void
    {
        foreach ([
            401 => PostHogAuthenticationException::class,
            403 => PostHogAuthorizationException::class,
            429 => PostHogRateLimitException::class,
        ] as $status => $exception) {
            $http = new Factory();
            $http->fake(fn () => Factory::response(['error' => 'private-token'], $status));

            try {
                $this->client($http)->query(
                    ['project_id' => '123', 'token' => 'private-token'],
                    new PostHogRequest('SELECT 1'),
                );
                self::fail('Expected PostHog exception was not thrown.');
            } catch (Throwable $thrown) {
                self::assertInstanceOf($exception, $thrown);
                self::assertStringNotContainsString('private-token', $thrown->getMessage());
            }
        }
    }

    #[Test]
    public function it_rejects_invalid_json(): void
    {
        $http = new Factory();
        $http->fake(fn () => Factory::response('not-json', 200));
        $this->expectException(PostHogResponseException::class);
        $this->client($http)->query(
            ['project_id' => '123', 'token' => 'private-token'],
            new PostHogRequest('SELECT 1'),
        );
    }

    #[Test]
    public function it_maps_network_failures(): void
    {
        $http = new Factory();
        $http->fake(fn () => Factory::failedConnection('network unavailable'));

        try {
            $this->client($http)->query(
                ['project_id' => '123', 'token' => 'private-token'],
                new PostHogRequest('SELECT 1'),
            );
            self::fail('Expected PostHog network exception was not thrown.');
        } catch (PostHogNetworkException) {
            self::assertTrue(true);
        }
    }

    private function client(Factory $http): PostHogClient
    {
        return new PostHogClient($http, new Repository([
            'laravel-insights' => [
                'providers' => [
                    'posthog' => [
                        'host' => 'https://eu.posthog.com',
                        'endpoints' => ['query' => '/api/projects/{project_id}/query'],
                        'request' => ['timeout' => 15, 'connect_timeout' => 5],
                    ],
                ],
            ],
        ]));
    }
}
