<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\TestCase;

/**
 * 読み上げで使う、見出し・主要部分・入力欄の名前があること。
 */
final class IndexPageStructureTest extends TestCase
{
    /**
     * @return array<string,array{string,int}>
     */
    public static function elements(): array
    {
        return [
            '見出し' => ['//h1[normalize-space()="Simutransアドオン横断検索"]', 1],
            '主要部分' => ['//main//input[@id="keyword"]', 1],
            // 変換を確定する Enter で検索しないよう、Enter はキー操作ではなく form の送信で受ける。
            '検索のフォーム' => ['//form[@role="search"][@*[name()="x-on:submit.prevent"]][.//input[@id="keyword"][not(@*[starts-with(name(), "wire:keydown")])]]//button[@type="submit"][normalize-space()="検索"]', 1],
            'リセットは送信しない' => ['//form[@role="search"]//button[@type="button"][normalize-space()="リセット"]', 1],
            '入力欄のラベル' => ['//label[@for="keyword"][normalize-space()="キーワード"]', 1],
            'Pakset のまとまり' => ['//*[@role="group"][@aria-label="Pakset"]//input[@type="checkbox"]', 4],
            '掲載サイトのまとまり' => ['//*[@role="group"][@aria-label="掲載サイト"]//input[@type="checkbox"]', 3],
            '案内文は警告ではない' => ['//*[@role="alert"][contains(., "Simutrans Japan")]', 0],
            'フィードの案内' => ['//head/link[@rel="alternate"][@type="application/atom+xml"][contains(@href, "/feed")]', 1],
            '通信エラーの案内は最初は隠す' => ['//*[@id="request-error"][@role="alert"][@hidden]', 1],
            // 外部の配信元が落ちても表示が崩れないよう、CSS はサイトに置く。
            'CSS はサイトに置いたものだけ' => ['//link[@rel="stylesheet"][not(contains(@href, "/app.css?v="))]', 0],
            'サイトに置いた CSS' => ['//head/link[@rel="stylesheet"][contains(@href, "/app.css?v=")]', 1],
            'スクリプトは Livewire だけ' => ['//script[@src][not(contains(@src, "/livewire"))]', 0],
        ];
    }

    #[DataProvider('elements')]
    public function test_page_has_expected_structure(string $xpath, int $count): void
    {
        config(['app.name' => 'Simutransアドオン横断検索']);

        $domDocument = new DOMDocument;
        @$domDocument->loadHTML('<?xml encoding="UTF-8">'.$this->get('/')->assertOk()->getContent());
        $nodes = (new DOMXPath($domDocument))->query($xpath);

        $this->assertNotFalse($nodes);
        $this->assertCount($count, $nodes);
    }
}
