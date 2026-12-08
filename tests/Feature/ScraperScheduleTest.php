<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class ScraperScheduleTest extends TestCase
{
    public function test_full_scrape_runs_in_background_without_overlapping(): void
    {
        $event = collect(app(Schedule::class)->events())->first(
            fn ($event): bool => str_contains($event->command ?? '', 'scraper:scrape --all --smart')
        );

        $this->assertNotNull($event, 'The full scraper schedule is missing.');
        $this->assertSame('* * * * *', $event->expression);
        $this->assertTrue($event->runInBackground);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_snapshot_history_pruning_runs_daily_without_overlapping(): void
    {
        $event = collect(app(Schedule::class)->events())->first(
            fn ($event): bool => str_contains($event->command ?? '', 'scraper:prune-snapshot-history')
        );

        $this->assertNotNull($event, 'The snapshot history pruning schedule is missing.');
        $this->assertSame('30 2 * * *', $event->expression);
        $this->assertTrue($event->runInBackground);
        $this->assertTrue($event->withoutOverlapping);
    }
}
