<?php

namespace Nishtman\LaravelInsights\Providers\Clarity\Http;

use Nishtman\LaravelInsights\Exceptions\ClarityInvalidRequestException;

final class ClarityRequest
{
    /**
     * @var list<string>
     */
    public const SUPPORTED_DIMENSIONS = [
        'Browser',
        'Device',
        'Country/Region',
        'OS',
        'Source',
        'Medium',
        'Campaign',
        'Channel',
        'URL',
    ];

    public readonly int $numOfDays;

    /**
     * @var list<string>
     */
    public readonly array $dimensions;

    /**
     * @param int|string $numOfDays
     * @param list<string> $dimensions
     */
    public function __construct(int|string $numOfDays = 1, array $dimensions = [])
    {
        if (is_string($numOfDays) && ctype_digit($numOfDays)) {
            $numOfDays = (int) $numOfDays;
        }

        if (! is_int($numOfDays) || ! in_array($numOfDays, [1, 2, 3], true)) {
            throw new ClarityInvalidRequestException(
                'Clarity numOfDays must be one of: 1, 2, or 3.',
            );
        }

        if (count($dimensions) > 3) {
            throw new ClarityInvalidRequestException(
                'Clarity requests may contain no more than three dimensions.',
            );
        }

        $validatedDimensions = [];

        foreach ($dimensions as $dimension) {
            if (! is_string($dimension) || ! in_array($dimension, self::SUPPORTED_DIMENSIONS, true)) {
                throw new ClarityInvalidRequestException(
                    sprintf('Unsupported Clarity dimension: %s.', is_scalar($dimension) ? (string) $dimension : 'invalid'),
                );
            }

            if (in_array($dimension, $validatedDimensions, true)) {
                throw new ClarityInvalidRequestException(
                    sprintf('Clarity dimension may not be repeated: %s.', $dimension),
                );
            }

            $validatedDimensions[] = $dimension;
        }

        $this->numOfDays = $numOfDays;
        $this->dimensions = $validatedDimensions;
    }

    /**
     * @return array<string, int|string>
     */
    public function parameters(): array
    {
        $parameters = ['numOfDays' => $this->numOfDays];

        foreach ($this->dimensions as $index => $dimension) {
            $parameters['dimension'.($index + 1)] = $dimension;
        }

        return $parameters;
    }
}
