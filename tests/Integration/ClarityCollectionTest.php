<?php

namespace Nishtman\LaravelInsights\Tests\Integration;

use Illuminate\Config\Repository;
use Illuminate\Database\DatabaseServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Facade;
use Nishtman\LaravelInsights\Models\ClarityMetric;
use Nishtman\LaravelInsights\Models\MetricRecord;
use Nishtman\LaravelInsights\Models\ProviderInstance;
use Nishtman\LaravelInsights\Models\SyncRun;
use Nishtman\LaravelInsights\Exceptions\ClarityRateLimitException;
use Nishtman\LaravelInsights\Providers\Clarity\ClarityCollector;
use Nishtman\LaravelInsights\Providers\Clarity\ClarityConnectionResolver;
use Nishtman\LaravelInsights\Providers\Clarity\Data\ClarityPersistence;
use Nishtman\LaravelInsights\Providers\Clarity\Data\ClarityResponseNormalizer;
use Nishtman\LaravelInsights\Providers\Clarity\Http\ClarityClient;
use Nishtman\LaravelInsights\Providers\Clarity\Http\ClarityRequest;
use Nishtman\LaravelInsights\Support\ConfigAnalyticsConfiguration;
use Nishtman\LaravelInsights\Support\RecordIdentity;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ClarityCollectionTest extends TestCase
{
    private Application $app;

    private Factory $http;

    #[Before]
    public function setUpIntegration(): void
    {
        $this->app = new Application(dirname(__DIR__, 4));
        $config = new Repository();
        $config->set('database.default', 'testing');
        $config->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        $config->set('laravel-insights.providers.clarity', [
            'host' => 'https://clarity.test',
            'endpoints' => ['project_live_insights' => '/export-data/api/v1/project-live-insights'],
            'request' => ['timeout' => 15, 'connect_timeout' => 5],
        ]);
        $config->set('laravel-insights.projects', [
            'site_a' => [
                'enabled' => true,
                'url' => 'https://site-a.test',
                'clarity' => [
                    'main' => ['enabled' => true, 'token' => 'token-a'],
                    'backup' => ['enabled' => true, 'token' => 'token-b'],
                ],
            ],
        ]);
        $this->app->instance('config', $config);
        $this->app->register(DatabaseServiceProvider::class);
        Facade::setFacadeApplication($this->app);

        $database = $this->app->make('db');
        Model::setConnectionResolver($database);

        $migrationFiles = glob(dirname(__DIR__, 2).'/database/migrations/*.php');
        sort($migrationFiles);
        foreach ($migrationFiles as $migrationFile) {
            require $migrationFile;
        }
        foreach ($migrationFiles as $migrationFile) {
            $migration = require $migrationFile;
            $migration->up();
        }

        $this->http = new Factory();
        $this->http->fake(fn () => Factory::response([
            [
                'metricName' => 'Traffic',
                'information' => [[
                    'totalSessionCount' => '12',
                    'URL' => 'https://site-a.test/home?utm_source=test',
                    'Page Title' => 'Home',
                ]],
            ],
            [
                'metricName' => 'Rage Click Count',
                'information' => [['Rage Click Count' => '2', 'URL' => 'https://site-a.test/home']],
            ],
        ]));
    }

    #[Test]
    public function it_persists_common_and_clarity_specific_data_per_provider_instance(): void
    {
        $collector = $this->collector();
        $request = new ClarityRequest(2, ['URL']);

        $main = $collector->collect('site_a', 'main', $request);
        $backup = $collector->collect('site_a', 'backup', $request);

        self::assertSame('completed', $main->syncRun->status);
        self::assertSame('completed', $backup->syncRun->status);
        self::assertSame(2, MetricRecord::query()->count());
        self::assertSame(2, ClarityMetric::query()->count());
        self::assertSame(2, ProviderInstance::query()->count());
        self::assertSame(2, SyncRun::query()->where('status', 'completed')->count());
    }

    #[Test]
    public function it_skips_the_same_completed_request_and_does_not_duplicate_records(): void
    {
        $collector = $this->collector();
        $request = new ClarityRequest(1, ['URL']);

        $first = $collector->collect('site_a', 'main', $request);
        $second = $collector->collect('site_a', 'main', $request);

        self::assertFalse($first->skipped);
        self::assertTrue($second->skipped);
        self::assertSame(1, SyncRun::query()->count());
        self::assertSame(1, MetricRecord::query()->count());
        self::assertSame(1, ClarityMetric::query()->count());
    }

    #[Test]
    public function it_records_and_blocks_requests_after_the_daily_limit(): void
    {
        $collector = $this->collector();
        $collector->collect('site_a', 'main', new ClarityRequest(1, ['URL']));
        $providerId = ProviderInstance::query()->where('identifier', 'main')->value('id');
        $startedAt = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));

        for ($index = 0; $index < 9; $index++) {
            SyncRun::query()->create([
                'provider_instance_id' => $providerId,
                'status' => 'failed',
                'started_at' => $startedAt,
                'api_requests' => 1,
            ]);
        }

        try {
            $collector->collect('site_a', 'main', new ClarityRequest(2, ['OS']));
            self::fail('Expected Clarity rate-limit exception was not thrown.');
        } catch (ClarityRateLimitException $exception) {
            self::assertStringContainsString('daily request limit', $exception->getMessage());
        }

        self::assertSame('rate_limited', SyncRun::query()->latest('id')->value('status'));
    }

    #[Test]
    public function it_persists_long_case_variant_dimension_values_without_truncation(): void
    {
        $longUrl = 'https://site-a.test/'.str_repeat('%D9%85%D8%AD%D8%B5%D9%88%D9%84-', 35);
        $this->http = new Factory();
        $this->http->fake(fn () => Factory::response([
            [
                'metricName' => 'Traffic',
                'information' => [[
                    'Url' => $longUrl,
                    'totalSessionCount' => '8',
                ]],
            ],
        ]));

        $collector = $this->collector();
        $first = $collector->collect('site_a', 'main', new ClarityRequest(1, ['URL']));
        $second = $collector->collect('site_a', 'main', new ClarityRequest(1, ['URL']));
        $record = MetricRecord::query()->firstOrFail();

        self::assertFalse($first->skipped);
        self::assertTrue($second->skipped);
        self::assertGreaterThan(191, strlen($record->dimension_key));
        self::assertSame(1, MetricRecord::query()->count());
        self::assertSame(1, SyncRun::query()->where('status', 'completed')->count());
    }

    private function collector(): ClarityCollector
    {
        $config = $this->app->make('config');
        $analyticsConfiguration = new ConfigAnalyticsConfiguration($config);
        $resolver = new ClarityConnectionResolver($analyticsConfiguration, $config);
        $client = new ClarityClient($this->http, $config);
        $normalizer = new ClarityResponseNormalizer();
        $persistence = new ClarityPersistence(
            $this->app->make('db'),
            new RecordIdentity(),
        );

        return new ClarityCollector($resolver, $client, $normalizer, $persistence);
    }
}
