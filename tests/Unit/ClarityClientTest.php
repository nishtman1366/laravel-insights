<?php

namespace Nishtman\LaravelInsights\Tests\Unit;

use Illuminate\Config\Repository;
use Illuminate\Http\Client\Factory;
use Nishtman\LaravelInsights\Exceptions\ClarityAuthenticationException;
use Nishtman\LaravelInsights\Exceptions\ClarityAuthorizationException;
use Nishtman\LaravelInsights\Exceptions\ClarityNetworkException;
use Nishtman\LaravelInsights\Exceptions\ClarityRateLimitException;
use Nishtman\LaravelInsights\Exceptions\ClarityResponseException;
use Nishtman\LaravelInsights\Providers\Clarity\Http\ClarityClient;
use Nishtman\LaravelInsights\Providers\Clarity\Http\ClarityRequest;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

final class ClarityClientTest extends TestCase
{
    #[Test]
    public function it_sends_bearer_authentication_to_the_configured_endpoint(): void
    {
        $captured = null;
        $http = new Factory();
        $http->fake(function ($request) use (&$captured) {
            $captured = $request;

            return Factory::response([
                ['metricName' => 'Traffic', 'information' => [['totalSessionCount' => '12']]],
            ]);
        });

        $payload = $this->client($http)->projectLiveInsights(
            ['token' => 'test-token'],
            new ClarityRequest(2, ['OS']),
        );

        self::assertSame('https://clarity.test/export-data/api/v1/project-live-insights?numOfDays=2&dimension1=OS', $captured->url());
        self::assertSame(['Bearer test-token'], $captured->header('Authorization'));
        self::assertCount(1, $payload);
    }

    #[Test]
    public function it_maps_documented_http_errors_without_exposing_credentials(): void
    {
        foreach ([
            401 => ClarityAuthenticationException::class,
            403 => ClarityAuthorizationException::class,
            429 => ClarityRateLimitException::class,
        ] as $status => $exception) {
            $http = new Factory();
            $http->fake(fn () => Factory::response(['error' => 'secret-token'], $status));

            try {
                $this->client($http)->projectLiveInsights(
                    ['token' => 'secret-token'],
                    new ClarityRequest(),
                );
                self::fail('Expected Clarity exception was not thrown.');
            } catch (Throwable $thrown) {
                self::assertInstanceOf($exception, $thrown);
                self::assertStringNotContainsString('secret-token', $thrown->getMessage());
            }
        }
    }

    #[Test]
    public function it_rejects_invalid_json(): void
    {
        $http = new Factory();
        $http->fake(fn () => Factory::response('not-json', 200));

        $this->expectException(ClarityResponseException::class);

        $this->client($http)->projectLiveInsights(['token' => 'test-token'], new ClarityRequest());
    }

    #[Test]
    public function it_maps_connection_failures(): void
    {
        $http = new Factory();
        $http->fake(fn () => Factory::failedConnection('network unavailable'));

        $this->expectException(ClarityNetworkException::class);

        $this->client($http)->projectLiveInsights(['token' => 'test-token'], new ClarityRequest());
    }

    private function client(Factory $http): ClarityClient
    {
        return new ClarityClient($http, new Repository([
            'laravel-insights' => [
                'providers' => [
                    'clarity' => [
                        'host' => 'https://clarity.test',
                        'endpoints' => [
                            'project_live_insights' => '/export-data/api/v1/project-live-insights',
                        ],
                        'request' => [
                            'timeout' => 15,
                            'connect_timeout' => 5,
                        ],
                    ],
                ],
            ],
        ]));
    }
}
