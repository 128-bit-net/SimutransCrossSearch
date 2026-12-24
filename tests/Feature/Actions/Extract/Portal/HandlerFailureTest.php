<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\Extract\Portal;

use App\Actions\Extract\Portal\Handler;
use App\Enums\SiteName;
use App\Models\Page;
use App\Models\Portal\Article;
use App\Models\RawPage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

        $this->createPortalTables();
    }

    public function test_articles_unpublished_before_do_not_keep_failing_the_run(): void
    {
        $published = $this->createRawPage($this->createPortalArticle('公開中'));
        $unpublished = [];
        foreach (['終了A', '終了B', '終了C'] as $title) {
            $article = $this->createPortalArticle($title);
            $unpublished[] = $this->createRawPage($article, ['extract_failed_at' => '2026-12-01 03:00:00']);
            $this->unpublish($article);
        }

        app(Handler::class)(new NullLogger);

        $this->assertSame([$published->id], Page::query()->pluck('raw_page_id')->all());
        foreach ($unpublished as $rawPage) {
            $this->assertNotNull($rawPage->fresh()?->extract_failed_at);
        }
    }

    public function test_throws_once_when_most_articles_disappear_at_the_same_time(): void
    {
        $this->createRawPage($this->createPortalArticle('公開中'));
        foreach (['消えたA', '消えたB'] as $title) {
            $article = $this->createPortalArticle($title);
            $this->createRawPage($article);
            $this->unpublish($article);
        }

        $handler = app(Handler::class);

        $this->assertThrows(
            fn () => $handler(new NullLogger),
            RuntimeException::class,
            'portal: 記事の参照の大半が失敗しました（成功 1 件、失敗 2 件、想定内の失敗 0 件）',
        );

        // 翌日は「前からの公開終了」になるので鳴らない。
        $handler(new NullLogger);
    }

    public function test_keeps_throwing_while_the_portal_database_is_broken(): void
    {
        foreach (['記事A', '記事B', '記事C', '記事D', '記事E'] as $title) {
            $this->createRawPage($this->createPortalArticle($title));
        }

        Schema::connection('portal')->drop('articles');

        $handler = app(Handler::class);

        foreach (['1日目', '2日目'] as $day) {
            $this->assertThrows(
                fn () => $handler(new NullLogger),
                RuntimeException::class,
                'portal: 抽出の大半が失敗しました（成功 0 件、失敗 5 件、想定内の失敗 0 件）',
            );
        }
    }

    public function test_unchanged_articles_do_not_hide_that_every_update_failed(): void
    {
        foreach (['変更なしA', '変更なしB', '変更なしC'] as $title) {
            $this->createRawPage($this->createPortalArticle($title));
        }

        $handler = app(Handler::class);
        $handler(new NullLogger);

        // pages.title に入りきらず、保存に失敗する記事。
        foreach (['長', '永', '超', '巨', '大'] as $character) {
            $this->createRawPage($this->createPortalArticle(str_repeat($character, 300)));
        }

        $this->assertThrows(
            fn () => $handler(new NullLogger),
            RuntimeException::class,
            'portal: 抽出の大半が失敗しました（成功 0 件、失敗 5 件、想定内の失敗 0 件）',
        );
    }

    public function test_one_article_unpublished_on_a_day_without_updates_is_not_a_failure(): void
    {
        $articles = [];
        foreach (['A', 'B', 'C'] as $title) {
            $articles[] = $this->createPortalArticle($title);
            $this->createRawPage(end($articles));
        }

        $handler = app(Handler::class);
        $handler(new NullLogger);

        $this->unpublish($articles[0]);
        $handler(new NullLogger);

        $this->assertSame(1, RawPage::query()->whereNotNull('extract_failed_at')->count());
    }

    /**
     * @param  array<string,string>  $attributes
     */
    private function createRawPage(Article $article, array $attributes = []): RawPage
    {
        return RawPage::factory()->create([
            'site_name' => SiteName::Portal,
            'url' => 'https://simutrans-portal.128-bit.net/articles/'.$article->id,
            ...$attributes,
        ]);
    }

    private function unpublish(Article $article): void
    {
        DB::connection('portal')->table('articles')->where('id', $article->id)->update(['status' => 'private']);
    }
}
