<?php

namespace Nishtman\LaravelInsights\Providers\PostHog;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Nishtman\LaravelInsights\Exceptions\PostHogConfigurationException;
use Nishtman\LaravelInsights\Exceptions\PostHogRateLimitException;
use Nishtman\LaravelInsights\Exceptions\PostHogPersistenceException;
use Nishtman\LaravelInsights\Models\SyncRun;
use Nishtman\LaravelInsights\Providers\PostHog\Data\PostHogCollectionResult;
use Nishtman\LaravelInsights\Providers\PostHog\Data\PostHogPersistence;
use Nishtman\LaravelInsights\Providers\PostHog\Data\PostHogResponseNormalizer;
use Nishtman\LaravelInsights\Providers\PostHog\Data\NormalizedPostHogData;
use Nishtman\LaravelInsights\Providers\PostHog\Http\PostHogClient;
use Nishtman\LaravelInsights\Providers\PostHog\Http\PostHogRequest;
use Throwable;

final class PostHogCollector
{
    public function __construct(
        private readonly PostHogConnectionResolver $connections,
        private readonly PostHogClient $client,
        private readonly PostHogResponseNormalizer $normalizer,
        private readonly PostHogPersistence $persistence,
    ) {
    }

    public function collect(
        string $websiteKey,
        string $instanceKey,
        ?PostHogRequest $request = null,
    ): PostHogCollectionResult {
        $connection = $this->connections->resolve($websiteKey, $instanceKey);
        $request ??= $this->defaultRequest($connection->configuration);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $periodStart = $this->periodStart($now, $connection->configuration);
        $dayStart = $now->setTime(0, 0, 0);

        return $this->collectWindow(
            websiteKey: $websiteKey,
            instanceKey: $instanceKey,
            request: $request,
            periodStart: $periodStart,
            periodEnd: $now,
            granularity: 'snapshot',
            skipSince: $dayStart,
        );
    }

    public function collectWindow(
        string $websiteKey,
        string $instanceKey,
        PostHogRequest $request,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        string $granularity = '3h',
        ?DateTimeImmutable $skipSince = null,
        ?string $scopePrefix = null,
    ): PostHogCollectionResult {
        $connection = $this->connections->resolve($websiteKey, $instanceKey);
        $periodStart = $periodStart->setTimezone(new DateTimeZone('UTC'));
        $periodEnd = $periodEnd->setTimezone(new DateTimeZone('UTC'));

        if ($periodEnd <= $periodStart) {
            throw new PostHogConfigurationException('PostHog collection windows must end after they start.');
        }

        return $this->collectResolved(
            connection: $connection,
            request: $request,
            periodStart: $periodStart,
            periodEnd: $periodEnd,
            granularity: $granularity,
            skipSince: $skipSince,
            scopePrefix: $scopePrefix,
        );
    }

    private function collectResolved(
        PostHogConnection $connection,
        PostHogRequest $request,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        string $granularity,
        ?DateTimeImmutable $skipSince,
        ?string $scopePrefix,
    ): PostHogCollectionResult {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $requestSignature = $this->requestSignature($request);
        $queryHash = hash('sha256', $request->query);

        try {
            if ($skipSince !== null) {
                $existingQuery = SyncRun::query()
                    ->where('provider_instance_id', $connection->providerInstance->getKey())
                    ->where('request_signature', $requestSignature)
                    ->where('status', 'completed')
                    ->where('started_at', '>=', $skipSince);

                $existing = $existingQuery->latest('completed_at')->first();

                if ($existing !== null) {
                    return new PostHogCollectionResult(
                        syncRun: $existing,
                        data: null,
                        persistence: null,
                        skipped: true,
                        cachedRows: $this->persistence->cachedRows($connection, $existing),
                    );
                }
            }

            $syncRun = SyncRun::query()->create([
                'provider_instance_id' => $connection->providerInstance->getKey(),
                'status' => 'running',
                'request_signature' => $requestSignature,
                'request_dimensions' => json_encode([
                    'provider' => 'posthog',
                    'query_name' => $request->name,
                    'query_hash' => $queryHash,
                    'granularity' => $granularity,
                ], JSON_THROW_ON_ERROR),
                'requested_start' => $periodStart,
                'requested_end' => $periodEnd,
                'started_at' => $now,
                'api_requests' => 0,
            ]);
        } catch (Throwable $exception) {
            throw new PostHogPersistenceException(
                'PostHog synchronization metadata could not be created.',
                previous: $exception,
            );
        }

        try {
            $syncRun->update(['api_requests' => 1]);
            $payload = $this->client->query($connection->configuration, $request);
            $data = $this->normalizer->normalize(
                payload: $payload,
                request: $request,
                periodStart: $periodStart,
                periodEnd: $periodEnd,
                collectedAt: $now,
                maxRows: $this->maxRows($connection->configuration),
            );
            $persistence = $this->persistence->persist(
                connection: $connection,
                data: $data,
                queryHash: $queryHash,
                granularity: $granularity,
                scopePrefix: $scopePrefix ?? ($granularity === 'snapshot' ? null : 'history:posthog:'.$granularity),
            );

            $syncRun->update([
                'status' => 'completed',
                'request_dimensions' => $this->completedRequestMetadata($syncRun->request_dimensions, $data),
                'collected_start' => $data->periodStart,
                'collected_end' => $data->periodEnd,
                'completed_at' => $now,
                'records_processed' => $persistence->processedRecords(),
                'records_created' => $persistence->recordsCreated + $persistence->providerRecordsCreated,
                'records_updated' => $persistence->recordsUpdated + $persistence->providerRecordsUpdated,
            ]);

            $connection->providerInstance->update(['last_successful_sync_at' => $now]);

            return new PostHogCollectionResult(
                syncRun: $syncRun->fresh(),
                data: $data,
                persistence: $persistence,
            );
        } catch (Throwable $exception) {
            $this->markFailed($syncRun, $exception, $now);

            throw $exception;
        }
    }

