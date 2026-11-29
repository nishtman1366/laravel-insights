<?php

namespace Nishtman\LaravelInsights\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Nishtman\LaravelInsights\Exceptions\PostHogNormalizationException;
use Nishtman\LaravelInsights\Exceptions\PostHogResponseException;
use Nishtman\LaravelInsights\Providers\PostHog\Data\PostHogResponseNormalizer;
use Nishtman\LaravelInsights\Providers\PostHog\Http\PostHogRequest;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PostHogResponseNormalizerTest extends TestCase
{
    #[Test]
    public function it_normalizes_event_counts_pageviews_and_dimensions(): void
    {
        $data = (new PostHogResponseNormalizer())->normalize(
            payload: [
                'columns' => ['event', '$current_url', 'event_count', 'unique_users'],
                'results' => [
                    ['$pageview', 'https://example.test/home', '12', 8],
                    ['signup', null, 3, null],
                ],
            ],
            request: new PostHogRequest('SELECT ...'),
            periodStart: new DateTimeImmutable('2026-01-03 12:00:00', new DateTimeZone('UTC')),
            periodEnd: new DateTimeImmutable('2026-01-04 12:00:00', new DateTimeZone('UTC')),
            collectedAt: new DateTimeImmutable('2026-01-04 12:00:00', new DateTimeZone('UTC')),
        );

        self::assertCount(4, $data->metrics);
        self::assertSame('event_count', $data->metrics[0]->metricKey);
        self::assertSame(12, $data->metrics[0]->value);
        self::assertSame('pageviews', $data->metrics[1]->metricKey);
        self::assertSame('https://example.test/home', $data->metrics[1]->pageUrl);
        self::assertSame('unique_users', $data->metrics[2]->metricKey);
        self::assertStringContainsString('url=https://example.test/home', $data->metrics[0]->dimensionKey);
        self::assertStringContainsString('event=signup', $data->metrics[3]->dimensionKey);
        self::assertSame(2, $data->rowCount);
    }

    #[Test]
    public function it_preserves_null_and_empty_dimensions_without_inventing_values(): void
    {
        $data = (new PostHogResponseNormalizer())->normalize(
            [
                'columns' => ['event', 'current_url', 'event_count', 'browser'],
                'results' => [
                    ['signup', null, 3, ''],
                    ['purchase', '', '4', null],
                ],
            ],
            new PostHogRequest('SELECT ...'),
            new DateTimeImmutable('2026-01-03 00:00:00', new DateTimeZone('UTC')),
            new DateTimeImmutable('2026-01-04 00:00:00', new DateTimeZone('UTC')),
        );

        self::assertCount(2, $data->metrics);
        self::assertStringNotContainsString('unknown', $data->metrics[0]->dimensionKey);
        self::assertStringNotContainsString('null', $data->metrics[0]->dimensionKey);
        self::assertStringContainsString('url=', $data->metrics[0]->dimensionKey);
    }

    #[Test]
    public function it_rejects_invalid_rows_and_non_numeric_metric_values(): void
    {
        $this->expectException(PostHogNormalizationException::class);

        (new PostHogResponseNormalizer())->normalize(
            ['columns' => ['event', 'event_count'], 'results' => [['signup', 'not-a-number']]],
            new PostHogRequest('SELECT ...'),
            new DateTimeImmutable(),
            new DateTimeImmutable(),
        );
    }

    #[Test]
    public function it_rejects_an_invalid_query_response_shape(): void
    {
        $this->expectException(PostHogResponseException::class);

        (new PostHogResponseNormalizer())->normalize(
            ['columns' => ['event'], 'results' => 'not-a-list'],
            new PostHogRequest('SELECT ...'),
            new DateTimeImmutable(),
            new DateTimeImmutable(),
        );
    }

    #[Test]
    public function it_preserves_preset_output_aliases_and_empty_results(): void
    {
        $normalizer = new PostHogResponseNormalizer();
        $request = new PostHogRequest('SELECT ...');
        $start = new DateTimeImmutable('2026-01-03 00:00:00', new DateTimeZone('UTC'));
        $end = new DateTimeImmutable('2026-01-04 00:00:00', new DateTimeZone('UTC'));

        $empty = $normalizer->normalize(
            ['columns' => ['page_path', 'views_count', 'unique_users'], 'results' => []],
            $request,
            $start,
            $end,
        );
        self::assertSame([], $empty->rows);
        self::assertSame([], $empty->metrics);

        $data = $normalizer->normalize(
            [
                'columns' => ['page_path', 'views_count', 'unique_users'],
                'results' => [['/home', '10', '7']],
            ],
            $request,
            $start,
            $end,
        );

        self::assertSame([
            'page_path' => '/home',
            'views_count' => 10,
            'unique_users' => 7,
        ], $data->rows[0]);
        self::assertSame('pageviews', $data->metrics[0]->metricKey);
        self::assertSame('unique_users', $data->metrics[1]->metricKey);
    }
}
