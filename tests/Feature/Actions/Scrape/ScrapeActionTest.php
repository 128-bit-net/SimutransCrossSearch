<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\Scrape;

use App\Actions\Scrape\HandlerInterface;
use App\Actions\Scrape\Portal\Handler;
use App\Actions\Scrape\ScrapeAction;
use App\Enums\SiteName;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Monolog\LogRecord;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tests\Feature\TestCase;

final class ScrapeActionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
    }

    public function test_invokes_handlers_for_all_sites_when_null_provided(): void
    {
        Http::fake([
            'https://japanese.simutrans.com?cmd=list' => Http::response(
                '<html><body><div id="body"><ul><li><a href="./?Addon128/Aircrafts">Aircrafts</a></li></ul></div></body></html>',
                200
            ),
            'https://wikiwiki.jp/twitrans?cmd=list' => Http::response(
                '<html><body><div id="content"><ul><li><a href="/twitrans/addon/pak64/train1">train1</a></li></ul></div></body></html>',
                200
            ),
            '*' => Http::response('<html><body></body></html>', 200),
        ]);

        // Mock PortalHandler to avoid database queries in CI where the portal connection is unmigrated
        $this->app->bind(Handler::class, fn (): HandlerInterface => new class implements HandlerInterface
        {
            public function __invoke(LoggerInterface $logger): void {}
        });

        $scrapeAction = $this->scrapeActionWithoutPause();
        $scrapeAction(null, new NullLogger);

        // Verify JapanHandler was invoked by checking its specific HTTP request
        Http::assertSent(fn ($request): bool => str_contains((string) $request->url(), 'japanese.simutrans.com'));
        // Verify TwitransHandler was invoked
        Http::assertSent(fn ($request): bool => str_contains((string) $request->url(), 'wikiwiki.jp/twitrans'));
    }

    public function test_invokes_specific_handler_when_site_provided(): void
    {
        Http::fake([
            'https://japanese.simutrans.com?cmd=list' => Http::response(
                '<html><body><div id="body"><ul><li><a href="./?Addon128/Aircrafts">Aircrafts</a></li></ul></div></body></html>',
                200
            ),
            '*' => Http::response('<html><body></body></html>', 200),
        ]);

        $scrapeAction = app(ScrapeAction::class);
        $scrapeAction(SiteName::Japan, new NullLogger);

        Http::assertSent(fn ($request): bool => str_contains((string) $request->url(), 'japanese.simutrans.com'));
        Http::assertNotSent(fn ($request): bool => str_contains((string) $request->url(), 'wikiwiki.jp/twitrans'));
    }

    public function test_paused_site_is_skipped_only_when_no_site_is_given(): void
    {
        $invoked = [];
        foreach (['Japan', 'Twitrans', 'Portal'] as $site) {
            $handler = \Mockery::mock(HandlerInterface::class);
            $handler->shouldReceive('__invoke')->andReturnUsing(function () use (&$invoked, $site): void {
                $invoked[] = $site;
            });
            $this->app->instance(sprintf('App\Actions\Scrape\%s\Handler', $site), $handler);
        }

        app(ScrapeAction::class)(null, new NullLogger);
        $this->assertSame(['Japan', 'Portal'], $invoked);

        app(ScrapeAction::class)(SiteName::Twitrans, new NullLogger);
        $this->assertSame(['Japan', 'Portal', 'Twitrans'], $invoked);
    }

    public function test_one_site_failure_does_not_stop_other_sites(): void
    {
        Http::fake([
            'https://japanese.simutrans.com?cmd=list' => fn (): never => throw new ConnectionException('connection failed'),
            'https://wikiwiki.jp/twitrans?cmd=list' => Http::response(
                '<html><body><div id="content"><ul><li><a href="/twitrans/addon/pak64/train1">train1</a></li></ul></div></body></html>',
                200
            ),
            '*' => Http::response('<html><body></body></html>', 200),
        ]);

        // Mock PortalHandler to avoid database queries in CI where the portal connection is unmigrated
        $this->app->bind(Handler::class, fn (): HandlerInterface => new class implements HandlerInterface
        {
            public function __invoke(LoggerInterface $logger): void {}
        });

        $scrapeAction = $this->scrapeActionWithoutPause();

        // Japan's list fetch fails entirely, but Twitrans must still run before
        // the failure is rethrown so the caller (ScrapeCommand) can still
        // report()/exit non-zero/skip the last_crawl cache update.
        try {
            $scrapeAction(null, new NullLogger);
            $this->fail('Expected ConnectionException was not thrown.');
        } catch (ConnectionException) {
            // expected
        }

        Http::assertNotSent(fn ($request): bool => str_contains((string) $request->url(), 'japanese.simutrans.com/index.php'));
        Http::assertSent(fn ($request): bool => str_contains((string) $request->url(), 'wikiwiki.jp/twitrans'));
    }

    public function test_every_failed_site_is_reported_when_multiple_sites_fail(): void
    {
        $exceptionHandlerFake = Exceptions::fake();

        Http::fake([
            'https://japanese.simutrans.com?cmd=list' => Http::response('forbidden', 403),
            'https://wikiwiki.jp/twitrans?cmd=list' => Http::response('not found', 404),
        ]);

        $this->app->bind(Handler::class, fn (): HandlerInterface => new class implements HandlerInterface
        {
            public function __invoke(LoggerInterface $logger): void {}
        });

        // 1件目(403)は呼び出し元が report() するので投げ直され、2件目(404)はここで report() される。
        $this->assertThrows(
            fn () => $this->scrapeActionWithoutPause()(null, new NullLogger),
            fn (RequestException $requestException): bool => $requestException->response->status() === 403,
        );

        $exceptionHandlerFake->assertReportedCount(1);
        $exceptionHandlerFake->assertReported(fn (RequestException $requestException): bool => $requestException->response->status() === 404);
    }

    public function test_first_failure_is_rethrown_even_when_reporting_the_others_fails(): void
    {
        // Discord への通知が失敗したときは、report() 自体が例外を投げる。
        $mock = \Mockery::mock(ExceptionHandler::class);
        $mock->shouldReceive('report')->twice()->andThrow(new \RuntimeException('discord is down'));
        $this->app->instance(ExceptionHandler::class, $mock);

        foreach (['Japan', 'Twitrans', 'Portal'] as $site) {
            $handler = \Mockery::mock(HandlerInterface::class);
            $handler->shouldReceive('__invoke')->once()->andThrow(new \RuntimeException($site.' is broken'));
            $this->app->instance(sprintf('App\Actions\Scrape\%s\Handler', $site), $handler);
        }

        $testHandler = new TestHandler;

        $this->assertThrows(
            fn () => $this->scrapeActionWithoutPause()(null, new Logger('test', [$testHandler])),
            \RuntimeException::class,
            'Japan is broken',
        );

        $notReported = array_filter($testHandler->getRecords(), fn (LogRecord $logRecord): bool => $logRecord->message === 'report failed');
        $this->assertCount(2, $notReported);
    }

    /**
     * 複数サイトの扱いを確かめるテストが、どのサイトを止めているかに左右されないようにする。
     */
    private function scrapeActionWithoutPause(): ScrapeAction
    {
        return app(ScrapeAction::class, ['pausedSites' => []]);
    }
}
