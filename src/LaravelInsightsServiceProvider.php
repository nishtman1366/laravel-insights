<?php

namespace Nishtman\LaravelInsights;

use Illuminate\Support\ServiceProvider;
use Nishtman\LaravelInsights\Contracts\AnalyticsConfiguration;
use Nishtman\LaravelInsights\Providers\Clarity\ClarityProvider;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogProvider;
use Nishtman\LaravelInsights\Support\AnalyticsProviderRegistry;
use Nishtman\LaravelInsights\Support\ConfigAnalyticsConfiguration;
use Nishtman\LaravelInsights\Support\RecordIdentity;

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
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/laravel-insights.php' => config_path('laravel-insights.php'),
        ], 'laravel-insights-config');

        $this->publishes([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], 'laravel-insights-migrations');
    }
}
