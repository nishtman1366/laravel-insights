<?php

namespace Nishtman\LaravelInsights\Providers\Clarity\Http;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Nishtman\LaravelInsights\Exceptions\ClarityAuthenticationException;
use Nishtman\LaravelInsights\Exceptions\ClarityAuthorizationException;
use Nishtman\LaravelInsights\Exceptions\ClarityConfigurationException;
use Nishtman\LaravelInsights\Exceptions\ClarityRateLimitException;
use Nishtman\LaravelInsights\Exceptions\ClarityResponseException;
use Nishtman\LaravelInsights\Exceptions\ClarityNetworkException;

final class ClarityClient
{
    public function __construct(
        private readonly Factory $http,
        private readonly Repository $config,
    ) {
    }

    /**
     * @param array<string, mixed> $instanceConfiguration
     * @return list<array<string, mixed>>
     */
    public function projectLiveInsights(
        array $instanceConfiguration,
        ClarityRequest $request,
    ): array {
        $configuration = $this->configuration($instanceConfiguration);
        $token = $configuration['token'] ?? null;

        if (! is_string($token) || trim($token) === '') {
            throw new ClarityConfigurationException(
                'The configured Clarity provider instance does not have an API token.',
            );
        }

        $url = $this->endpointUrl($configuration);
        $timeout = $this->positiveNumber($configuration['request']['timeout'] ?? null, 'timeout');
        $connectTimeout = $this->positiveNumber(
            $configuration['request']['connect_timeout'] ?? null,
            'connect_timeout',
        );

        try {
            $response = $this->http
                ->withToken($token)
                ->withHeaders(['Content-Type' => 'application/json'])
                ->acceptJson()
                ->timeout($timeout)
                ->connectTimeout($connectTimeout)
                ->get($url, $request->parameters());
        } catch (ConnectionException $exception) {
            throw new ClarityNetworkException(
                'The Clarity API could not be reached.',
                previous: $exception,
            );
        }

        if ($response->status() === 401) {
            throw new ClarityAuthenticationException('Clarity rejected the configured API token.');
        }

        if ($response->status() === 403) {
            throw new ClarityAuthorizationException('The configured Clarity token is not authorized.');
        }

        if ($response->status() === 429) {
            throw new ClarityRateLimitException('Clarity rejected the request because the daily limit was reached.');
        }

        if ($response->failed()) {
            throw new ClarityResponseException(
                sprintf('Clarity returned an unexpected HTTP status (%d).', $response->status()),
            );
        }

        $payload = $response->json();

        if (! is_array($payload) || ! array_is_list($payload)) {
            throw new ClarityResponseException('Clarity returned an invalid JSON response structure.');
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $instanceConfiguration
     * @return array<string, mixed>
     */
    private function configuration(array $instanceConfiguration): array
    {
        $defaults = $this->config->get('laravel-insights.providers.clarity', []);

        if (! is_array($defaults)) {
            $defaults = [];
        }

        return $this->mergeConfiguration($defaults, $instanceConfiguration);
    }

    /**
     * Environment variables that are not set resolve to null. Null instance
     * overrides should not erase package-level transport defaults.
     *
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

    /**
     * @param array<string, mixed> $configuration
     */
    private function endpointUrl(array $configuration): string
    {
        $host = $configuration['host'] ?? null;
        $endpoint = $configuration['endpoints']['project_live_insights'] ?? null;

        if (! is_string($host) || trim($host) === '' || ! is_string($endpoint) || trim($endpoint) === '') {
            throw new ClarityConfigurationException(
                'The configured Clarity API host and project-live-insights endpoint are required.',
            );
        }

        if (filter_var($endpoint, FILTER_VALIDATE_URL)) {
            return $endpoint;
        }

        return rtrim($host, '/').'/'.ltrim($endpoint, '/');
    }

    private function positiveNumber(mixed $value, string $name): float
    {
        if (! is_int($value) && ! is_float($value) && ! (is_string($value) && is_numeric($value))) {
            throw new ClarityConfigurationException(
                sprintf('The Clarity request %s must be a positive number.', $name),
            );
        }

        $number = (float) $value;

        if ($number <= 0) {
            throw new ClarityConfigurationException(
                sprintf('The Clarity request %s must be a positive number.', $name),
            );
        }

        return $number;
    }
}
