<?php

namespace Nishtman\LaravelInsights\Providers\PostHog\Http;

use Nishtman\LaravelInsights\Exceptions\PostHogInvalidRequestException;

final readonly class PostHogRequest
{
    public function __construct(
        public string $query,
        public string $name = 'laravel-insights-event-counts',
    ) {
        if (trim($query) === '') {
            throw new PostHogInvalidRequestException('The PostHog HogQL query must not be empty.');
        }

        if (trim($name) === '') {
            throw new PostHogInvalidRequestException('The PostHog query name must not be empty.');
        }
    }

    /**
     * The Query API accepts a query object. Keep this payload deliberately
     * small so unsupported query parameters cannot accidentally be sent.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'query' => [
                'kind' => 'HogQLQuery',
                'query' => $this->query,
                'name' => $this->name,
            ],
        ];
    }
}
