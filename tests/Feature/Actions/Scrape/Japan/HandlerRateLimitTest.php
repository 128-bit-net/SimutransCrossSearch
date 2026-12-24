<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\Scrape\Japan;

use App\Actions\Scrape\Japan\Handler;
use App\Enums\SiteName;
use App\Models\RawPage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Psr\Log\NullLogger;
use Tests\Feature\TestCase;

final class HandlerRateLimitTest extends TestCase
{
    public function test_uses_intervals_and_encoding_of_this_site(): void
    {
        Http::preventStrayRequests();
        Sleep::fake();

        Http::fake([
            'https://japanese.simutrans.com?cmd=list' => Http::response(
                '<html><body><div id="body"><ul>'
                .'<li><a href="./?Addon128/Ok">ok</a></li>'
                .'<li><a href="./?Addon128/Limited">limited</a></li>'
                .'</ul></div></body></html>'
            ),
            'https://japanese.simutrans.com/index.php?Addon128%2FOk' => Http::response(
                mb_convert_encoding('<html><body>新幹線</body></html>', 'EUC-JP', 'UTF-8')
            ),
            'https://japanese.simutrans.com/index.php?Addon128%2FLimited' => Http::response('rate limited', 429),
        ]);

        app(Handler::class)(new NullLogger);

        // 成功時は通常間隔(2秒)、429 を受けた直後はより長いクールダウン(15秒)。
        Sleep::assertSequence([
            Sleep::for(2)->seconds(),
            Sleep::for(15)->seconds(),
        ]);

        $rawPage = RawPage::query()->sole();
        $this->assertSame(SiteName::Japan, $rawPage->site_name);
        $this->assertStringContainsString('新幹線', $rawPage->html);
    }
}
