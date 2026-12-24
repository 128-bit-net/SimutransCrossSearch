<?php

declare(strict_types=1);

namespace App\Actions\Extract;

use App\Enums\SiteName;
use Psr\Log\LoggerInterface;

final readonly class ExtractAction
{
    public function __construct(
        private HandlerFactory $handlerFactory
    ) {}

    public function __invoke(?SiteName $siteName, LoggerInterface $logger): void
    {
        $siteNames = $siteName instanceof SiteName ? [$siteName] : SiteName::cases();

        $failures = [];
        foreach ($this->handlerFactory->create($siteNames) as $index => $handler) {
            try {
                $handler($logger);
            } catch (\Throwable $th) {
                $logger->error('site failed', [$siteNames[$index]->value, $th]);
                $failures[] = $th;
            }
        }

        // 全サイトを試行した後で最初の失敗を投げ直し、呼び出し元(ExtractCommand)の report()/終了コード/
        // last_extract 更新スキップを働かせる。投げ直せるのは1件だけなので、残りはここで report() する。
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
}
