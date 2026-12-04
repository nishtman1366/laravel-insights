<?php

namespace Nishtman\LaravelInsights\Console\Commands;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Console\Command;
use Nishtman\LaravelInsights\InsightsManager;
use Throwable;

final class AggregateUniqueVisitorsCommand extends Command
{
    protected $signature = 'insights:aggregate-unique-visitors
        {--days=1 : Number of previous local calendar days to aggregate}
        {--website= : Optional configured analytics website key}
        {--instance= : Optional PostHog instance identifier}
        {--start-date= : Inclusive local start date in Y-m-d format}
        {--end-date= : Inclusive local end date in Y-m-d format}';

    protected $description = 'Persist exact PostHog unique visitor aggregates for a date range.';

    public function handle(InsightsManager $insights): int
    {
        $startOption = $this->option('start-date');
        $endOption = $this->option('end-date');

        if (($startOption !== null) !== ($endOption !== null)) {
            $this->error('Both --start-date and --end-date must be provided together.');

            return self::INVALID;
        }

        if ($startOption === null) {
            $days = filter_var($this->option('days'), FILTER_VALIDATE_INT);
            if ($days === false || $days < 1) {
                $this->error('The --days option must be a positive integer.');

                return self::INVALID;
            }
        }

        $projects = config('laravel-insights.projects', []);
        if (! is_array($projects)) {
            $this->warn('No analytics projects are configured.');

            return self::SUCCESS;
        }

        $failed = 0;
        $processed = 0;

        foreach ($projects as $websiteKey => $project) {
            if ($this->option('website') !== null && (string) $websiteKey !== (string) $this->option('website')) {
                continue;
            }

            if (! is_array($project) || ($project['enabled'] ?? true) !== true) {
                continue;
            }

            $instances = $project['posthog'] ?? [];
            if (! is_array($instances)) {
                continue;
            }

            try {
                $timezone = $this->projectTimezone($project);
                [$start, $end] = $this->range($timezone, $startOption, $endOption);
            } catch (Throwable $exception) {
                $this->error(sprintf('%s: %s', (string) $websiteKey, $exception->getMessage()));
                $failed++;
                continue;
            }

            foreach ($instances as $instanceKey => $instance) {
                if ($this->option('instance') !== null && (string) $instanceKey !== (string) $this->option('instance')) {
                    continue;
                }

                if (! is_array($instance) || ($instance['enabled'] ?? true) !== true) {
                    continue;
                }

                $processed++;

                try {
                    $result = $insights->aggregateUniqueVisitors(
                        websiteKey: (string) $websiteKey,
                        instanceKey: (string) $instanceKey,
                        periodStart: $start,
                        periodEnd: $end,
                    );

                    if (! $result->available) {
                        $this->warn(sprintf(
                            '%s/%s [%s -> %s]: unavailable; no valid zero was stored.',
                            $websiteKey,
                            $instanceKey,
                            $start->format(DateTimeImmutable::ATOM),
                            $end->format(DateTimeImmutable::ATOM),
                        ));
                        continue;
                    }

                    $action = $result->queried
                        ? ($result->refreshed ? 'refreshed' : 'stored')
                        : 'reused';
                    $this->line(sprintf(
                        '%s/%s [%s -> %s]: %s unique visitors (%s)',
                        $websiteKey,
                        $instanceKey,
                        $start->format(DateTimeImmutable::ATOM),
                        $end->format(DateTimeImmutable::ATOM),
                        (string) $result->value,
                        $action,
                    ));
                } catch (Throwable $exception) {
                    $failed++;
                    $this->error(sprintf(
                        '%s/%s: %s',
                        $websiteKey,
                        $instanceKey,
                        $exception->getMessage(),
                    ));
                }
            }
        }

        $this->info(sprintf('Processed %d PostHog instance range(s); %d failed.', $processed, $failed));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @param array<string,mixed> $project */
    private function projectTimezone(array $project): DateTimeZone
    {
        $timezone = $project['timezone'] ?? config('laravel-insights.defaults.timezone', config('app.timezone', 'UTC'));

        return new DateTimeZone(is_string($timezone) ? $timezone : 'UTC');
    }

    /** @return array{0:DateTimeImmutable,1:DateTimeImmutable} */
    private function range(
        DateTimeZone $timezone,
        mixed $startOption,
        mixed $endOption,
    ): array {
        if ($startOption !== null && $endOption !== null) {
            $start = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $startOption, $timezone);
            $end = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $endOption, $timezone);

            if ($start === false || $end === false || $end < $start) {
                throw new \InvalidArgumentException('The date range must contain valid ordered Y-m-d dates.');
            }

            return [$start->setTime(0, 0, 0), $end->setTime(0, 0, 0)->modify('+1 day')];
        }

        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT);
        if ($days === false || $days < 1) {
            throw new \InvalidArgumentException('The --days option must be a positive integer.');
        }

        $today = new DateTimeImmutable('today', $timezone);

        return [$today->modify('-'.$days.' days'), $today];
    }
}
