<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\Extract\Japan;

use App\Actions\Extract\FailedExtractExpection;
use App\Actions\Extract\Japan\ExtractContents;
use App\Enums\PakSlug;
use App\Models\RawPage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\TestCase;

final class ExtractContentsTest extends TestCase
{
    public function test_extracts_title_text_and_pak(): void
    {
        $rawPage = RawPage::factory()->make([
            'url' => 'https://japanese.simutrans.com/index.php?addon128%2fTest',
            'html' => '<html><head><title>Awesome Addon - Simutrans日本語化･解説</title></head><body><div id="body">This is an awesome addon description.</div></body></html>',
        ]);

        $extractContents = new ExtractContents;
        $result = $extractContents($rawPage);

        $this->assertSame('Awesome Addon', $result['title']);
        $this->assertSame('This is an awesome addon description.', $result['text']);
        $this->assertEquals([PakSlug::Pak128], $result['paks']);
    }

    /**
     * @return array<string,array{string,list<PakSlug>}>
     */
    public static function namespaces(): array
    {
        return [
            'アドオン/ は主な Pakset 以外' => ['%A5%A2%A5%C9%A5%AA%A5%F3%2FTest', []],
            'Addons/64/' => ['Addons%2F64%2FTest', [PakSlug::Pak64]],
            'Addon128/' => ['Addon128%2FTest', [PakSlug::Pak128]],
            'Addons/128/' => ['Addons%2F128%2FTest', [PakSlug::Pak128]],
            'Addon128Japan/' => ['Addon128Japan%2FTest', [PakSlug::Pak128Jp]],
        ];
    }

    /**
     * @param  list<PakSlug>  $paks
     */
    #[DataProvider('namespaces')]
    public function test_pak_is_decided_by_the_namespace(string $pageName, array $paks): void
    {
        $rawPage = RawPage::factory()->make([
            'url' => 'https://japanese.simutrans.com:443/index.php?'.$pageName,
            'html' => '<html><head><title>題名</title></head><body><div id="body">本文</div></body></html>',
        ]);

        $this->assertSame($paks, (new ExtractContents)($rawPage)['paks']);
    }

    public function test_unknown_namespace_is_a_failure(): void
    {
        $rawPage = RawPage::factory()->make([
            'url' => 'https://japanese.simutrans.com:443/index.php?Unknown%2FTest',
            'html' => '<html><head><title>題名</title></head><body><div id="body">本文</div></body></html>',
        ]);

        $this->expectException(FailedExtractExpection::class);
        (new ExtractContents)($rawPage);
    }
}
