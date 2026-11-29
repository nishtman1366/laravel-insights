<?php

namespace Nishtman\LaravelInsights\Providers\PostHog\Http;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Nishtman\LaravelInsights\Exceptions\PostHogAuthenticationException;
use Nishtman\LaravelInsights\Exceptions\PostHogAuthorizationException;
use Nishtman\LaravelInsights\Exceptions\PostHogConfigurationException;
use Nishtman\LaravelInsights\Exceptions\PostHogNetworkException;
use Nishtman\LaravelInsights\Exceptions\PostHogRateLimitException;
use Nishtman\LaravelInsights\Exceptions\PostHogResponseException;

final class PostHogClient
{
    public function __construct(
        private readonly Factory $http,
        private readonly Repository $config,
    ) {
    }

    /**
     * @param array<string, mixed> $instanceConfiguration
     * @return array<string, mixed>
     */
    public function query(array $instanceConfiguration, PostHogRequest $request): array
    {
        $configuration = $this->configuration($instanceConfiguration);
        $token = $configuration['token'] ?? null;
        $projectId = $configuration['project_id'] ?? null;

        if (! is_string($token) || trim($token) === '') {
            throw new PostHogConfigurationException(
                'The configured PostHog provider instance does not have an API token.',
            );
        }

        if (! is_string($projectId) || trim($projectId) === '') {
            throw new PostHogConfigurationException(
                'The configured PostHog provider instance does not have a project ID.',
            );
        }

        $url = $this->endpointUrl($configuration, $projectId);
        $timeout = $this->positiveNumber($configuration['request']['timeout'] ?? null, 'timeout');
        $connectTimeout = $this->positiveNumber(
            $configuration['request']['connect_timeout'] ?? null,
            'connect_timeout',
        );

        try {
            $response = $this->http
                ->withToken($token)
                ->asJson()
                ->acceptJson()
                ->timeout($timeout)
                ->connectTimeout($connectTimeout)
                ->post($url, $request->payload());
        } catch (ConnectionException $exception) {
            throw new PostHogNetworkException(
                'The PostHog Query API could not be reached.',
                previous: $exception,
            );
        }

        if ($response->status() === 401) {
            throw new PostHogAuthenticationException('PostHog rejected the configured API token.');
        }

        if ($response->status() === 403) {
            throw new PostHogAuthorizationException(
                'The configured PostHog token is not authorized to execute this query.',
            );
        }

        if ($response->status() === 429) {
            throw new PostHogRateLimitException('PostHog rate-limited the Query API request.');
        }

        if ($response->failed()) {
            throw new PostHogResponseException(
                sprintf('PostHog returned an unexpected HTTP status (%d).', $response->status()),
            );
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            throw new PostHogResponseException('PostHog returned an invalid JSON response.');
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $instanceConfiguration
     * @return array<string, mixed>
     */
    private function configuration(array $instanceConfiguration): array
    {
        $defaults = $this->config->get('laravel-insights.providers.posthog', []);

        return $this->mergeConfiguration(
            is_array($defaults) ? $defaults : [],
            $instanceConfiguration,
        );
    }

    /**
     * @param array<string, mixed> $configuration
     */
    private function endpointUrl(array $configuration, string $projectId): string
    {
        $host = $configuration['host'] ?? null;
        $endpoint = $configuration['endpoints']['query'] ?? null;

        if (! is_string($host) || trim($host) === '' || ! is_string($endpoint) || trim($endpoint) === '') {
            throw new PostHogConfigurationException(
                'The configured PostHog API host and Query API endpoint are required.',
            );
        }

        $endpoint = str_replace('{project_id}', rawurlencode($projectId), $endpoint);

        if (filter_var($endpoint, FILTER_VALIDATE_URL)) {
            return $endpoint;
        }

        return rtrim($host, '/').'/'.ltrim($endpoint, '/');
    }

    private function positiveNumber(mixed $value, string $name): float
    {
        if (! is_int($value) && ! is_float($value) && ! (is_string($value) && is_numeric($value))) {
            throw new PostHogConfigurationException(
                sprintf('The PostHog request %s must be a positive number.', $name),
            );
        }

        $number = (float) $value;

        if ($number <= 0) {
            throw new PostHogConfigurationException(
                sprintf('The PostHog request %s must be a positive number.', $name),
            );
        }

        return $number;
    }

    /**
     * @param array<string, mixed> $defaults
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function mergeConfiguration(array $defaults, array $overrides): array
    {
        foreach ($overrides as $key => $value) {
            if ($value === null) {
                continue;
            }

            if (is_array($value) && is_array($defaults[$key] ?? null)) {
                $defaults[$key] = $this->mergeConfiguration($defaults[$key], $value);
            } else {
                $defaults[$key] = $value;
            }
        }

        return $defaults;
    }
}
