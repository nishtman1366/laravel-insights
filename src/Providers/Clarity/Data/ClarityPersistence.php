<?php

namespace Nishtman\LaravelInsights\Providers\Clarity\Data;

use Illuminate\Database\DatabaseManager;
use Nishtman\LaravelInsights\Exceptions\ClarityPersistenceException;
use Nishtman\LaravelInsights\Models\ClarityMetric;
use Nishtman\LaravelInsights\Providers\Clarity\ClarityConnection;
use Nishtman\LaravelInsights\Support\MetricRecordData;
use Nishtman\LaravelInsights\Support\MetricRecordWriter;
use Nishtman\LaravelInsights\Support\RecordIdentity;
use JsonException;
use Throwable;

final class ClarityPersistence
{
    public function __construct(
        private readonly DatabaseManager $database,
        private readonly RecordIdentity $recordIdentity,
        ?MetricRecordWriter $writer = null,
    ) {
        $this->writer = $writer ?? new MetricRecordWriter($recordIdentity);
    }

    private readonly MetricRecordWriter $writer;

    public function persist(
        ClarityConnection $connection,
        NormalizedClarityData $data,
    ): ClarityPersistenceResult {
        try {
            return $this->database->transaction(function () use ($connection, $data): ClarityPersistenceResult {
                $recordsCreated = 0;
                $recordsUpdated = 0;
                $providerRecordsCreated = 0;
                $providerRecordsUpdated = 0;

                $common = $this->writer->write(
                    website: $connection->website,
                    providerInstance: $connection->providerInstance,
                    metrics: array_map(
                        static fn (NormalizedMetric $metric): MetricRecordData => new MetricRecordData(
                            metricKey: $metric->metricKey,
                            value: $metric->value,
                            dimensionType: $metric->dimensionType,
                            dimensionKey: $metric->dimensionKey,
                            dimensionLabel: $metric->dimensionLabel,
                            scopeKey: $metric->scopeKey,
                            pageUrl: $metric->pageUrl,
                            pageTitle: $metric->pageTitle,
                        ),
                        $data->metrics,
                    ),
                    periodStart: $data->periodStart,
                    periodEnd: $data->periodEnd,
                    collectedAt: $data->collectedAt,
                    granularity: 'rolling',
                    observationWindowDays: $data->observationWindowDays,
                );

                $recordsCreated = $common->recordsCreated;
                $recordsUpdated = $common->recordsUpdated;

                foreach ($data->providerMetrics as $metric) {
                    $recordHash = $this->recordIdentity->hash(
                        $metric->metricKey,
                        $metric->dimensionType,
                        $metric->dimensionKey,
                        'global',
                        'rolling',
                        $data->periodStart,
                        $data->periodEnd,
                        $data->observationWindowDays,
                    );

                    $providerRecord = ClarityMetric::query()->updateOrCreate(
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
                            'granularity' => 'rolling',
                            'observation_window_days' => $data->observationWindowDays,
                            'collected_at' => $data->collectedAt,
                            'details' => $this->details($metric),
                        ],
                    );

                    $providerRecord->wasRecentlyCreated
                        ? $providerRecordsCreated++
                        : $providerRecordsUpdated++;
                }

                return new ClarityPersistenceResult(
                    recordsCreated: $recordsCreated,
                    recordsUpdated: $recordsUpdated,
                    providerRecordsCreated: $providerRecordsCreated,
                    providerRecordsUpdated: $providerRecordsUpdated,
                );
            });
        } catch (Throwable $exception) {
            throw new ClarityPersistenceException(
                'Normalized Clarity data could not be persisted.',
                previous: $exception,
            );
        }
    }

    private function details(NormalizedProviderMetric $metric): string
    {
        try {
            return json_encode([
                'metric_name' => $metric->providerMetricName,
                'metric_field' => $metric->providerMetricField,
                'details' => $metric->details,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $exception) {
            throw new ClarityPersistenceException(
                'Clarity provider-specific metric details could not be encoded.',
                previous: $exception,
            );
        }
    }
}
