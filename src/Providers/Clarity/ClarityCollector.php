<?php

namespace Nishtman\LaravelInsights\Providers\Clarity;

use DateTimeImmutable;
use DateTimeZone;
use Nishtman\LaravelInsights\Exceptions\ClarityPersistenceException;
use Nishtman\LaravelInsights\Exceptions\ClarityRateLimitException;
use Nishtman\LaravelInsights\Models\SyncRun;
use Nishtman\LaravelInsights\Providers\Clarity\Data\ClarityCollectionResult;
use Nishtman\LaravelInsights\Providers\Clarity\Data\ClarityPersistence;
use Nishtman\LaravelInsights\Providers\Clarity\Data\ClarityResponseNormalizer;
use Nishtman\LaravelInsights\Providers\Clarity\Http\ClarityClient;
use Nishtman\LaravelInsights\Providers\Clarity\Http\ClarityRequest;
use Throwable;

final class ClarityCollector
{
    private const DAILY_REQUEST_LIMIT = 10;

    public function __construct(
        private readonly ClarityConnectionResolver $connections,
        private readonly ClarityClient $client,
        private readonly ClarityResponseNormalizer $normalizer,
        private readonly ClarityPersistence $persistence,
    ) {
    }

    public function collect(
        string $websiteKey,
        string $instanceKey,
        ClarityRequest $request,
    ): ClarityCollectionResult {
        $connection = $this->connections->resolve($websiteKey, $instanceKey);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $requestSignature = $this->requestSignature($request);
        $dayStart = $now->setTime(0, 0, 0);

        try {
            $existing = SyncRun::query()
                ->where('provider_instance_id', $connection->providerInstance->getKey())
                ->where('request_signature', $requestSignature)
                ->where('status', 'completed')
                ->where('started_at', '>=', $dayStart)
                ->latest('completed_at')
                ->first();

            if ($existing !== null) {
                return new ClarityCollectionResult(
                    syncRun: $existing,
                    data: null,
                    persistence: null,
                    skipped: true,
                );
            }

            $dailyRequests = (int) SyncRun::query()
                ->where('provider_instance_id', $connection->providerInstance->getKey())
                ->where('started_at', '>=', $dayStart)
                ->where('api_requests', '>', 0)
                ->sum('api_requests');

            $periodStart = $now->modify('-'.$request->numOfDays.' days');
            $syncRun = SyncRun::query()->create([
                'provider_instance_id' => $connection->providerInstance->getKey(),
                'status' => 'running',
                'request_signature' => $requestSignature,
                'request_num_of_days' => $request->numOfDays,
                'request_dimensions' => json_encode($request->dimensions, JSON_THROW_ON_ERROR),
                'requested_start' => $periodStart,
                'requested_end' => $now,
                'started_at' => $now,
                'api_requests' => 0,
            ]);
        } catch (Throwable $exception) {
            throw new ClarityPersistenceException(
                'Clarity synchronization metadata could not be created.',
                previous: $exception,
            );
        }

        if ($dailyRequests >= self::DAILY_REQUEST_LIMIT) {
            $syncRun->update([
                'status' => 'rate_limited',
                'completed_at' => $now,
                'error_code' => 'daily_limit',
                'error_message' => 'The Clarity daily request limit was reached before this request.',
            ]);

            throw new ClarityRateLimitException(
                'The Clarity daily request limit was reached before a new request was sent.',
            );
        }

        try {
            $syncRun->update(['api_requests' => 1]);
            $payload = $this->client->projectLiveInsights($connection->configuration, $request);
            $data = $this->normalizer->normalize($payload, $request, $now);
            $persistence = $this->persistence->persist($connection, $data);

            $syncRun->update([
                'status' => 'completed',
                'collected_start' => $data->periodStart,
                'collected_end' => $data->periodEnd,
                'completed_at' => $now,
                'records_processed' => $persistence->processedRecords(),
                'records_created' => $persistence->recordsCreated + $persistence->providerRecordsCreated,
                'records_updated' => $persistence->recordsUpdated + $persistence->providerRecordsUpdated,
            ]);

            $connection->providerInstance->update(['last_successful_sync_at' => $now]);

            return new ClarityCollectionResult(
                syncRun: $syncRun->fresh(),
                data: $data,
                persistence: $persistence,
            );
        } catch (Throwable $exception) {
            $this->markFailed($syncRun, $exception, $now);

            throw $exception;
        }
    }

    private function requestSignature(ClarityRequest $request): string
    {
        return hash('sha256', json_encode($request->parameters(), JSON_THROW_ON_ERROR));
    }

    private function markFailed(SyncRun $syncRun, Throwable $exception, DateTimeImmutable $now): void
    {
        try {
            $syncRun->update([
                'status' => 'failed',
                'completed_at' => $now,
                'error_code' => substr((new \ReflectionClass($exception))->getShortName(), 0, 100),
                'error_message' => substr($exception->getMessage(), 0, 65000),
            ]);
        } catch (Throwable) {
            // Preserve the original collection error if synchronization metadata cannot be updated.
        }
    }
}
