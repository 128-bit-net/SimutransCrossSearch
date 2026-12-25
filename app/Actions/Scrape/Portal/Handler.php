<?php

declare(strict_types=1);

namespace App\Actions\Scrape\Portal;

use App\Actions\FailureTally;
use App\Actions\Scrape\BulkUpdateOrCreateRawPage;
use App\Actions\Scrape\DelistMissingPages;
use App\Actions\Scrape\HandlerInterface;
use App\Enums\SiteName;
use Illuminate\Support\Collection;
use Illuminate\Support\Sleep;
use Psr\Log\LoggerInterface;

final readonly class Handler implements HandlerInterface
{
    /**
     * 公開中かどうかは Portal の DB で確かに分かるので、一度で外す。
     */
    private const int MISSES_UNTIL_DELISTED = 1;

    public function __construct(
        private AllUrl $allUrl,
        private BulkUpdateOrCreateRawPage $bulkUpdateOrCreateRawPage,
        private DelistMissingPages $delistMissingPages,
    ) {}

    #[\Override]
    public function __invoke(LoggerInterface $logger): void
    {
        $failureTally = new FailureTally(SiteName::Portal, '収集');

        $allUrls = ($this->allUrl)();

        foreach ($allUrls->chunk(100) as $urls) {
            $logger->info('Processing chunk', ['count' => count($urls)]);

            try {
                /** @var Collection<int,string> $urls */
                ($this->bulkUpdateOrCreateRawPage)(
                    $urls,
                    SiteName::Portal,
                    ''
                );
                $failureTally->succeed(count($urls));
                $logger->info('Chunk completed', ['count' => count($urls)]);
            } catch (\Throwable $th) {
                $logger->error('Chunk failed', ['count' => count($urls), 'error' => $th->getMessage()]);
                $failureTally->fail($th, count($urls));
            }

            Sleep::for(100)->millisecond();
        }

        $failureTally->throwIfMostlyFailed($logger);
        ($this->delistMissingPages)(SiteName::Portal, $allUrls, self::MISSES_UNTIL_DELISTED, $logger);
    }
}
