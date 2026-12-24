<?php

declare(strict_types=1);

namespace App\Actions\Extract\Portal;

use App\Actions\Extract\ChunkRawPages;
use App\Actions\Extract\HandlerInterface;
use App\Actions\Extract\MarkExtractFailed;
use App\Actions\Extract\UpdateOrCreatePageWithPaks;
use App\Actions\FailureTally;
use App\Enums\SiteName;
use App\Models\Page;
use App\Models\RawPage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Psr\Log\LoggerInterface;

final readonly class Handler implements HandlerInterface
{
    public function __construct(
        private ChunkRawPages $chunkRawPages,
        private FindArticle $findArticle,
        private ExtractContents $extractContents,
        private UpdateOrCreatePageWithPaks $updateOrCreatePageWithPaks,
        private MarkExtractFailed $markExtractFailed,
    ) {}

    #[\Override]
    public function __invoke(LoggerInterface $logger): void
    {
        $failureTally = new FailureTally(SiteName::Portal, '抽出', FailureTally::MIN_UPDATE_ATTEMPTS);
        // 公開終了は更新の無い日にも起きるので、抽出とは分けて、見つかった記事全体との割合で判定する。
        $lookupTally = new FailureTally(SiteName::Portal, '記事の参照');

        ($this->chunkRawPages)(SiteName::Portal, function (Collection $rawPages) use ($logger, $failureTally, $lookupTally): void {
            /**
             * @var Collection<int,RawPage> $rawPages
             */
            foreach ($rawPages as $rawPage) {
                try {
                    $logger->info('try', [$rawPage->url]);
                    $article = ($this->findArticle)($this->getPortalArticleId($rawPage));
                    $lookupTally->succeed();
                    /** @var CarbonImmutable */
                    $lastModiefied = $article->modified_at;
                    // pageがない
                    // pageがあって更新有り
                    $needsExtract = ! $rawPage->page || $this->needUpdate($rawPage->page, $lastModiefied);
                    if ($needsExtract) {
                        $contents = ($this->extractContents)($article);
                        ($this->updateOrCreatePageWithPaks)(
                            $rawPage,
                            $contents['title'],
                            $contents['text'],
                            $lastModiefied,
                            $contents['paks']
                        );
                    }

                    $this->markExtractFailed->clear($rawPage);
                    // 更新が無くて飛ばした分は数えない。数えると、更新分が全滅しても変更なしの件数で薄まる。
                    if ($needsExtract) {
                        $failureTally->succeed();
                    }
                } catch (ModelNotFoundException $exception) {
                    // 公開終了した記事の RawPage は残るので、毎日ここに来る。前回も失敗していた分は
                    // 想定内とし、警報が鳴り続けないようにする。新しく見つからなくなった分は数えるので、
                    // 一度に大量に消えたとき（参照先の異常など）は気づける。
                    $alreadyFailed = $rawPage->extract_failed_at !== null;
                    ($this->markExtractFailed)($logger, $rawPage, $exception);
                    if ($alreadyFailed) {
                        $lookupTally->failAsExpected($exception);
                    } else {
                        $lookupTally->fail($exception);
                    }
                } catch (\Throwable $th) {
                    ($this->markExtractFailed)($logger, $rawPage, $th);
                    $failureTally->fail($th);
                }
            }
        });

        $lookupTally->throwIfMostlyFailed($logger);
        $failureTally->throwIfMostlyFailed($logger);
    }

    private function needUpdate(Page $page, CarbonImmutable $lastModiefied): bool
    {
        return $lastModiefied->greaterThan($page->last_modified);
    }

    private function getPortalArticleId(RawPage $rawPage): string
    {
        $tmp = explode('/', (string) $rawPage->url);

        return end($tmp) ?: '';
    }
}
