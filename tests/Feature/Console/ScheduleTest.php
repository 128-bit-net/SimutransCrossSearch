<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Process\Exceptions\ProcessFailedException;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\TestCase;

final class ScheduleTest extends TestCase
{
    /**
     * @return array<string,array{int}>
     */
    public static function scrapeExitCodes(): array
    {
        return ['収集が成功' => [0], '収集が失敗' => [1]];
    }

    #[DataProvider('scrapeExitCodes')]
    public function test_extract_runs_when_scrape_finishes(int $exitCode): void
    {
        Process::fake();

        $events = $this->eventsOf('app:scrape');
        $this->assertCount(1, $events);
        Process::assertNothingRan();
        $events[0]->finish($this->app, $exitCode);

        Process::assertRanTimes(fn (PendingProcess $pendingProcess): bool => is_string($pendingProcess->command)
            && str_ends_with($pendingProcess->command, ' app:extract')
            // 抽出は長くかかるので、途中で打ち切らない。
            && $pendingProcess->timeout === null
            && $pendingProcess->path === base_path());
    }

    public function test_extract_that_was_killed_is_not_silent(): void
    {
        Process::fake(['*' => Process::result(exitCode: 137)]);

        $this->expectException(ProcessFailedException::class);
        $this->eventsOf('app:scrape')[0]->finish($this->app, 0);
    }

    public function test_extract_has_no_time_of_its_own(): void
    {
        $this->assertSame([], $this->eventsOf('app:extract'));
    }

    /**
     * @return list<Event>
     */
    private function eventsOf(string $command): array
    {
        $events = array_filter(
            $this->app->make(Schedule::class)->events(),
            fn (Event $event): bool => str_contains((string) $event->command, $command),
        );

        return array_values($events);
    }
}
