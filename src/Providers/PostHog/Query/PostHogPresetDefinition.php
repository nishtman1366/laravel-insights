<?php

namespace Nishtman\LaravelInsights\Providers\PostHog\Query;

use Nishtman\LaravelInsights\Exceptions\PostHogConfigurationException;
use Nishtman\LaravelInsights\Providers\PostHog\Http\PostHogRequest;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogConnection;

final readonly class PostHogPresetDefinition
{
    /**
     * @param list<string> $fields
     * @param list<string> $limitations
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $description,
        public array $fields,
        public array $limitations,
        private string $queryTemplate,
    ) {
    }

    public function request(PostHogConnection $connection): PostHogRequest
    {
        $websiteHost = $connection->configuration['website_host'] ?? null;

        if (! is_string($websiteHost) || trim($websiteHost) === '') {
            throw new PostHogConfigurationException(
                sprintf(
                    'PostHog preset %s requires a website host. Configure the project URL or the provider instance website_host.',
                    $this->id,
                ),
            );
        }

        $periodDays = $connection->configuration['collection']['period_days'] ?? 1;

        if (! is_int($periodDays) && ! (is_string($periodDays) && ctype_digit($periodDays))) {
            throw new PostHogConfigurationException(
                'The PostHog collection period_days must be a positive integer.',
            );
        }

        $periodDays = (int) $periodDays;

        if ($periodDays < 1 || $periodDays > 31) {
            throw new PostHogConfigurationException(
                'The PostHog collection period_days must be between 1 and 31.',
            );
        }

        $query = str_replace(
            ['{{host}}', '{{period_days}}'],
            [HogQL::string(trim($websiteHost)), (string) $periodDays],
            $this->queryTemplate,
        );

        return new PostHogRequest($query, 'laravel-insights.preset.'.$this->id);
    }
}
