<?php

namespace Nishtman\LaravelInsights;

use Illuminate\Support\ServiceProvider;
use Nishtman\LaravelInsights\Console\Commands\AggregateUniqueVisitorsCommand;
use Nishtman\LaravelInsights\Contracts\AnalyticsConfiguration;
use Nishtman\LaravelInsights\Providers\Clarity\ClarityCollector;
use Nishtman\LaravelInsights\Providers\Clarity\ClarityConnectionResolver;
use Nishtman\LaravelInsights\Providers\Clarity\Data\ClarityPersistence;
use Nishtman\LaravelInsights\Providers\Clarity\Data\ClarityResponseNormalizer;
use Nishtman\LaravelInsights\Providers\Clarity\ClarityProvider;
use Nishtman\LaravelInsights\Providers\Clarity\Http\ClarityClient;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogProvider;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogConnectionResolver;
use Nishtman\LaravelInsights\Providers\PostHog\Http\PostHogClient;
use Nishtman\LaravelInsights\Providers\PostHog\Data\PostHogPersistence;
use Nishtman\LaravelInsights\Providers\PostHog\Data\PostHogResponseNormalizer;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogCollector;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogPresetCatalog;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogHistoryQuery;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogUniqueVisitorQuery;
use Nishtman\LaravelInsights\Support\AnalyticsProviderRegistry;
use Nishtman\LaravelInsights\Support\ConfigAnalyticsConfiguration;
use Nishtman\LaravelInsights\Support\RecordIdentity;
use Nishtman\LaravelInsights\Support\MetricRecordWriter;

final class LaravelInsightsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__.'/../config/laravel-insights.php',
            'laravel-insights',
        );

        $this->app->singleton(AnalyticsConfiguration::class, function ($app) {
            return new ConfigAnalyticsConfiguration($app['config']);
        });

        $this->app->singleton(AnalyticsProviderRegistry::class, function ($app) {
            return new AnalyticsProviderRegistry([
                $app->make(ClarityProvider::class),
                $app->make(PostHogProvider::class),
            ]);
        });

        $this->app->singleton(RecordIdentity::class);
        $this->app->singleton(MetricRecordWriter::class);

        $this->app->singleton(ClarityConnectionResolver::class);
        $this->app->singleton(ClarityClient::class);
        $this->app->singleton(ClarityResponseNormalizer::class);
        $this->app->singleton(ClarityPersistence::class);
        $this->app->singleton(ClarityCollector::class);
        $this->app->singleton(PostHogConnectionResolver::class);
        $this->app->singleton(PostHogClient::class);
        $this->app->singleton(PostHogResponseNormalizer::class);
        $this->app->singleton(PostHogPersistence::class);
        $this->app->singleton(PostHogCollector::class);
        $this->app->singleton(PostHogPresetCatalog::class);
        $this->app->singleton(PostHogHistoryQuery::class);
        $this->app->singleton(PostHogUniqueVisitorQuery::class);
        $this->app->singleton(InsightsManager::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->commands([
            AggregateUniqueVisitorsCommand::class,
        ]);

        $this->publishes([
            __DIR__.'/../config/laravel-insights.php' => config_path('laravel-insights.php'),
        ], 'laravel-insights-config');

        $this->publishes([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], 'laravel-insights-migrations');
    }
}
