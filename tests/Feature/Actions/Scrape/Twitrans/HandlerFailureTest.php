<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\Scrape\Twitrans;

use App\Actions\Scrape\Twitrans\Handler;
use App\Models\RawPage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Psr\Log\NullLogger;
use RuntimeException;
use Tests\Feature\TestCase;

final class HandlerFailureTest extends TestCase
{
    public function test_throws_after_trying_every_url_when_most_pages_are_refused(): void
    {
        Http::preventStrayRequests();
        Sleep::fake();
        Http::fake([
            'https://wikiwiki.jp/twitrans?cmd=list' => Http::response(
                '<html><body><div id="content"><ul>'
                .'<li><a href="/twitrans/addon/pak64/Refused1">1</a></li>'
                .'<li><a href="/twitrans/addon/pak64/Refused2">2</a></li>'
                .'<li><a href="/twitrans/addon/pak64/Ok">ok</a></li>'
                .'</ul></div></body></html>'
            ),
            'https://wikiwiki.jp/twitrans/addon/pak64/Ok' => Http::response('<html><body>ok</body></html>'),
            '*' => Http::response('forbidden', 403),
        ]);

        $this->assertThrows(
            fn () => app(Handler::class)(new NullLogger),
            RuntimeException::class,
            'twitrans: 収集の大半が失敗しました（成功 1 件、失敗 2 件、想定内の失敗 0 件）',
        );

        $this->assertSame(['https://wikiwiki.jp/twitrans/addon/pak64/Ok'], RawPage::query()->pluck('url')->all());
    }
}
