<?php

namespace Nishtman\LaravelInsights\Providers\PostHog\Data;

use Illuminate\Database\DatabaseManager;
use DateTimeInterface;
use Nishtman\LaravelInsights\Exceptions\PostHogPersistenceException;
use Nishtman\LaravelInsights\Models\PostHogMetric;
use Nishtman\LaravelInsights\Models\SyncRun;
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
        string $granularity = 'snapshot',
        ?string $scopePrefix = null,
    ): PostHogPersistenceResult {
        $scopePrefix ??= 'query:'.$queryHash;

        try {
            return $this->database->transaction(function () use ($connection, $data, $queryHash, $granularity, $scopePrefix): PostHogPersistenceResult {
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
                    granularity: $granularity,
                    scopePrefix: $scopePrefix,
                );

                $providerCreated = 0;
                $providerUpdated = 0;

                foreach ($data->metrics as $metric) {
                    $scopeKey = $scopePrefix.'|'.$metric->scopeKey;
                    $recordHash = $this->recordIdentity->hash(
                        $metric->metricKey,
                        $metric->dimensionType,
                        $metric->dimensionKey,
                        $scopeKey,
                        $granularity,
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
                            'granularity' => $granularity,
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

    public function findRecord(
        PostHogConnection $connection,
        string $metricKey,
        string $dimensionType,
        string $dimensionKey,
        string $scopePrefix,
        string $granularity,
        DateTimeInterface $periodStart,
        DateTimeInterface $periodEnd,
    ): ?\Nishtman\LaravelInsights\Models\MetricRecord {
        $scopeKey = $scopePrefix.'|global';
        $recordHash = $this->recordIdentity->hash(
            metricKey: $metricKey,
            dimensionType: $dimensionType,
            dimensionKey: $dimensionKey,
            scopeKey: $scopeKey,
            granularity: $granularity,
            periodStart: $periodStart,
            periodEnd: $periodEnd,
        );

        return \Nishtman\LaravelInsights\Models\MetricRecord::query()
            ->where('provider_instance_id', $connection->providerInstance->getKey())
            ->where('record_hash', $recordHash)
            ->first();
    }

    /**
     * Reconstruct the normalized tabular rows for a completed query without
     * making another provider request. This is used when idempotency skips a
     * repeated preset execution on the same UTC day.
     *
     * @return list<array<string, mixed>>
     */
    public function cachedRows(
        PostHogConnection $connection,
        SyncRun $syncRun,
    ): array {
        try {
            if ($syncRun->collected_start === null || $syncRun->collected_end === null) {
                return [];
            }

            $records = PostHogMetric::query()
                ->where('provider_instance_id', $connection->providerInstance->getKey())
                ->where('query_hash', $this->queryHash($syncRun))
                ->where('period_start', $syncRun->collected_start)
                ->where('period_end', $syncRun->collected_end)
                ->orderBy('id')
                ->get();

            $rows = [];

            foreach ($records as $record) {
                $metadata = json_decode((string) $record->metadata, true);

                if (! is_array($metadata)) {
                    continue;
                }

                $dimensions = $metadata['dimensions'] ?? [];
                $sourceField = $metadata['source_field'] ?? $metadata['metric_key'] ?? null;

                if (! is_array($dimensions) || ! is_string($sourceField) || trim($sourceField) === '') {
                    continue;
                }

                $rowKey = (string) $record->dimension_key;

                if (! isset($rows[$rowKey])) {
                    $rows[$rowKey] = $dimensions;
                }

                $rows[$rowKey][$sourceField] = $this->numericValue(
                    $record->metric_value,
                    $sourceField,
                );
            }

            return array_values($rows);
        } catch (Throwable $exception) {
            throw new PostHogPersistenceException(
                'A completed PostHog result could not be reconstructed from provider storage.',
                previous: $exception,
            );
        }
    }

    private function queryHash(SyncRun $syncRun): string
    {
        $metadata = json_decode((string) $syncRun->request_dimensions, true);
        $queryHash = is_array($metadata) ? ($metadata['query_hash'] ?? null) : null;

        if (! is_string($queryHash) || trim($queryHash) === '') {
            throw new PostHogPersistenceException(
                'The completed PostHog synchronization run does not contain a query hash.',
            );
        }

        return $queryHash;
    }

    private function numericValue(mixed $value, string $sourceField): int|float|null
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }

        if (! is_string($value) || trim($value) === '' || ! is_numeric(trim($value))) {
            return null;
        }

        $value = trim($value);

        if (in_array(strtolower($sourceField), ['pages_per_session', 'bounce_rate'], true)) {
            return (float) $value;
        }

        return preg_match('/^-?\d+(?:\.0+)?$/', $value) === 1
            ? (int) (float) $value
            : (float) $value;
    }

    private function metadata(NormalizedPostHogMetric $metric, string $queryHash): string
    {
        try {
            return json_encode([
                'query_hash' => $queryHash,
                'metric_key' => $metric->metricKey,
                'source_field' => $metric->metadata['source_field'] ?? null,
                'dimensions' => $metric->metadata['dimensions'] ?? [],
                'source' => 'posthog_query_api',
                'query_name' => $metric->metadata['query_name'] ?? null,
                'query' => $metric->metadata['query'] ?? null,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (Throwable $exception) {
            throw new PostHogPersistenceException(
                'PostHog provider-specific metric metadata could not be encoded.',
                previous: $exception,
            );
        }
    }
}
