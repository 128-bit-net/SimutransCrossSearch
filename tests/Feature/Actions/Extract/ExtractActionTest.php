<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\Extract;

use App\Actions\Extract\ExtractAction;
use App\Actions\Extract\HandlerInterface;
use App\Actions\Extract\Japan\Handler;
use App\Enums\SiteName;
use Illuminate\Support\Facades\Exceptions;
use Psr\Log\NullLogger;
use Tests\Feature\TestCase;

final class ExtractActionTest extends TestCase
{
    public function test_invokes_handlers_for_all_sites_when_null_provided(): void
    {
        $mock = \Mockery::mock(HandlerInterface::class);
        $mock->shouldReceive('__invoke')->once();
        $this->app->instance(Handler::class, $mock);

        $portalHandler = \Mockery::mock(HandlerInterface::class);
        $portalHandler->shouldReceive('__invoke')->once();
        $this->app->instance(\App\Actions\Extract\Portal\Handler::class, $portalHandler);

        $twitransHandler = \Mockery::mock(HandlerInterface::class);
        $twitransHandler->shouldReceive('__invoke')->once();
        $this->app->instance(\App\Actions\Extract\Twitrans\Handler::class, $twitransHandler);

        $extractAction = app(ExtractAction::class);
        $extractAction(null, new NullLogger);
    }

    public function test_invokes_specific_handler_when_site_provided(): void
    {
        $mock = \Mockery::mock(HandlerInterface::class);
        $mock->shouldReceive('__invoke')->once();
        $this->app->instance(Handler::class, $mock);

        $portalHandler = \Mockery::mock(HandlerInterface::class);
        $portalHandler->shouldReceive('__invoke')->never();
        $this->app->instance(\App\Actions\Extract\Portal\Handler::class, $portalHandler);

        $twitransHandler = \Mockery::mock(HandlerInterface::class);
        $twitransHandler->shouldReceive('__invoke')->never();
        $this->app->instance(\App\Actions\Extract\Twitrans\Handler::class, $twitransHandler);

        $extractAction = app(ExtractAction::class);
        $extractAction(SiteName::Japan, new NullLogger);
    }

    public function test_one_site_failure_does_not_stop_other_sites_and_is_rethrown(): void
    {
        $exceptionHandlerFake = Exceptions::fake();
        $firstFailure = new \RuntimeException('japan is broken');
        $secondFailure = new \RuntimeException('twitrans is broken');

        $japanHandler = \Mockery::mock(HandlerInterface::class);
        $japanHandler->shouldReceive('__invoke')->once()->andThrow($firstFailure);
        $this->app->instance(Handler::class, $japanHandler);

        $twitransHandler = \Mockery::mock(HandlerInterface::class);
        $twitransHandler->shouldReceive('__invoke')->once()->andThrow($secondFailure);
        $this->app->instance(\App\Actions\Extract\Twitrans\Handler::class, $twitransHandler);

        $portalHandler = \Mockery::mock(HandlerInterface::class);
        $portalHandler->shouldReceive('__invoke')->once();
        $this->app->instance(\App\Actions\Extract\Portal\Handler::class, $portalHandler);

        // 1件目は呼び出し元が report() するので投げ直され、2件目はここで report() される。
        $this->assertThrows(fn () => app(ExtractAction::class)(null, new NullLogger), \RuntimeException::class, 'japan is broken');

        $this->assertSame([$secondFailure], $exceptionHandlerFake->reported());
    }
}
