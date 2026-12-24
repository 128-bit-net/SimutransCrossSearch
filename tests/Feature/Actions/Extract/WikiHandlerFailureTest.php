<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\Extract;

use App\Actions\Extract\HandlerInterface;
use App\Actions\Extract\Japan\Handler as JapanHandler;
use App\Actions\Extract\Twitrans\Handler as TwitransHandler;
use App\Enums\SiteName;
use App\Models\RawPage;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use RuntimeException;
use Tests\Feature\TestCase;

final class WikiHandlerFailureTest extends TestCase
{
    /**
     * @return array<string,array{SiteName,class-string<HandlerInterface>,string}>
     */
    public static function wikis(): array
    {
        return [
            '日本語wiki' => [SiteName::Japan, JapanHandler::class, 'https://japanese.simutrans.com:443/index.php?Addon128%2F'],
            '実験室' => [SiteName::Twitrans, TwitransHandler::class, 'https://wikiwiki.jp/twitrans/addon/pak128/'],
        ];
    }

    /**
     * @param  class-string<HandlerInterface>  $handlerClass
     */
    #[DataProvider('wikis')]
    public function test_keeps_throwing_until_the_structure_change_is_handled(SiteName $siteName, string $handlerClass, string $urlPrefix): void
    {
        // 構造が変わっても読めるページが少し残っていて、「全部失敗」にはならない状況。
        $this->createRawPage($siteName, $urlPrefix.'Readable', '<div id="lastmodified">Last-modified: 2026-01-02 03:04:05 (金)</div>');
        foreach (range(1, 5) as $day) {
            $this->createRawPage($siteName, $urlPrefix.'Changed'.$day, sprintf('<div id="updated-at">2026-02-%02d</div>', $day));
        }

        $handler = app($handlerClass);

        // 2回目は全件に extract_failed_at が付いているが、公開終了とは違うので鳴り続ける。
        // 読めるページは2日目には更新が無く、成功に数えない。
        foreach (['1日目' => 1, '2日目' => 0] as $succeeded) {
            $this->assertThrows(
                fn () => $handler(new NullLogger),
                RuntimeException::class,
                sprintf('%s: 抽出の大半が失敗しました（成功 %d 件、失敗 5 件、想定内の失敗 0 件）', $siteName->value, $succeeded),
            );
        }
    }

    /**
     * @param  class-string<HandlerInterface>  $handlerClass
     */
    #[DataProvider('wikis')]
    public function test_unchanged_pages_do_not_hide_that_every_update_failed(SiteName $siteName, string $handlerClass, string $urlPrefix): void
    {
        $lastModified = '<div id="lastmodified">Last-modified: 2026-01-02 03:04:05 (金)</div>';
        foreach (['Unchanged1', 'Unchanged2', 'Unchanged3'] as $name) {
            $this->createRawPage($siteName, $urlPrefix.$name, $lastModified);
        }

        $handler = app($handlerClass);
        $handler(new NullLogger);

        // 更新が1件も無い日は、成功が0件でも失敗ではない。
        $handler(new NullLogger);

        // 本文の要素が無いページと、最終更新日を読めないページ。
        RawPage::factory()->create([
            'site_name' => $siteName,
            'url' => $urlPrefix.'NoBody',
            'html' => '<html><head><title>題名</title></head><body>'.$lastModified.'</body></html>',
        ]);
        $this->createRawPage($siteName, $urlPrefix.'NoLastModified', '');

        // いつも失敗する少数の記事だけでは、更新の少ない日に鳴らない。
        $handler(new NullLogger);

        foreach (['A', 'B', 'C'] as $suffix) {
            $this->createRawPage($siteName, $urlPrefix.'NoLastModified'.$suffix, '');
        }

        $this->assertThrows(
            fn () => $handler(new NullLogger),
            RuntimeException::class,
            $siteName->value.': 抽出の大半が失敗しました（成功 0 件、失敗 5 件、想定内の失敗 0 件）',
        );
    }

    private function createRawPage(SiteName $siteName, string $url, string $lastModified): void
    {
        RawPage::factory()->create([
            'site_name' => $siteName,
            'url' => $url,
            'html' => '<html><head><title>題名</title></head><body><div id="body">本文</div><div id="content">本文</div>'.$lastModified.'</body></html>',
        ]);
    }
}