    public function findPersistedRecord(
        PostHogConnection $connection,
        string $metricKey,
        string $dimensionType,
        string $dimensionKey,
        string $scopePrefix,
        string $granularity,
        DateTimeInterface $periodStart,
        DateTimeInterface $periodEnd,
    ): ?\Nishtman\LaravelInsights\Models\MetricRecord {
        return $this->persistence->findRecord(
            connection: $connection,
            metricKey: $metricKey,
            dimensionType: $dimensionType,
            dimensionKey: $dimensionKey,
            scopePrefix: $scopePrefix,
            granularity: $granularity,
            periodStart: $periodStart,
            periodEnd: $periodEnd,
        );
    }

    /**
     * @param array<string, mixed> $configuration
     */
    private function defaultRequest(array $configuration): PostHogRequest
    {
        $query = $configuration['query']['sql'] ?? null;
        $name = $configuration['query']['name'] ?? 'laravel-insights-event-counts';

        if (! is_string($query) || trim($query) === '') {
            throw new PostHogConfigurationException(
                'The configured PostHog HogQL query is required.',
            );
        }

        return new PostHogRequest($query, is_string($name) ? $name : 'laravel-insights-event-counts');
    }

    /**
     * @param array<string, mixed> $configuration
     */
    private function periodStart(DateTimeImmutable $now, array $configuration): DateTimeImmutable
    {
        $days = $configuration['collection']['period_days'] ?? 1;

        if (! is_int($days) && ! (is_string($days) && ctype_digit($days))) {
            throw new PostHogConfigurationException(
                'The PostHog collection period_days must be a positive integer.',
            );
        }

        $days = (int) $days;

        if ($days < 1 || $days > 31) {
            throw new PostHogConfigurationException(
                'The PostHog collection period_days must be between 1 and 31.',
            );
        }

        return $now->modify('-'.$days.' days');
    }

    /**
     * @param array<string, mixed> $configuration
     */
    private function maxRows(array $configuration): int
    {
        $maxRows = $configuration['collection']['max_rows'] ?? 1000;

        if (! is_int($maxRows) && ! (is_string($maxRows) && ctype_digit($maxRows))) {
            throw new PostHogConfigurationException(
                'The PostHog collection max_rows must be a positive integer.',
            );
        }

        $maxRows = (int) $maxRows;

        if ($maxRows < 1 || $maxRows > 1000) {
            throw new \Nishtman\LaravelInsights\Exceptions\PostHogConfigurationException(
                'The PostHog collection max_rows must be between 1 and 1,000.',
            );
        }

        return $maxRows;
    }

    private function requestSignature(PostHogRequest $request): string
    {
        return hash('sha256', json_encode($request->payload(), JSON_THROW_ON_ERROR));
    }

    /**
     * Keep the original request metadata and add a compact result summary.
     * The summary makes a successful empty Query API response observable
     * without storing the provider payload or any credential material.
     *
     * @param string|null $metadata
     */
    private function completedRequestMetadata(?string $metadata, NormalizedPostHogData $data): string
    {
        $decoded = $metadata === null ? [] : json_decode($metadata, true);

        if (! is_array($decoded)) {
            $decoded = [];
        }

        $decoded['result_rows'] = $data->rowCount;
        $decoded['result_columns'] = $data->columns;
        $decoded['normalized_metrics'] = count($data->metrics);
        $decoded['empty_result'] = $data->rowCount === 0;

        return json_encode($decoded, JSON_THROW_ON_ERROR);
    }

    private function markFailed(SyncRun $syncRun, Throwable $exception, DateTimeImmutable $now): void
    {
        try {
            $syncRun->update([
                'status' => $exception instanceof PostHogRateLimitException ? 'rate_limited' : 'failed',
                'completed_at' => $now,
                'error_code' => substr((new \ReflectionClass($exception))->getShortName(), 0, 100),
                'error_message' => substr($exception->getMessage(), 0, 65000),
            ]);
        } catch (Throwable) {
            // Preserve the original collection error if synchronization metadata cannot be updated.
        }
    }
}
