<?php

namespace Nishtman\LaravelInsights\Providers\Clarity\Data;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Str;
use Nishtman\LaravelInsights\Exceptions\ClarityNormalizationException;
use Nishtman\LaravelInsights\Exceptions\ClarityResponseException;
use Nishtman\LaravelInsights\Providers\Clarity\Http\ClarityRequest;

final class ClarityResponseNormalizer
{
    /**
     * These measurements are meaningful to Clarity and are kept in the
     * provider-specific extension table rather than duplicated in the core
     * metric table.
     *
     * @var list<string>
     */
    private const PROVIDER_ONLY_METRICS = [
        'rage_click_count',
        'dead_click_count',
        'excessive_scroll',
        'quickback_click',
        'script_error_count',
        'error_click_count',
    ];

    /**
     * @param list<array<string, mixed>> $payload
     */
    public function normalize(
        array $payload,
        ClarityRequest $request,
        ?DateTimeImmutable $collectedAt = null,
    ): NormalizedClarityData {
        $collectedAt ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $collectedAt = $collectedAt->setTimezone(new DateTimeZone('UTC'));
        $periodEnd = $collectedAt;
        $periodStart = $periodEnd->modify('-'.$request->numOfDays.' days');
        $metrics = [];
        $providerMetrics = [];
        $rowCount = 0;

        foreach ($payload as $metricGroup) {
            if (! is_array($metricGroup)
                || ! is_string($metricGroup['metricName'] ?? null)
                || trim($metricGroup['metricName']) === ''
                || ! is_array($metricGroup['information'] ?? null)
                || ! array_is_list($metricGroup['information'])) {
                throw new ClarityResponseException('Clarity returned an invalid metric group.');
            }

            $metricName = trim($metricGroup['metricName']);

            foreach ($metricGroup['information'] as $row) {
                $rowCount++;

                if ($rowCount > 1000) {
                    throw new ClarityResponseException(
                        'Clarity returned more than its documented maximum of 1,000 rows.',
                    );
                }

                if (! is_array($row) || array_is_list($row)) {
                    throw new ClarityNormalizationException(
                        sprintf('Clarity metric group %s contains an invalid row.', $metricName),
                    );
                }

                $dimensions = $this->dimensions($row, $request);
                $pageUrl = $this->pageUrl($row, $request);
                $pageTitle = $this->pageTitle($row);
                $scopeKey = $pageUrl === null ? 'global' : 'page:'.hash('sha256', $pageUrl);
                $numericFields = 0;

                foreach ($row as $field => $rawValue) {
                    if ($this->isDimensionField((string) $field, $request) || $field === 'Page Title') {
                        continue;
                    }

                    $value = $this->numericValue($rawValue);

                    if ($value === null) {
                        continue;
                    }

                    $numericFields++;
                    $metricKey = $this->metricKey($metricName, (string) $field);
                    $details = [
                        'metric_name' => $metricName,
                        'metric_field' => (string) $field,
                    ];

                    if ($dimensions !== []) {
                        $details['dimensions'] = $dimensions;
                    }

                    if (in_array($metricKey, self::PROVIDER_ONLY_METRICS, true)) {
                        $providerMetrics[] = new NormalizedProviderMetric(
                            metricKey: $metricKey,
                            value: $value,
                            dimensionType: $dimensions === [] ? 'overall' : 'breakdown',
                            dimensionKey: $this->dimensionKey($dimensions),
                            providerMetricName: $metricName,
                            providerMetricField: (string) $field,
                            details: $details,
                        );

                        continue;
                    }

                    $metrics[] = new NormalizedMetric(
                        metricKey: $metricKey,
                        value: $value,
                        dimensionType: $dimensions === [] ? 'overall' : 'breakdown',
                        dimensionKey: $this->dimensionKey($dimensions),
                        dimensionLabel: $this->dimensionLabel($dimensions),
                        scopeKey: $scopeKey,
                        pageUrl: $pageUrl,
                        pageTitle: $pageTitle,
                        providerMetricName: $metricName,
                        providerMetricField: (string) $field,
                        providerDetails: $details,
                    );
                }

                if ($numericFields === 0) {
                    throw new ClarityNormalizationException(
                        sprintf('Clarity metric group %s contains no numeric metric value.', $metricName),
                    );
                }
            }
        }

        return new NormalizedClarityData(
            metrics: $metrics,
            providerMetrics: $providerMetrics,
            observationWindowDays: $request->numOfDays,
            periodStart: $periodStart,
            periodEnd: $periodEnd,
            collectedAt: $collectedAt,
            rowCount: $rowCount,
        );
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, string>
     */
    private function dimensions(array $row, ClarityRequest $request): array
    {
        $dimensions = [];

        foreach ($request->dimensions as $dimension) {
            $value = $row[$dimension] ?? null;

            if (! is_scalar($value) || trim((string) $value) === '') {
                throw new ClarityNormalizationException(
                    sprintf('Clarity response row is missing dimension %s.', $dimension),
                );
            }

            $dimensions[$this->canonicalDimension($dimension)] = trim((string) $value);
        }

        return $dimensions;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function pageUrl(array $row, ClarityRequest $request): ?string
    {
        if (! in_array('URL', $request->dimensions, true)) {
            return null;
        }

        $url = $row['URL'] ?? null;

        if (! is_string($url) || trim($url) === '') {
            throw new ClarityNormalizationException('Clarity URL dimension is empty.');
        }

        return $this->canonicalUrl($url);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function pageTitle(array $row): ?string
    {
        return is_scalar($row['Page Title'] ?? null) && trim((string) $row['Page Title']) !== ''
            ? trim((string) $row['Page Title'])
            : null;
    }

    private function canonicalUrl(string $url): string
    {
        $url = trim($url);
        $parts = parse_url($url);

        if ($parts === false) {
            throw new ClarityNormalizationException('Clarity returned an invalid URL dimension.');
        }

        if (isset($parts['scheme'], $parts['host'])) {
            return $parts['scheme'].'://'.$parts['host'].($parts['path'] ?? '/');
        }

        return explode('#', explode('?', $url, 2)[0], 2)[0] ?: '/';
    }

    private function isDimensionField(string $field, ClarityRequest $request): bool
    {
        return in_array($field, $request->dimensions, true);
    }

    private function canonicalDimension(string $dimension): string
    {
        return match ($dimension) {
            'Country/Region' => 'country',
            default => Str::snake($dimension),
        };
    }

    /**
     * @param array<string, string> $dimensions
     */
    private function dimensionKey(array $dimensions): string
    {
        if ($dimensions === []) {
            return 'overall';
        }

        return implode('|', array_map(
            static fn (string $key, string $value): string => $key.'='.trim($value),
            array_keys($dimensions),
            $dimensions,
        ));
    }

    /**
     * @param array<string, string> $dimensions
     */
    private function dimensionLabel(array $dimensions): ?string
    {
        return $dimensions === [] ? null : implode(' / ', array_values($dimensions));
    }

    private function numericValue(mixed $value): int|float|null
    {
        if (is_int($value) || is_float($value)) {
            return is_finite((float) $value) ? $value : null;
        }

        if (! is_string($value) || trim($value) === '' || ! is_numeric(trim($value))) {
            return null;
        }

        $value = trim($value);

        return preg_match('/^-?\d+$/', $value) === 1 ? (int) $value : (float) $value;
    }

    private function metricKey(string $metricName, string $field): string
    {
        $fieldKey = Str::snake($field);
        $aliases = [
            'total_session_count' => 'sessions',
            'session_count' => 'sessions',
            'total_bot_session_count' => 'bot_sessions',
            'distant_user_count' => 'unique_visitors',
            'unique_user_count' => 'unique_visitors',
            'unique_visitor_count' => 'unique_visitors',
            'page_view_count' => 'pageviews',
            'pageviews' => 'pageviews',
            'views' => 'pageviews',
            'engagement_time_seconds' => 'engagement_time',
            'pages_per_session_percentage' => 'pages_per_session',
            'new_visitor_count' => 'new_visitors',
            'returning_visitor_count' => 'returning_visitors',
            'bounce_rate_percentage' => 'bounce_rate',
        ];

        if (isset($aliases[$fieldKey])) {
            return $aliases[$fieldKey];
        }

        $metricKey = Str::snake($metricName);

        return $fieldKey === 'metric_value' ? $metricKey : $fieldKey;
    }
}
