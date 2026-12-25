<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\Scrape\Twitrans;

use App\Actions\Scrape\Twitrans\Handler;
use App\Enums\SiteName;
use App\Models\Page;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Psr\Log\NullLogger;
use RuntimeException;
use Tests\Feature\TestCase;

final class HandlerDelistTest extends TestCase
{
    private Page $gone;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Sleep::fake();
        foreach (['A', 'B', 'C'] as $name) {
            Page::factory()->create(['site_name' => SiteName::Twitrans, 'url' => 'https://wikiwiki.jp/twitrans/addon/pak64/'.$name]);
        }

        $this->gone = Page::factory()->create(['site_name' => SiteName::Twitrans, 'url' => 'https://wikiwiki.jp/twitrans/addon/pak64/Gone']);
    }

    public function test_page_gone_from_the_wiki_is_delisted_on_the_third_day(): void
    {
        $this->fakeWiki(pageStatus: 200);

        app(Handler::class)(new NullLogger);
        app(Handler::class)(new NullLogger);
        $this->assertNull($this->gone->refresh()->delisted_at);

        app(Handler::class)(new NullLogger);
        $this->assertNotNull($this->gone->refresh()->delisted_at);
    }

    public function test_day_when_most_pages_were_refused_is_not_counted(): void
    {
        $this->fakeWiki(pageStatus: 403);

        $this->assertThrows(fn () => app(Handler::class)(new NullLogger), RuntimeException::class);

        $this->assertSame(0, $this->gone->refresh()->missing_count);
    }

    private function fakeWiki(int $pageStatus): void
    {
        Http::fake([
            'https://wikiwiki.jp/twitrans?cmd=list' => Http::response(
                '<html><body><div id="content"><ul>'
                .'<li><a href="/twitrans/addon/pak64/A">A</a></li>'
                .'<li><a href="/twitrans/addon/pak64/B">B</a></li>'
                .'<li><a href="/twitrans/addon/pak64/C">C</a></li>'
                .'</ul></div></body></html>'
            ),
            '*' => Http::response('<html><body>page</body></html>', $pageStatus),
        ]);
    }
}
