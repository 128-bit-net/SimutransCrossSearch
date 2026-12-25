<?php

declare(strict_types=1);

namespace App\Actions\Scrape\Wiki;

use App\Actions\FailureTally;
use App\Actions\Scrape\DelistMissingPages;
use App\Actions\Scrape\FetchHtml;
use App\Actions\Scrape\HandlerInterface;
use App\Actions\Scrape\SleepBetweenRequests;
use App\Actions\Scrape\UpdateOrCreateRawPage;
use App\Enums\Encoding;
use App\Enums\SiteName;
use Psr\Log\LoggerInterface;

/**
 * 日本語wiki と実験室に共通の収集処理。文字コードと待ち時間はサイトごとに渡す。
 */
abstract readonly class WikiHandler implements HandlerInterface
{
    /**
     * 一覧の取得は、相手の都合で一部が抜けることがある。続けて出なかったときだけ、消えたとみなす。
     */
    private const int MISSES_UNTIL_DELISTED = 3;

    public function __construct(
        private FetchHtml $fetchHtml,
        private WikiFindUrls $findUrls,
        private UpdateOrCreateRawPage $updateOrCreateRawPage,
        private SleepBetweenRequests $sleepBetweenRequests,
        private DelistMissingPages $delistMissingPages,
        private SiteName $siteName,
        private Encoding $encoding,
        private int $intervalSeconds,
        private int $rateLimitCooldownSeconds,
    ) {}

    #[\Override]
    public function __invoke(LoggerInterface $logger): void
    {
        $urls = ($this->findUrls)();
        $failureTally = new FailureTally($this->siteName, '収集');

        foreach ($urls as $url) {
            try {
                $logger->info('try', [$url]);
                $html = ($this->fetchHtml)($url, $this->encoding)->outerHtml();
                ($this->updateOrCreateRawPage)(
                    $url,
                    $this->siteName,
                    $html
                );
                $failureTally->succeed();
                ($this->sleepBetweenRequests)(null, $this->intervalSeconds, $this->rateLimitCooldownSeconds);
            } catch (\Throwable $th) {
                $logger->error('failed', [$url, $th]);
                $failureTally->fail($th);
                ($this->sleepBetweenRequests)($th, $this->intervalSeconds, $this->rateLimitCooldownSeconds);
            }
        }

        $failureTally->throwIfMostlyFailed($logger);
        ($this->delistMissingPages)($this->siteName, $urls, self::MISSES_UNTIL_DELISTED, $logger);
    }
}
