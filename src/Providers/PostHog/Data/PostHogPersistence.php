<?php

namespace Nishtman\LaravelInsights\Providers\PostHog\Data;

use Illuminate\Database\DatabaseManager;
use Nishtman\LaravelInsights\Exceptions\PostHogPersistenceException;
use Nishtman\LaravelInsights\Models\PostHogMetric;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogConnection;
use Nishtman\LaravelInsights\Support\MetricRecordData;
use Nishtman\LaravelInsights\Support\MetricRecordWriter;
use Nishtman\LaravelInsights\Support\RecordIdentity;
use Throwable;

final class PostHogPersistence
{
    public function __construct(
        private readonly DatabaseManager $database,
        private readonly MetricRecordWriter $writer,
        private readonly RecordIdentity $recordIdentity,
    ) {
    }

    public function persist(
        PostHogConnection $connection,
        NormalizedPostHogData $data,
        string $queryHash,
    ): PostHogPersistenceResult {
        try {
            return $this->database->transaction(function () use ($connection, $data, $queryHash): PostHogPersistenceResult {
                $common = $this->writer->write(
                    website: $connection->website,
                    providerInstance: $connection->providerInstance,
                    metrics: array_map(
                        static fn (NormalizedPostHogMetric $metric): MetricRecordData => new MetricRecordData(
                            metricKey: $metric->metricKey,
                            value: $metric->value,
                            dimensionType: $metric->dimensionType,
                            dimensionKey: $metric->dimensionKey,
                            dimensionLabel: $metric->dimensionLabel,
                            scopeKey: $metric->scopeKey,
                            pageUrl: $metric->pageUrl,
                        ),
                        $data->metrics,
                    ),
                    periodStart: $data->periodStart,
                    periodEnd: $data->periodEnd,
                    collectedAt: $data->collectedAt,
                    granularity: 'snapshot',
                    scopePrefix: 'query:'.$queryHash,
                );

                $providerCreated = 0;
                $providerUpdated = 0;

                foreach ($data->metrics as $metric) {
                    $scopeKey = 'query:'.$queryHash.'|'.$metric->scopeKey;
                    $recordHash = $this->recordIdentity->hash(
                        $metric->metricKey,
                        $metric->dimensionType,
                        $metric->dimensionKey,
                        $scopeKey,
                        'snapshot',
                        $data->periodStart,
                        $data->periodEnd,
                    );

                    $providerRecord = PostHogMetric::query()->updateOrCreate(
                        [
                            'provider_instance_id' => $connection->providerInstance->getKey(),
                            'record_hash' => $recordHash,
                        ],
                        [
                            'metric_key' => $metric->metricKey,
                            'dimension_type' => $metric->dimensionType,
                            'dimension_key' => $metric->dimensionKey,
                            'metric_value' => $metric->value,
                            'period_start' => $data->periodStart,
                            'period_end' => $data->periodEnd,
                            'granularity' => 'snapshot',
                            'collected_at' => $data->collectedAt,
                            'query_hash' => $queryHash,
                            'metadata' => $this->metadata($metric, $queryHash),
                        ],
                    );

                    $providerRecord->wasRecentlyCreated ? $providerCreated++ : $providerUpdated++;
                }

                return new PostHogPersistenceResult(
                    recordsCreated: $common->recordsCreated,
                    recordsUpdated: $common->recordsUpdated,
                    providerRecordsCreated: $providerCreated,
                    providerRecordsUpdated: $providerUpdated,
                );
            });
        } catch (Throwable $exception) {
            throw new PostHogPersistenceException(
                'Normalized PostHog data could not be persisted.',
                previous: $exception,
            );
        }
    }

    private function metadata(NormalizedPostHogMetric $metric, string $queryHash): string
    {
        try {
            return json_encode([
                'query_hash' => $queryHash,
                'metric_key' => $metric->metricKey,
                'dimensions' => $metric->metadata['dimensions'] ?? [],
                'source' => 'posthog_query_api',
                'query_name' => $metric->metadata['query_name'] ?? null,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (Throwable $exception) {
            throw new PostHogPersistenceException(
                'PostHog provider-specific metric metadata could not be encoded.',
                previous: $exception,
            );
        }
    }
}
