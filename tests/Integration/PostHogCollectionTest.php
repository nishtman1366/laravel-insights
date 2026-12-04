<?php

namespace Nishtman\LaravelInsights\Tests\Integration;

use Illuminate\Config\Repository;
use Illuminate\Database\DatabaseServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Http\Client\Factory;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Facade;
use Nishtman\LaravelInsights\Models\MetricRecord;
use Nishtman\LaravelInsights\Models\PostHogMetric;
use Nishtman\LaravelInsights\Models\ProviderInstance;
use Nishtman\LaravelInsights\Models\SyncRun;
use Nishtman\LaravelInsights\Exceptions\PostHogAuthenticationException;
use Nishtman\LaravelInsights\Exceptions\PostHogRateLimitException;
use Nishtman\LaravelInsights\Providers\PostHog\Data\PostHogPersistence;
use Nishtman\LaravelInsights\Providers\PostHog\Data\PostHogResponseNormalizer;
use Nishtman\LaravelInsights\Providers\PostHog\Http\PostHogClient;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogCollector;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogConnectionResolver;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogAnalytics;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogPresetCatalog;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogHistoryQuery;
use Nishtman\LaravelInsights\Support\ConfigAnalyticsConfiguration;
use Nishtman\LaravelInsights\Support\MetricRecordWriter;
use Nishtman\LaravelInsights\Support\RecordIdentity;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PostHogCollectionTest extends TestCase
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
        $config->set('laravel-insights.providers.posthog', [
            'host' => 'https://eu.posthog.com',
            'endpoints' => ['query' => '/api/projects/{project_id}/query'],
            'request' => ['timeout' => 15, 'connect_timeout' => 5],
            'collection' => ['period_days' => 1, 'max_rows' => 1000],
            'query' => [
                'name' => 'events',
                'sql' => 'SELECT event, properties.$current_url AS current_url, count() AS event_count FROM events LIMIT 1000',
            ],
        ]);
        $config->set('laravel-insights.projects', [
            'site_a' => [
                'enabled' => true,
                'url' => 'https://site-a.test',
                'posthog' => [
                    'main' => ['enabled' => true, 'project_id' => '123', 'token' => 'token-a'],
                    'backup' => ['enabled' => true, 'project_id' => '456', 'token' => 'token-b'],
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
            $migration = require $migrationFile;
            $migration->up();
        }

        $this->http = new Factory();
        $this->http->fake(fn () => Factory::response([
            'columns' => ['event', 'current_url', 'event_count'],
            'results' => [
                ['$pageview', 'https://site-a.test/home', '12'],
                ['signup', null, 3],
            ],
        ]));
    }

    #[Test]
    public function it_collects_and_persists_posthog_data_for_each_project_instance(): void
    {
        $collector = $this->collector();

        $main = $collector->collect('site_a', 'main');
        $backup = $collector->collect('site_a', 'backup');

        self::assertSame('completed', $main->syncRun->status);
        self::assertSame('completed', $backup->syncRun->status);
        self::assertSame(6, MetricRecord::query()->count());
        self::assertSame(6, PostHogMetric::query()->count());
        self::assertSame(2, ProviderInstance::query()->count());
        self::assertSame(2, SyncRun::query()->where('status', 'completed')->count());
        self::assertSame(['123', '456'], ProviderInstance::query()->orderBy('id')->pluck('external_identifier')->all());
    }

    #[Test]
    public function it_skips_the_same_query_for_the_provider_on_the_same_day(): void
    {
        $collector = $this->collector();

        $first = $collector->collect('site_a', 'main');
        $second = $collector->collect('site_a', 'main');

        self::assertFalse($first->skipped);
        self::assertTrue($second->skipped);
        self::assertSame(1, SyncRun::query()->count());
        self::assertSame(3, MetricRecord::query()->count());
        self::assertSame(3, PostHogMetric::query()->count());
    }

    #[Test]
    public function it_marks_a_failed_query_without_treating_it_as_an_empty_success(): void
    {
        $this->http = new Factory();
        $this->http->fake(fn () => Factory::response(['error' => 'rejected'], 401));

        try {
            $this->collector()->collect('site_a', 'main');
            self::fail('Expected PostHog authentication exception was not thrown.');
        } catch (PostHogAuthenticationException $exception) {
            self::assertStringNotContainsString('token-a', $exception->getMessage());
        }

        self::assertSame('failed', SyncRun::query()->value('status'));
        self::assertSame(0, MetricRecord::query()->count());
        self::assertSame(0, PostHogMetric::query()->count());
    }

    #[Test]
    public function it_marks_rate_limited_queries_explicitly(): void
    {
        $this->http = new Factory();
        $this->http->fake(fn () => Factory::response(['error' => 'limited'], 429));

        try {
            $this->collector()->collect('site_a', 'main');
            self::fail('Expected PostHog rate-limit exception was not thrown.');
        } catch (PostHogRateLimitException) {
            self::assertSame('rate_limited', SyncRun::query()->value('status'));
        }
    }

    #[Test]
    public function it_executes_a_preset_through_the_existing_collection_pipeline(): void
    {
        $captured = null;
        $this->http = new Factory();
        $this->http->fake(function ($request) use (&$captured) {
            $captured = $request;

            return Factory::response([
                'columns' => ['total_pageviews', 'unique_visitors', 'total_sessions', 'pages_per_session'],
                'results' => [['12', '8', '6', '2.0']],
            ]);
        });

        $config = $this->app->make('config');
        $analyticsConfiguration = new ConfigAnalyticsConfiguration($config);
        $resolver = new PostHogConnectionResolver($analyticsConfiguration, $config);
        $connection = $resolver->resolve('site_a', 'main');
        $analytics = new PostHogAnalytics(
            connection: $connection,
            collector: $this->collector(),
            presetCatalog: new PostHogPresetCatalog(),
            websiteKey: 'site_a',
            instanceKey: 'main',
        );

        $result = $analytics->preset('overall_traffic')->collect();

        self::assertSame(
            'https://eu.posthog.com/api/projects/123/query',
            $captured->url(),
        );
        self::assertStringContainsString("properties.\$host = 'site-a.test'", $captured->data()['query']['query']);
        self::assertSame('overall_traffic', $result->preset->id);
        self::assertSame([
            'total_pageviews' => 12,
            'unique_visitors' => 8,
            'total_sessions' => 6,
            'pages_per_session' => 2.0,
        ], $result->rows()[0]);
        self::assertSame('completed', $result->collection->syncRun->status);
        $metadata = json_decode((string) $result->collection->syncRun->request_dimensions, true);
        self::assertSame(1, $metadata['result_rows']);
        self::assertSame(4, $metadata['normalized_metrics']);
        self::assertFalse($metadata['empty_result']);
        self::assertSame(4, MetricRecord::query()->count());
    }

    #[Test]
    public function it_persists_a_history_interval_and_updates_it_on_repeat(): void
    {
        $this->http = new Factory();
        $this->http->fake(fn () => Factory::response([
            'columns' => ['total_pageviews', 'unique_visitors', 'total_sessions', 'pages_per_session'],
            'results' => [['12', '8', '6', '2.0']],
        ]));

        $config = $this->app->make('config');
        $analyticsConfiguration = new ConfigAnalyticsConfiguration($config);
        $connection = (new PostHogConnectionResolver($analyticsConfiguration, $config))
            ->resolve('site_a', 'main');
        $start = new DateTimeImmutable('2026-12-03 09:00:00', new DateTimeZone('UTC'));
        $end = new DateTimeImmutable('2026-12-03 12:00:00', new DateTimeZone('UTC'));
        $request = (new PostHogHistoryQuery())->request($connection, $start, $end);
        $collector = $this->collector();

        $first = $collector->collectWindow('site_a', 'main', $request, $start, $end);
        $second = $collector->collectWindow('site_a', 'main', $request, $start, $end);

        self::assertFalse($first->skipped);
        self::assertFalse($second->skipped);
        self::assertSame(4, MetricRecord::query()->count());
        self::assertSame(4, PostHogMetric::query()->count());
        self::assertSame(4, MetricRecord::query()->where('granularity', '3h')->count());
        self::assertSame('2026-12-03 09:00:00', MetricRecord::query()->min('period_start'));
        self::assertSame('2026-12-03 12:00:00', MetricRecord::query()->max('period_end'));
        self::assertSame(4, $second->persistence?->recordsUpdated);
    }

    #[Test]
    public function it_reuses_a_historical_unique_visitor_aggregate_without_querying_again(): void
    {
        $calls = 0;
        $this->http = new Factory();
        $this->http->fake(function () use (&$calls) {
            $calls++;

            return Factory::response([
                'columns' => ['unique_visitors'],
                'results' => [['7']],
            ]);
        });

        $config = $this->app->make('config');
        $analyticsConfiguration = new ConfigAnalyticsConfiguration($config);
        $connection = (new PostHogConnectionResolver($analyticsConfiguration, $config))
            ->resolve('site_a', 'main');
        $analytics = new PostHogAnalytics(
            connection: $connection,
            collector: $this->collector(),
            presetCatalog: new PostHogPresetCatalog(),
            websiteKey: 'site_a',
            instanceKey: 'main',
        );
        $start = new DateTimeImmutable('2026-11-01 00:00:00', new DateTimeZone('UTC'));
        $end = new DateTimeImmutable('2026-11-02 00:00:00', new DateTimeZone('UTC'));

        $first = $analytics->aggregateUniqueVisitors($start, $end);
        $second = $analytics->aggregateUniqueVisitors($start, $end);

        self::assertTrue($first->available);
        self::assertSame(7, $first->value);
        self::assertTrue($first->queried);
        self::assertFalse($second->queried);
        self::assertSame(7, $second->value);
        self::assertSame(1, $calls);
        self::assertSame(1, MetricRecord::query()->where('granularity', 'range')->count());
    }

    #[Test]
    public function it_refreshes_the_same_unique_visitor_aggregate_when_the_range_includes_today(): void
    {
        $calls = 0;
        $this->http = new Factory();
        $this->http->fake(function () use (&$calls) {
            $calls++;

            return Factory::response([
                'columns' => ['unique_visitors'],
                'results' => [[(string) ($calls === 1 ? 7 : 9)]],
            ]);
        });

        $config = $this->app->make('config');
        $analyticsConfiguration = new ConfigAnalyticsConfiguration($config);
        $connection = (new PostHogConnectionResolver($analyticsConfiguration, $config))
            ->resolve('site_a', 'main');
        $analytics = new PostHogAnalytics(
            connection: $connection,
            collector: $this->collector(),
            presetCatalog: new PostHogPresetCatalog(),
            websiteKey: 'site_a',
            instanceKey: 'main',
        );
        $end = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $start = $end->modify('-1 day');

        $first = $analytics->aggregateUniqueVisitors($start, $end);
        $second = $analytics->aggregateUniqueVisitors($start, $end);

        self::assertSame(7, $first->value);
        self::assertSame(9, $second->value);
        self::assertTrue($second->refreshed);
        self::assertSame(2, $calls);
        self::assertSame(1, MetricRecord::query()->where('granularity', 'range')->count());
    }

    #[Test]
    public function it_persists_page_and_traffic_source_breakdowns_for_a_history_interval(): void
    {
        $this->http = new Factory();
        $this->http->fake(function ($request) {
            $name = $request->data()['query']['name'] ?? '';

            if ($name === 'laravel-insights.history.3h.pages') {
                return Factory::response([
                    'columns' => ['page_path', 'views_count', 'unique_users'],
                    'results' => [['/home', '12', '8']],
                ]);
            }

            return Factory::response([
                'columns' => ['utm_source', 'utm_medium', 'utm_campaign', 'unique_visitors', 'sessions'],
                'results' => [['google', 'organic', 'none', '6', '7']],
            ]);
        });

        $config = $this->app->make('config');
        $analyticsConfiguration = new ConfigAnalyticsConfiguration($config);
        $connection = (new PostHogConnectionResolver($analyticsConfiguration, $config))
            ->resolve('site_a', 'main');
        $analytics = new PostHogAnalytics(
            connection: $connection,
            collector: $this->collector(),
            presetCatalog: new PostHogPresetCatalog(),
            websiteKey: 'site_a',
            instanceKey: 'main',
        );
        $start = new DateTimeImmutable('2026-11-01 09:00:00', new DateTimeZone('UTC'));
        $end = new DateTimeImmutable('2026-11-01 12:00:00', new DateTimeZone('UTC'));

        $results = $analytics->collectHistoryBreakdowns($start, $end);

        self::assertCount(2, $results);
        self::assertSame(4, MetricRecord::query()->count());
        self::assertSame(1, MetricRecord::query()->where('dimension_type', 'breakdown')->where('metric_key', 'pageviews')->count());
        self::assertSame(2, MetricRecord::query()->where('dimension_key', 'page_path=/home')->count());
        self::assertSame(2, MetricRecord::query()->where('dimension_key', 'utm_source=google|utm_medium=organic|utm_campaign=none')->count());
        self::assertSame('3h', MetricRecord::query()->value('granularity'));
    }

    #[Test]
    public function it_collects_selected_presets_through_the_existing_pipeline(): void
    {
        $this->http = new Factory();
        $this->http->fake(function ($request) {
            if (str_contains($request->data()['query']['query'], 'total_pageviews')) {
                return Factory::response([
                    'columns' => ['total_pageviews', 'unique_visitors', 'total_sessions', 'pages_per_session'],
                    'results' => [['12', '8', '6', '2.0']],
                ]);
            }

            return Factory::response([
                'columns' => ['page_path', 'views_count', 'unique_users'],
                'results' => [['/home', '10', '7']],
            ]);
        });

        $config = $this->app->make('config');
        $analyticsConfiguration = new ConfigAnalyticsConfiguration($config);
        $connection = (new PostHogConnectionResolver($analyticsConfiguration, $config))
            ->resolve('site_a', 'main');
        $analytics = new PostHogAnalytics(
            connection: $connection,
            collector: $this->collector(),
            presetCatalog: new PostHogPresetCatalog(),
            websiteKey: 'site_a',
            instanceKey: 'main',
        );

        $results = $analytics->collectPresets(['overall_traffic', 'most_visited_pages']);

        self::assertSame(['overall_traffic', 'most_visited_pages'], array_keys($results));
        self::assertSame(12, $results['overall_traffic']->rows()[0]['total_pageviews']);
        self::assertSame('/home', $results['most_visited_pages']->rows()[0]['page_path']);
        self::assertSame(2, SyncRun::query()->where('status', 'completed')->count());
        self::assertSame(6, MetricRecord::query()->count());
    }

    #[Test]
    public function it_returns_cached_rows_when_a_preset_is_skipped_idempotently(): void
    {
        $this->http = new Factory();
        $this->http->fake(fn () => Factory::response([
            'columns' => ['total_pageviews', 'unique_visitors', 'total_sessions', 'pages_per_session'],
            'results' => [['12', '8', '6', '2.0']],
        ]));

        $config = $this->app->make('config');
        $analyticsConfiguration = new ConfigAnalyticsConfiguration($config);
        $resolver = new PostHogConnectionResolver($analyticsConfiguration, $config);
        $connection = $resolver->resolve('site_a', 'main');
        $analytics = new PostHogAnalytics(
            connection: $connection,
            collector: $this->collector(),
            presetCatalog: new PostHogPresetCatalog(),
            websiteKey: 'site_a',
            instanceKey: 'main',
        );

        $first = $analytics->preset('overall_traffic')->collect();
        $second = $analytics->preset('overall_traffic')->collect();

        self::assertFalse($first->skipped());
        self::assertTrue($second->skipped());
        self::assertSame($first->rows(), $second->rows());
        self::assertSame(4, MetricRecord::query()->count());
        self::assertSame(4, PostHogMetric::query()->count());
    }

    #[Test]
    public function a_new_collection_period_stores_changed_preset_values_as_a_new_snapshot(): void
    {
        $this->http = new Factory();
        $this->http->fakeSequence()
            ->push([
                'columns' => ['total_pageviews', 'unique_visitors', 'total_sessions', 'pages_per_session'],
                'results' => [['12', '8', '6', '2.0']],
            ])
            ->push([
                'columns' => ['total_pageviews', 'unique_visitors', 'total_sessions', 'pages_per_session'],
                'results' => [['20', '11', '9', '2.22']],
            ])
            ->push([
                'columns' => ['total_pageviews', 'unique_visitors', 'total_sessions', 'pages_per_session'],
                'results' => [['30', '14', '12', '2.5']],
            ]);

        $config = $this->app->make('config');
        $analyticsConfiguration = new ConfigAnalyticsConfiguration($config);
        $resolver = new PostHogConnectionResolver($analyticsConfiguration, $config);
        $connection = $resolver->resolve('site_a', 'main');
        $analytics = new PostHogAnalytics(
            connection: $connection,
            collector: $this->collector(),
            presetCatalog: new PostHogPresetCatalog(),
            websiteKey: 'site_a',
            instanceKey: 'main',
        );

        $first = $analytics->preset('overall_traffic')->collect();
        SyncRun::query()->update(['started_at' => new \DateTimeImmutable('yesterday')]);
        $updated = $analytics->preset('overall_traffic')->collect();
        self::assertSame(20, $updated->rows()[0]['total_pageviews']);
        self::assertSame(4, MetricRecord::query()->count());

        $config->set('laravel-insights.providers.posthog.collection.period_days', 2);
        $connectionForSecondPeriod = (new PostHogConnectionResolver($analyticsConfiguration, $config))
            ->resolve('site_a', 'main');
        $analyticsForSecondPeriod = new PostHogAnalytics(
            connection: $connectionForSecondPeriod,
            collector: $this->collector(),
            presetCatalog: new PostHogPresetCatalog(),
            websiteKey: 'site_a',
            instanceKey: 'main',
        );
        $second = $analyticsForSecondPeriod->preset('overall_traffic')->collect();

        self::assertSame(12, $first->rows()[0]['total_pageviews']);
        self::assertSame(30, $second->rows()[0]['total_pageviews']);
        self::assertSame(8, MetricRecord::query()->count());
        self::assertSame(8, PostHogMetric::query()->count());
    }

    #[Test]
    public function an_empty_preset_result_completes_without_creating_metric_records(): void
    {
        $this->http = new Factory();
        $this->http->fake(fn () => Factory::response([
            'columns' => ['page_path', 'views_count', 'unique_users'],
            'results' => [],
        ]));

        $config = $this->app->make('config');
        $analyticsConfiguration = new ConfigAnalyticsConfiguration($config);
        $resolver = new PostHogConnectionResolver($analyticsConfiguration, $config);
        $connection = $resolver->resolve('site_a', 'main');
        $analytics = new PostHogAnalytics(
            connection: $connection,
            collector: $this->collector(),
            presetCatalog: new PostHogPresetCatalog(),
            websiteKey: 'site_a',
            instanceKey: 'main',
        );

        $result = $analytics->preset('most_visited_pages')->collect();

        self::assertSame([], $result->rows());
        self::assertSame('completed', $result->collection->syncRun->status);
        $metadata = json_decode((string) $result->collection->syncRun->request_dimensions, true);
        self::assertSame(0, $metadata['result_rows']);
        self::assertSame(['page_path', 'views_count', 'unique_users'], $metadata['result_columns']);
        self::assertTrue($metadata['empty_result']);
        self::assertSame(0, MetricRecord::query()->count());
        self::assertSame(0, PostHogMetric::query()->count());
    }

    #[Test]
    public function preset_snapshots_do_not_overwrite_existing_custom_query_records(): void
    {
        $this->http = new Factory();
        $this->http->fakeSequence()
            ->push([
                'columns' => ['event', 'current_url', 'event_count'],
                'results' => [
                    ['$pageview', 'https://site-a.test/home', '12'],
                    ['signup', null, 3],
                ],
            ])
            ->push([
                'columns' => ['total_pageviews', 'unique_visitors', 'total_sessions', 'pages_per_session'],
                'results' => [['12', '8', '6', '2.0']],
            ]);

        $collector = $this->collector();
        $collector->collect('site_a', 'main');
        $customHashes = MetricRecord::query()->pluck('record_hash')->all();

        $config = $this->app->make('config');
        $analyticsConfiguration = new ConfigAnalyticsConfiguration($config);
        $connection = (new PostHogConnectionResolver($analyticsConfiguration, $config))
            ->resolve('site_a', 'main');
        $analytics = new PostHogAnalytics(
            connection: $connection,
            collector: $this->collector(),
            presetCatalog: new PostHogPresetCatalog(),
            websiteKey: 'site_a',
            instanceKey: 'main',
        );

        $analytics->preset('overall_traffic')->collect();

        self::assertCount(3, $customHashes);
        self::assertSame(7, MetricRecord::query()->count());
        self::assertSame(3, MetricRecord::query()->whereIn('record_hash', $customHashes)->count());
    }

    private function collector(): PostHogCollector
    {
        $config = $this->app->make('config');
        $analyticsConfiguration = new ConfigAnalyticsConfiguration($config);
        $resolver = new PostHogConnectionResolver($analyticsConfiguration, $config);
        $client = new PostHogClient($this->http, $config);
        $normalizer = new PostHogResponseNormalizer();
        $writer = new MetricRecordWriter(new RecordIdentity());
        $persistence = new PostHogPersistence($this->app->make('db'), $writer, new RecordIdentity());

        return new PostHogCollector(
            $resolver,
            $client,
            $normalizer,
            $persistence,
        );
    }
}
