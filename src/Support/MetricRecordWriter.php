<?php

namespace Nishtman\LaravelInsights\Support;

use DateTimeInterface;
use Nishtman\LaravelInsights\Models\MetricRecord;
use Nishtman\LaravelInsights\Models\Page;
use Nishtman\LaravelInsights\Models\ProviderInstance;
use Nishtman\LaravelInsights\Models\Website;

final class MetricRecordWriter
{
    public function __construct(
        private readonly RecordIdentity $recordIdentity,
    ) {
    }

    /**
     * The caller owns the surrounding transaction. This lets provider-specific
     * extension records commit atomically with the common metric records.
     *
     * @param list<MetricRecordData> $metrics
     */
    public function write(
        Website $website,
        ProviderInstance $providerInstance,
        array $metrics,
        DateTimeInterface $periodStart,
        DateTimeInterface $periodEnd,
        DateTimeInterface $collectedAt,
        string $granularity,
        ?int $observationWindowDays = null,
        string $scopePrefix = '',
    ): MetricRecordPersistenceResult {
        $created = 0;
        $updated = 0;

        foreach ($metrics as $metric) {
            $scopeKey = $scopePrefix === ''
                ? $metric->scopeKey
                : $scopePrefix.'|'.$metric->scopeKey;
            $recordHash = $this->recordIdentity->hash(
                $metric->metricKey,
                $metric->dimensionType,
                $metric->dimensionKey,
                $scopeKey,
                $granularity,
                $periodStart,
                $periodEnd,
                $observationWindowDays,
            );

            $record = MetricRecord::query()->updateOrCreate(
                [
                    'provider_instance_id' => $providerInstance->getKey(),
                    'record_hash' => $recordHash,
                ],
                [
                    'website_id' => $website->getKey(),
                    'page_id' => $this->pageId($website, $metric, $collectedAt),
                    'metric_key' => $metric->metricKey,
                    'dimension_type' => $metric->dimensionType,
                    'dimension_key' => $metric->dimensionKey,
                    'dimension_label' => $metric->dimensionLabel,
                    'scope_key' => $scopeKey,
                    'metric_value' => $metric->value,
                    'unit' => $metric->unit,
                    'period_start' => $periodStart,
                    'period_end' => $periodEnd,
                    'granularity' => $granularity,
                    'observation_window_days' => $observationWindowDays,
                    'collected_at' => $collectedAt,
                ],
            );

            $record->wasRecentlyCreated ? $created++ : $updated++;
        }

        return new MetricRecordPersistenceResult($created, $updated);
    }

    private function pageId(
        Website $website,
        MetricRecordData $metric,
        DateTimeInterface $collectedAt,
    ): ?int
    {
        if ($metric->pageUrl === null) {
            return null;
        }

        $page = Page::query()->firstOrNew([
            'website_id' => $website->getKey(),
            'url_hash' => hash('sha256', $metric->pageUrl),
        ]);
        $page->canonical_url = $metric->pageUrl;
        $page->normalized_at = $collectedAt;

        if ($metric->pageTitle !== null) {
            $page->title = $metric->pageTitle;
        }

        $page->save();

        return (int) $page->getKey();
    }
}
