<?php

namespace Nishtman\LaravelInsights\Providers\PostHog\Query;

use Nishtman\LaravelInsights\Providers\PostHog\Data\PostHogCollectionResult;

final readonly class PostHogPresetResult
{
    public function __construct(
        public PostHogPresetDefinition $preset,
        public PostHogCollectionResult $collection,
    ) {
    }

    /**
     * Stable tabular rows using the aliases documented by the preset.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(): array
    {
        $rows = $this->collection->data?->rows ?? $this->collection->cachedRows ?? [];

        return array_map(function (array $row): array {
            foreach ($this->aliases() as $storedField => $outputField) {
                if (! array_key_exists($outputField, $row) && array_key_exists($storedField, $row)) {
                    $row[$outputField] = $row[$storedField];
                }
            }

            foreach ($this->preset->fields as $field) {
                $row[$field] ??= null;
            }

            return $row;
        }, $rows);
    }

    /**
     * Older PostHog snapshots predate source_field metadata and stored common
     * metric keys only. Keep those snapshots readable through preset aliases.
     *
     * @return array<string, string>
     */
    private function aliases(): array
    {
        return match ($this->preset->id) {
            'overall_traffic' => [
                'pageviews' => 'total_pageviews',
                'unique_users' => 'unique_visitors',
                'sessions' => 'total_sessions',
            ],
            'new_returning_visitors' => [
                'new_visitors' => 'new_users',
                'returning_visitors' => 'returning_users',
            ],
            'most_visited_pages' => [
                'pageviews' => 'views_count',
            ],
            'utm_performance' => [
                'unique_users' => 'unique_visitors',
            ],
            default => [],
        };
    }

    public function skipped(): bool
    {
        return $this->collection->skipped;
    }
}
