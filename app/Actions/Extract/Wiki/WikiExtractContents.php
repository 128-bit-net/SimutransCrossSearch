<?php

declare(strict_types=1);

namespace App\Actions\Extract\Wiki;

use App\Actions\Extract\FailedExtractExpection;
use App\Enums\PakSlug;
use App\Models\RawPage;

abstract readonly class WikiExtractContents
{
    /**
     * @param  string  $titleSuffix  ページ名の後ろに付く wiki 名
     * @param  string  $bodySelector  本文の要素
     * @param  array<string,PakSlug|null>  $pakByUrlPart  URL（小文字）に含まれる文字列と Pak。上から順に調べる。null は「その他」
     */
    public function __construct(
        private string $titleSuffix,
        private string $bodySelector,
        private array $pakByUrlPart,
    ) {}

    /**
     * @return array{title:string,text:string,paks:PakSlug[]}
     */
    public function __invoke(RawPage $rawPage): array
    {
        $crawler = $rawPage->getCrawler();

        return [
            'title' => str_replace($this->titleSuffix, '', $crawler->filter('title')->text()),
            'text' => $crawler->filter($this->bodySelector)->text(),
            'paks' => $this->extractPaks($rawPage->url),
        ];
    }

    /**
     * @return PakSlug[] 主な Pakset のどれでもなければ空
     */
    private function extractPaks(string $url): array
    {
        $url = strtolower($url);
        foreach ($this->pakByUrlPart as $urlPart => $pakSlug) {
            if (str_contains($url, $urlPart)) {
                return $pakSlug instanceof PakSlug ? [$pakSlug] : [];
            }
        }

        throw new FailedExtractExpection('extractPaks failed');
    }
}
