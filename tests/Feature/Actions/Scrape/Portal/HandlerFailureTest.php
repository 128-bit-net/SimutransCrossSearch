<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\Scrape\Portal;

use App\Actions\Scrape\Portal\Handler;
use App\Enums\SiteName;
use App\Models\Page;
use App\Models\Portal\Article;
use App\Models\RawPage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Psr\Log\NullLogger;
use RuntimeException;
use Tests\Feature\CreatesPortalTables;
use Tests\Feature\TestCase;

final class HandlerFailureTest extends TestCase
{
    use CreatesPortalTables;

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        $this->createPortalTables();
        $this->createPortalArticle('記事A');
        $this->createPortalArticle('記事B');
    }

    public function test_writes_raw_pages(): void
    {
        app(Handler::class)(new NullLogger);

        $this->assertSame(2, RawPage::query()->count());
    }

    public function test_page_is_delisted_as_soon_as_the_article_is_unpublished_or_deleted(): void
    {
        $unpublished = $this->createPortalArticle('非公開にした記事');
        $deleted = $this->createPortalArticle('削除した記事');
        foreach (range(1, 5) as $number) {
            $this->createPortalArticle('公開中の記事'.$number);
        }
        foreach (Article::query()->pluck('id') as $id) {
            Page::factory()->create(['site_name' => SiteName::Portal, 'url' => 'https://simutrans-portal.128-bit.net/articles/'.$id]);
        }

        Article::query()->whereKey($unpublished->id)->update(['status' => 'private']);
        Article::query()->whereKey($deleted->id)->update(['deleted_at' => now()]);
        app(Handler::class)(new NullLogger);

        $this->assertEqualsCanonicalizing(
            ['https://simutrans-portal.128-bit.net/articles/'.$unpublished->id, 'https://simutrans-portal.128-bit.net/articles/'.$deleted->id],
            Page::query()->whereNotNull('delisted_at')->pluck('url')->all(),
        );
    }

    public function test_throws_when_every_chunk_fails(): void
    {
        DB::connection()->beforeExecuting(function (string $query): void {
            if (str_starts_with($query, 'insert into `raw_pages`')) {
                throw new RuntimeException('write failed');
            }
        });

        $this->assertThrows(
            fn () => app(Handler::class)(new NullLogger),
            RuntimeException::class,
            'portal: 収集の大半が失敗しました（成功 0 件、失敗 2 件、想定内の失敗 0 件）',
        );
    }
}
