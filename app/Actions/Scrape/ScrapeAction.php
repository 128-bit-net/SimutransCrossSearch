<?php

declare(strict_types=1);

namespace App\Actions\Scrape;

use App\Enums\SiteName;
use Psr\Log\LoggerInterface;

final readonly class ScrapeAction
{
    /**
     * サイトを指定しない収集（毎日の定期実行）で取りに行かないサイト。収集済みの記事は検索に残る。
     * 実験室: 2026-12 から wikiwiki.jp がプログラムからのアクセスを 403 で断っている。運営は REST API の
     * 利用を案内しているので、それに切り替えたら外す。
     *
     * @var list<SiteName>
     */
    private const array PAUSED_SITES = [SiteName::Twitrans];

    /**
     * @param  list<SiteName>  $pausedSites
     */
    public function __construct(
        private HandlerFactory $handlerFactory,
        private array $pausedSites = self::PAUSED_SITES,
    ) {}

    public function __invoke(?SiteName $siteName, LoggerInterface $logger): void
    {
        $siteNames = $siteName instanceof SiteName ? [$siteName] : $this->activeSites();

        $failures = [];
        foreach ($this->handlerFactory->create($siteNames) as $index => $handler) {
            try {
                $handler($logger);
            } catch (\Throwable $th) {
                $logger->error('site failed', [$siteNames[$index]->value, $th]);
                $failures[] = $th;
            }
        }

        // 全サイトを試行した後で最初の失敗を投げ直し、呼び出し元(ScrapeCommand)の report()/終了コード/
        // last_crawl 更新スキップを働かせる。投げ直せるのは1件だけなので、残りはここで report() する。
        // report() 自体が通知先の障害で失敗しうるため、サイトのループの中では呼ばず、失敗しても最初の1件は必ず投げ直す。
        $firstFailure = array_shift($failures);
        foreach ($failures as $failure) {
            try {
                report($failure);
            } catch (\Throwable $th) {
                $logger->error('report failed', [$th]);
            }
        }

        if ($firstFailure instanceof \Throwable) {
            throw $firstFailure;
        }
    }

    /**
     * @return list<SiteName>
     */
    private function activeSites(): array
    {
        return array_values(array_filter(
            SiteName::cases(),
            fn (SiteName $siteName): bool => ! in_array($siteName, $this->pausedSites, true),
        ));
    }
}
