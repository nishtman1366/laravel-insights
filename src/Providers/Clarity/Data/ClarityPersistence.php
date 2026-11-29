<?php

namespace Nishtman\LaravelInsights\Providers\Clarity\Data;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\DatabaseManager;
use Nishtman\LaravelInsights\Exceptions\ClarityPersistenceException;
use Nishtman\LaravelInsights\Models\ClarityMetric;
use Nishtman\LaravelInsights\Models\MetricRecord;
use Nishtman\LaravelInsights\Models\Page;
use Nishtman\LaravelInsights\Providers\Clarity\ClarityConnection;
use Nishtman\LaravelInsights\Support\RecordIdentity;
use JsonException;
use Throwable;

final class ClarityPersistence
{
    public function __construct(
        private readonly DatabaseManager $database,
        private readonly RecordIdentity $recordIdentity,
    ) {
    }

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

                foreach ($data->metrics as $metric) {
                    $pageId = $this->pageId($connection, $metric);
                    $recordHash = $this->recordIdentity->hash(
                        $metric->metricKey,
                        $metric->dimensionType,
                        $metric->dimensionKey,
                        $metric->scopeKey,
                        'rolling',
                        $data->periodStart,
                        $data->periodEnd,
                        $data->observationWindowDays,
                    );

                    $record = MetricRecord::query()->updateOrCreate(
                        [
                            'provider_instance_id' => $connection->providerInstance->getKey(),
                            'record_hash' => $recordHash,
                        ],
                        [
                            'website_id' => $connection->website->getKey(),
                            'page_id' => $pageId,
                            'metric_key' => $metric->metricKey,
                            'dimension_type' => $metric->dimensionType,
                            'dimension_key' => $metric->dimensionKey,
                            'dimension_label' => $metric->dimensionLabel,
                            'scope_key' => $metric->scopeKey,
                            'metric_value' => $metric->value,
                            'period_start' => $data->periodStart,
                            'period_end' => $data->periodEnd,
                            'granularity' => 'rolling',
                            'observation_window_days' => $data->observationWindowDays,
                            'collected_at' => $data->collectedAt,
                        ],
                    );

                    $record->wasRecentlyCreated ? $recordsCreated++ : $recordsUpdated++;
                }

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

    private function pageId(ClarityConnection $connection, NormalizedMetric $metric): ?int
    {
        if ($metric->pageUrl === null) {
            return null;
        }

        $normalizedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        $page = Page::query()->firstOrNew([
            'website_id' => $connection->website->getKey(),
            'url_hash' => hash('sha256', $metric->pageUrl),
        ]);
        $page->canonical_url = $metric->pageUrl;
        $page->normalized_at = $normalizedAt;

        if ($metric->pageTitle !== null) {
            $page->title = $metric->pageTitle;
        }

        $page->save();

        return (int) $page->getKey();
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
