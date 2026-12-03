<?php

namespace Nishtman\LaravelInsights\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Nishtman\LaravelInsights\Exceptions\ClarityNormalizationException;
use Nishtman\LaravelInsights\Providers\Clarity\Data\ClarityResponseNormalizer;
use Nishtman\LaravelInsights\Providers\Clarity\Http\ClarityRequest;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ClarityResponseNormalizerTest extends TestCase
{
    #[Test]
    public function it_normalizes_common_and_provider_specific_metrics(): void
    {
        $data = (new ClarityResponseNormalizer())->normalize(
            [
                [
                    'metricName' => 'Traffic',
                    'information' => [
                        [
                            'totalSessionCount' => '12',
                            'Rage Click Count' => 3,
                            'URL' => 'https://example.test/products?id=42#details',
                            'Page Title' => 'Products',
                        ],
                    ],
                ],
            ],
            new ClarityRequest(3, ['URL']),
            new DateTimeImmutable('2026-01-04 12:00:00', new DateTimeZone('UTC')),
        );

        self::assertSame(3, $data->observationWindowDays);
        self::assertSame('2026-01-01 12:00:00', $data->periodStart->format('Y-m-d H:i:s'));
        self::assertSame('https://example.test/products', $data->metrics[0]->pageUrl);
        self::assertSame('sessions', $data->metrics[0]->metricKey);
        self::assertSame(12, $data->metrics[0]->value);
        self::assertSame('rage_click_count', $data->providerMetrics[0]->metricKey);
        self::assertSame(3, $data->providerMetrics[0]->value);
    }

    #[Test]
    public function it_canonicalizes_clarity_page_views_and_distinct_users(): void
    {
        $data = (new ClarityResponseNormalizer())->normalize(
            [[
                'metricName' => 'Traffic',
                'information' => [[
                    'Pages Views' => '14',
                    'Distinct User Count' => '9',
                ]],
            ]],
            new ClarityRequest(),
        );

        self::assertSame(['pageviews', 'unique_visitors'], array_map(
            static fn ($metric): string => $metric->metricKey,
            $data->metrics,
        ));
        self::assertSame([14, 9], array_map(
            static fn ($metric): int|float => $metric->value,
            $data->metrics,
        ));
    }

    #[Test]
    public function it_does_not_convert_invalid_values_to_zero(): void
    {
        $this->expectException(ClarityNormalizationException::class);

        (new ClarityResponseNormalizer())->normalize(
            [
                [
                    'metricName' => 'Traffic',
                    'information' => [['totalSessionCount' => 'not-a-number']],
                ],
            ],
            new ClarityRequest(),
        );
    }

    #[Test]
    public function it_matches_dimension_keys_case_insensitively(): void
    {
        $longUrl = 'https://example.test/'.str_repeat('%D9%85%D8%AD%D8%B5%D9%88%D9%84-', 35);
        $data = (new ClarityResponseNormalizer())->normalize(
            [[
                'metricName' => 'Traffic',
                'information' => [[
                    'Url' => $longUrl,
                    'source' => 'search',
                    'totalSessionCount' => '9',
                ]],
            ]],
            new ClarityRequest(1, ['URL', 'Source']),
        );

        self::assertSame(9, $data->metrics[0]->value);
        self::assertSame($longUrl, $data->metrics[0]->pageUrl);
        self::assertStringContainsString('url=', $data->metrics[0]->dimensionKey);
        self::assertStringContainsString('source=search', $data->metrics[0]->dimensionKey);
        self::assertGreaterThan(191, strlen($data->metrics[0]->dimensionKey));
    }

    #[Test]
    public function it_keeps_valid_metrics_when_dimensions_are_null_empty_or_missing(): void
    {
        $data = (new ClarityResponseNormalizer())->normalize(
            [[
                'metricName' => 'Traffic',
                'information' => [
                    ['URL' => null, 'Source' => '', 'totalSessionCount' => '3'],
                    ['totalSessionCount' => '4'],
                ],
            ]],
            new ClarityRequest(1, ['URL', 'Source', 'Campaign']),
        );

        self::assertCount(2, $data->metrics);
        self::assertNull($data->metrics[0]->pageUrl);
        self::assertStringNotContainsString('null', $data->metrics[0]->dimensionKey);
        self::assertStringNotContainsString('unknown', $data->metrics[1]->dimensionKey);
        self::assertStringContainsString('url=', $data->metrics[1]->dimensionKey);
        self::assertSame(7, array_sum(array_map(
            static fn ($metric): int|float => $metric->value,
            $data->metrics,
        )));
    }
}
