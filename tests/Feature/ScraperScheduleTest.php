<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class ScraperScheduleTest extends TestCase
{
    public function test_scheduler_runs_summary_only_scrape_in_background_without_overlapping(): void
    {
        $event = collect(app(Schedule::class)->events())->first(
            fn ($event): bool => str_contains($event->command ?? '', 'scraper:scrape --all')
        );

        $this->assertNotNull($event, 'The full scraper schedule is missing.');
        $this->assertSame('* * * * *', $event->expression);
        $this->assertTrue($event->runInBackground);
        $this->assertTrue($event->withoutOverlapping);
    }
}
