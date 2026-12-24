<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\Scrape\Portal;

use App\Actions\Scrape\Portal\AllUrl;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\Feature\CreatesPortalTables;
use Tests\Feature\TestCase;

final class AllUrlTest extends TestCase
{
    use CreatesPortalTables;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createPortalTables();
    }

    public function test_returns_urls_of_published_articles(): void
    {
        $this->createPortalArticle('公開中A');
        $unpublished = $this->createPortalArticle('公開終了');
        $this->createPortalArticle('公開中B');
        DB::connection('portal')->table('articles')->where('id', $unpublished->id)->update(['status' => 'private']);

        $this->assertSame([
            'https://simutrans-portal.128-bit.net/articles/1',
            'https://simutrans-portal.128-bit.net/articles/3',
        ], (new AllUrl)()->all());
    }

    public function test_throws_when_no_article_is_published(): void
    {
        $article = $this->createPortalArticle('公開終了');
        DB::connection('portal')->table('articles')->where('id', $article->id)->update(['status' => 'private']);

        $this->assertThrows(fn (): Collection => (new AllUrl)(), \RuntimeException::class, 'Portal: 公開中の記事が 0 件です');
    }
}
