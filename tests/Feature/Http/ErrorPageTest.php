<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\TestCase;

final class ErrorPageTest extends TestCase
{
    /**
     * @return array<string,array{int,string}>
     */
    public static function errors(): array
    {
        return [
            '404' => [404, 'ページが見つかりません'],
            '419' => [419, 'ページの有効期限が切れました'],
            '429' => [429, 'アクセスが集中しています'],
            '500' => [500, 'サーバーで問題が起きました'],
            '503' => [503, 'ただいまメンテナンス中です'],
        ];
    }

    #[DataProvider('errors')]
    public function test_error_page_is_in_japanese_and_links_to_the_top_page(int $status, string $message): void
    {
        config(['app.debug' => false]);
        Route::get('/__test/error', fn (): never => abort($status));

        $this->get('/__test/error')
            ->assertStatus($status)
            ->assertSee('<html lang="ja">', false)
            ->assertSee($message)
            ->assertSee('（エラー '.$status.'）')
            ->assertSee('href="/"', false)
            // CDN が落ちていても読めるよう、外のファイルに頼らない。
            ->assertDontSee('<script', false);
    }

    public function test_unknown_url_uses_the_same_page(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee('ページが見つかりません');
    }
}
