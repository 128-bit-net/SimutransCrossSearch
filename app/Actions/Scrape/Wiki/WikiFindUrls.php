<?php

declare(strict_types=1);

namespace App\Actions\Scrape\Wiki;

use App\Actions\Scrape\FetchHtml;
use App\Enums\Encoding;
use App\Enums\SiteName;
use Illuminate\Support\Collection;
use RuntimeException;
use Symfony\Component\DomCrawler\Crawler;

/**
 * wiki の一覧ページ（?cmd=list）から対象ページの URL を集める。
 */
abstract readonly class WikiFindUrls
{
    public function __construct(
        private FetchHtml $fetchHtml,
        private SiteName $siteName,
        private string $listUrl,
        private Encoding $encoding,
        private string $listItemSelector,
    ) {}

    /**
     * @return Collection<int,string>
     */
    public function __invoke(): Collection
    {
        $urls = $this->selectUrls($this->fetchHrefs());

        // 一覧ページの構造が変わるなどして 0 件になった場合、例外を投げずに
        // 静かに終わると誰にも気づかれないまま(過去に約21ヶ月放置された)。
        // ScrapeAction/ScrapeCommand の既存の失敗検知・通知経路に乗せる。
        if ($urls->isEmpty()) {
            throw new RuntimeException(sprintf('%s: FindUrls matched 0 target URLs. サイトの一覧ページ構造が変わった可能性があります。', $this->siteName->name));
        }

        return $urls;
    }

    /**
     * 一覧のリンクから対象ページだけを選び、絶対URLにする。
     *
     * @param  Collection<int,string>  $hrefs
     * @return Collection<int,string>
     */
    abstract protected function selectUrls(Collection $hrefs): Collection;

    /**
     * @return Collection<int,string>
     */
    private function fetchHrefs(): Collection
    {
        $hrefs = ($this->fetchHtml)($this->listUrl, $this->encoding)
            ->filter($this->listItemSelector)
            ->each(fn (Crawler $crawler): ?string => $crawler->filter('a')->attr('href'));

        return collect($hrefs)->filter(fn ($href): bool => is_string($href));
    }
}
