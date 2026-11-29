<?php

namespace Nishtman\LaravelInsights\Tests\Unit;

use Nishtman\LaravelInsights\Exceptions\PostHogConfigurationException;
use Nishtman\LaravelInsights\Models\ProviderInstance;
use Nishtman\LaravelInsights\Models\Website;
use Nishtman\LaravelInsights\Providers\PostHog\PostHogConnection;
use Nishtman\LaravelInsights\Providers\PostHog\Query\PostHogPresetCatalog;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PostHogPresetTest extends TestCase
{
    #[Test]
    public function it_discovers_the_built_in_presets_and_their_output_fields(): void
    {
        $definitions = (new PostHogPresetCatalog())->all();

        self::assertSame([
            'overall_traffic',
            'new_returning_visitors',
            'most_visited_pages',
            'utm_performance',
        ], array_map(static fn ($definition): string => $definition->id, $definitions));
        self::assertSame(
            ['total_pageviews', 'unique_visitors', 'total_sessions', 'pages_per_session'],
            $definitions[0]->fields,
        );
        self::assertSame(
            ['utm_source', 'utm_medium', 'utm_campaign', 'unique_visitors', 'sessions'],
            $definitions[3]->fields,
        );
    }

    #[Test]
    public function it_escapes_the_configured_website_host_in_preset_queries(): void
    {
        $connection = $this->connection(["customer's.example"]);
        $request = (new PostHogPresetCatalog())->all()[0]->request($connection);

        self::assertStringContainsString("properties.\$host = 'customer\\'s.example'", $request->query);
        self::assertStringNotContainsString("customer's.example'\n", $request->query);
        self::assertStringContainsString('INTERVAL 1 DAY', $request->query);
    }

    #[Test]
    public function it_requires_website_context_for_presets(): void
    {
        $this->expectException(PostHogConfigurationException::class);

        (new PostHogPresetCatalog())->all()[0]->request($this->connection([null]));
    }

    /**
     * @param array{0: string|null} $host
     */
    private function connection(array $host): PostHogConnection
    {
        $website = new Website(['key' => 'website_1']);
        $provider = new ProviderInstance(['identifier' => 'main']);

        return new PostHogConnection(
            website: $website,
            providerInstance: $provider,
            configuration: [
                'website_host' => $host[0],
                'collection' => ['period_days' => 1],
            ],
            instanceKey: 'main',
        );
    }
}
