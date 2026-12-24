<?php

declare(strict_types=1);

namespace Tests\Feature\Console\Commands\Pages;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Monolog\Handler\NullHandler;
use RuntimeException;
use Tests\Feature\TestCase;

final class ScrapeCommandTest extends TestCase
{
    private const string LAST_CRAWL = '2026-12-01 01:23:45';

    protected function setUp(): void
    {
        parent::setUp();

        config(['logging.channels.stdout' => ['driver' => 'monolog', 'handler' => NullHandler::class]]);
        Sleep::fake();
        Cache::put('last_crawl', self::LAST_CRAWL);
        $this->travelTo('2026-12-02 01:00:00');
    }

    public function test_example(): void
    {
        $testResponse = $this->get('/');

        $testResponse->assertStatus(200);
    }

    public function test_partial_failure_is_still_a_success(): void
    {
        Exceptions::fake();
        $this->fakeTwitrans(['Ok1', 'Ok2', 'Refused1']);

        $this->artisan('app:scrape', ['name' => 'twitrans'])->assertSuccessful();

        $this->assertSame('2026-12-02 01:00:00', Cache::get('last_crawl'));
        Exceptions::assertNothingReported();
    }

    public function test_mostly_failed_run_is_reported_and_does_not_update_last_crawl(): void
    {
        $exceptionHandlerFake = Exceptions::fake();
        $this->fakeTwitrans(['Ok1', 'Refused1', 'Refused2']);

        $this->artisan('app:scrape', ['name' => 'twitrans'])->assertFailed();

        $this->assertSame(self::LAST_CRAWL, Cache::get('last_crawl'));
        $exceptionHandlerFake->assertReportedCount(1);
        $exceptionHandlerFake->assertReported(fn (RuntimeException $runtimeException): bool => str_contains($runtimeException->getMessage(), 'twitrans: 収集の大半が失敗しました（成功 1 件、失敗 2 件'));
    }

    /**
     * @param  array<int,string>  $names
     */
    private function fakeTwitrans(array $names): void
    {
        $items = array_map(fn (string $name): string => sprintf('<li><a href="/twitrans/addon/pak64/%s">%s</a></li>', $name, $name), $names);

        Http::fake([
            'https://wikiwiki.jp/twitrans?cmd=list' => Http::response('<html><body><div id="content"><ul>'.implode('', $items).'</ul></div></body></html>'),
            'https://wikiwiki.jp/twitrans/addon/pak64/Ok*' => Http::response('<html><body>ok</body></html>'),
            '*' => Http::response('forbidden', 403),
        ]);
    }
}
