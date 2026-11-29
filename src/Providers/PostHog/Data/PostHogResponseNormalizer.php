<?php

namespace Nishtman\LaravelInsights\Providers\PostHog\Data;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Str;
use Nishtman\LaravelInsights\Exceptions\PostHogNormalizationException;
use Nishtman\LaravelInsights\Exceptions\PostHogResponseException;
use Nishtman\LaravelInsights\Providers\PostHog\Http\PostHogRequest;

final class PostHogResponseNormalizer
{
    /**
     * @param array<string, mixed> $payload
     */
    public function normalize(
        array $payload,
        PostHogRequest $request,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        ?DateTimeImmutable $collectedAt = null,
        int $maxRows = 1000,
    ): NormalizedPostHogData {
        $collectedAt ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $collectedAt = $collectedAt->setTimezone(new DateTimeZone('UTC'));
        $periodStart = $periodStart->setTimezone(new DateTimeZone('UTC'));
        $periodEnd = $periodEnd->setTimezone(new DateTimeZone('UTC'));

        if ($maxRows < 1) {
            throw new PostHogNormalizationException('The PostHog maximum row count must be positive.');
        }

        $columns = $this->columns($payload);
        $rows = $payload['results'] ?? null;

        if (! is_array($rows) || ! array_is_list($rows)) {
            throw new PostHogResponseException('PostHog returned an invalid Query API results structure.');
        }

        if (count($rows) > $maxRows) {
            throw new PostHogResponseException(
                sprintf('PostHog returned more than the configured maximum of %d rows.', $maxRows),
            );
        }

        $metrics = [];
        $normalizedRows = [];

        foreach ($rows as $rowIndex => $row) {
            $associativeRow = $this->row($row, $columns, $rowIndex);
            $dimensions = $this->dimensions($associativeRow);
            $numericMetricCount = 0;

            foreach ($associativeRow as $field => $rawValue) {
                $metricKey = $this->metricKey((string) $field);

                if ($metricKey === null) {
                    continue;
                }

                $value = $this->numericValue($rawValue);

                if ($value === null) {
                    if ($rawValue !== null && $rawValue !== '') {
                        throw new PostHogNormalizationException(
                            sprintf('PostHog metric field %s contains a non-numeric value.', $field),
                        );
                    }

                    continue;
                }

                $numericMetricCount++;
                $metrics[] = $this->metric(
                    metricKey: $metricKey,
                    sourceField: (string) $field,
                    value: $value,
                    dimensions: $dimensions,
                    row: $associativeRow,
                    request: $request,
                );

                if ($metricKey === 'event_count' && ($this->value($associativeRow, ['event', 'event_name']) === '$pageview')) {
                    $metrics[] = $this->metric(
                        metricKey: 'pageviews',
                        sourceField: 'pageviews',
                        value: $value,
                        dimensions: $dimensions,
                        row: $associativeRow,
                        request: $request,
                    );
                }
            }

            if ($numericMetricCount === 0) {
                throw new PostHogNormalizationException(
                    sprintf('PostHog Query API row %d contains no supported numeric metric.', $rowIndex),
                );
            }

            $normalizedRows[] = $this->normalizedRow($associativeRow);
        }

        return new NormalizedPostHogData(
            metrics: $metrics,
            periodStart: $periodStart,
            periodEnd: $periodEnd,
            collectedAt: $collectedAt,
            rowCount: count($rows),
            columns: $columns,
            rows: $normalizedRows,
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @return list<string>
     */
    private function columns(array $payload): array
    {
        $columns = $payload['columns'] ?? null;

        if (! is_array($columns) || ! array_is_list($columns) || $columns === []) {
            throw new PostHogResponseException('PostHog returned no usable Query API columns.');
        }

        $validated = [];

        foreach ($columns as $column) {
            if (! is_string($column) || trim($column) === '') {
                throw new PostHogResponseException('PostHog returned an invalid Query API column name.');
            }

            $validated[] = $column;
        }

        return $validated;
    }

    /**
     * @param mixed $row
     * @param list<string> $columns
     * @return array<string, mixed>
     */
    private function row(mixed $row, array $columns, int $rowIndex): array
    {
        if (! is_array($row)) {
            throw new PostHogNormalizationException(
                sprintf('PostHog Query API row %d is not an array.', $rowIndex),
            );
        }

        if (! array_is_list($row)) {
            foreach ($columns as $column) {
                if (! array_key_exists($column, $row)) {
                    $row[$column] = null;
                }
            }

            return $row;
        }

        if (count($row) !== count($columns)) {
            throw new PostHogNormalizationException(
                sprintf('PostHog Query API row %d does not match the returned columns.', $rowIndex),
            );
        }

        return array_combine($columns, $row);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, string|null>
     */
    private function dimensions(array $row): array
    {
        $dimensions = [];

        foreach ($row as $field => $value) {
            if ($this->metricKey((string) $field) !== null || $this->isTechnicalField((string) $field)) {
                continue;
            }

            $key = $this->canonicalDimension((string) $field);

            if ($value === null || (is_string($value) && trim($value) === '')) {
                $dimensions[$key] = null;
                continue;
            }

            if (! is_scalar($value)) {
                throw new PostHogNormalizationException(
                    sprintf('PostHog dimension %s has an invalid value.', $field),
                );
            }

            $dimensions[$key] = trim((string) $value);
        }

        return $dimensions;
    }

    /**
     * @param array<string, string|null> $dimensions
     * @param array<string, mixed> $row
     */
    private function metric(
        string $metricKey,
        string $sourceField,
        int|float $value,
        array $dimensions,
        array $row,
        PostHogRequest $request,
    ): NormalizedPostHogMetric {
        $dimensionKey = $this->dimensionKey($dimensions);
        $pageUrl = $this->pageUrl($dimensions);

        return new NormalizedPostHogMetric(
            metricKey: $metricKey,
            value: $value,
            dimensionType: $dimensions === [] ? 'overall' : 'breakdown',
            dimensionKey: $dimensionKey,
            dimensionLabel: $this->dimensionLabel($dimensions),
            scopeKey: $pageUrl === null ? 'global' : 'page:'.hash('sha256', $pageUrl),
            pageUrl: $pageUrl,
            metadata: [
                'query_name' => $request->name,
                'query' => $request->query,
                'source_field' => $sourceField,
                'columns' => array_keys($row),
                'dimensions' => $dimensions,
            ],
        );
    }

    private function metricKey(string $field): ?string
    {
        return match (strtolower(trim($field))) {
            'event_count', 'count', 'count()' => 'event_count',
            'pageviews', 'page_views', 'page_view_count', 'views_count', 'total_pageviews' => 'pageviews',
            'unique_users', 'unique_visitors', 'distinct_users', 'count_distinct_users' => 'unique_users',
            'sessions', 'total_sessions' => 'sessions',
            'pages_per_session' => 'pages_per_session',
            'new_users', 'new_visitors' => 'new_visitors',
            'returning_users', 'returning_visitors' => 'returning_visitors',
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function normalizedRow(array $row): array
    {
        foreach ($row as $field => $value) {
            if ($this->metricKey((string) $field) === null || $value === null || $value === '') {
                continue;
            }

            $numeric = $this->numericValue($value);

            if ($numeric !== null) {
                $row[$field] = $numeric;
            }
        }

        return $row;
    }

    private function isTechnicalField(string $field): bool
    {
        return in_array(strtolower(trim($field)), ['period_start', 'period_end', 'date', 'timestamp'], true);
    }

    private function canonicalDimension(string $field): string
    {
        $field = trim($field);
        $field = ltrim($field, '$');

        return match (strtolower($field)) {
            'event_name' => 'event',
            'current_url', 'url' => 'url',
            'host' => 'host',
            'browser' => 'browser',
            'os', 'operating_system' => 'os',
            'device', 'device_type' => 'device',
            default => Str::snake($field),
        };
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string> $keys
     */
    private function value(array $row, array $keys): mixed
    {
        foreach ($keys as $key) {
            foreach ($row as $actual => $value) {
                if (strcasecmp((string) $actual, $key) === 0) {
                    return $value;
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, string|null> $dimensions
     */
    private function pageUrl(array $dimensions): ?string
    {
        $url = $dimensions['url'] ?? null;

        return $url === null || trim($url) === '' ? null : $url;
    }

    /**
     * @param array<string, string|null> $dimensions
     */
    private function dimensionKey(array $dimensions): string
    {
        if ($dimensions === []) {
            return 'overall';
        }

        return implode('|', array_map(
            static fn (string $key, ?string $value): string => $key.'='.($value === null ? '' : $value),
            array_keys($dimensions),
            array_values($dimensions),
        ));
    }

    /**
     * @param array<string, string|null> $dimensions
     */
    private function dimensionLabel(array $dimensions): ?string
    {
        $values = array_values(array_filter(
            $dimensions,
            static fn (?string $value): bool => $value !== null && $value !== '',
        ));

        return $values === [] ? null : implode(' / ', $values);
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
}
