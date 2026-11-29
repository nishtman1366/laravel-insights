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
}
