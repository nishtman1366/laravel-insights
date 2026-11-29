<?php

namespace Nishtman\LaravelInsights\Tests\Unit;

use Nishtman\LaravelInsights\Exceptions\ClarityInvalidRequestException;
use Nishtman\LaravelInsights\Providers\Clarity\Http\ClarityRequest;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ClarityRequestTest extends TestCase
{
    #[Test]
    public function it_builds_only_documented_query_parameters(): void
    {
        $request = new ClarityRequest(3, ['OS', 'Browser', 'URL']);

        self::assertSame([
            'numOfDays' => 3,
            'dimension1' => 'OS',
            'dimension2' => 'Browser',
            'dimension3' => 'URL',
        ], $request->parameters());
    }

    #[Test]
    public function it_rejects_an_unsupported_window(): void
    {
        $this->expectException(ClarityInvalidRequestException::class);

        new ClarityRequest(4);
    }

    #[Test]
    public function it_rejects_more_than_three_dimensions(): void
    {
        $this->expectException(ClarityInvalidRequestException::class);

        new ClarityRequest(1, ['OS', 'Browser', 'URL', 'Device']);
    }

    #[Test]
    public function it_rejects_an_unsupported_dimension(): void
    {
        $this->expectException(ClarityInvalidRequestException::class);

        new ClarityRequest(1, ['NotAClarityDimension']);
    }
}
