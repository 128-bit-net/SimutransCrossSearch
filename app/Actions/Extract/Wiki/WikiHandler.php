<?php

declare(strict_types=1);

namespace App\Actions\Extract\Wiki;

use App\Actions\Extract\ChunkRawPages;
use App\Actions\Extract\HandlerInterface;
use App\Actions\Extract\MarkExtractFailed;
use App\Actions\Extract\UpdateOrCreatePageWithPaks;
use App\Actions\FailureTally;
use App\Enums\SiteName;
use App\Models\Page;
use App\Models\RawPage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Psr\Log\LoggerInterface;

/**
 * 日本語wiki と実験室に共通の抽出処理。サイトごとの違いは $siteName と $extractContents だけ。
 */
abstract readonly class WikiHandler implements HandlerInterface
{
    public function __construct(
        private ChunkRawPages $chunkRawPages,
        private ExtractLastModified $extractLastModified,
        private WikiExtractContents $extractContents,
        private UpdateOrCreatePageWithPaks $updateOrCreatePageWithPaks,
        private MarkExtractFailed $markExtractFailed,
        private SiteName $siteName,
    ) {}

    #[\Override]
    public function __invoke(LoggerInterface $logger): void
    {
        $failureTally = new FailureTally($this->siteName, '抽出', FailureTally::MIN_UPDATE_ATTEMPTS);

        ($this->chunkRawPages)($this->siteName, function (Collection $rawPages) use ($logger, $failureTally): void {
            /**
             * @var Collection<int,RawPage> $rawPages
             */
            foreach ($rawPages as $rawPage) {
                try {
                    $logger->info('try', [$rawPage->url]);
                    $lastModified = ($this->extractLastModified)($rawPage);
                    // pageがない
                    // pageがあって更新有り
                    $needsExtract = ! $rawPage->page || $this->needUpdate($rawPage->page, $lastModified);
                    if ($needsExtract) {
                        $contents = ($this->extractContents)($rawPage);
                        ($this->updateOrCreatePageWithPaks)(
                            $rawPage,
                            $contents['title'],
                            $contents['text'],
                            $lastModified,
                            $contents['paks']
                        );
                    }

                    $this->markExtractFailed->clear($rawPage);
                    // 更新が無くて飛ばした分は数えない。数えると、更新分が全滅しても変更なしの件数で薄まる。
                    if ($needsExtract) {
                        $failureTally->succeed();
                    }
                } catch (\Throwable $th) {
                    ($this->markExtractFailed)($logger, $rawPage, $th);
                    $failureTally->fail($th);
                }
            }
        });

        $failureTally->throwIfMostlyFailed($logger);
    }

    private function needUpdate(Page $page, CarbonImmutable $lastModified): bool
    {
        return $lastModified->greaterThan($page->last_modified);
    }
}
