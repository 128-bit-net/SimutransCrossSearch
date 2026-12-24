<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\SiteName;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * 1サイト分の成功・失敗を数え、全部または大半が失敗していたら例外にする。
 *
 * 個別の失敗は各 Handler が隔離して続行するので、これが無いと全滅しても成功扱いになる。
 * 例外は ScrapeAction/ExtractAction を経て各コマンドの report()/終了コード/「最終更新」に届く。
 */
final class FailureTally
{
    /**
     * 更新のあった記事だけを数えるときに、判定に使う最少の件数。
     *
     * 更新の少ない日は、いつも抽出に失敗する記事が1件あるだけで「成功0件」になる。それで毎日
     * 鳴ると警報が無視されるので、件数が少ない日は判定しない。構造が変わって全滅したときは、
     * 失敗した記事が翌日以降も試されて溜まるので、数日のうちにこの件数を超えて鳴る。
     */
    public const int MIN_UPDATE_ATTEMPTS = 5;

    /**
     * 失敗がこの割合を超えたら「大半が失敗」とみなす。
     *
     * 一時的な通信エラーや書式の崩れた記事による失敗は、毎日あっても一部にとどまる。一方、
     * アクセス拒否やページ構造の変化ではほぼすべてが失敗する。両者のあいだの過半数で分け、
     * いつもの失敗では鳴らないようにする。
     */
    private const float MAX_FAILURE_RATIO = 0.5;

    private int $succeeded = 0;

    private int $failed = 0;

    private int $expected = 0;

    private ?Throwable $firstFailure = null;

    public function __construct(
        private readonly SiteName $siteName,
        private readonly string $process,
        private readonly int $minAttempts = 1,
    ) {}

    public function succeed(int $count = 1): void
    {
        $this->succeeded += $count;
    }

    public function fail(Throwable $throwable, int $count = 1): void
    {
        $this->failed += $count;
        $this->firstFailure ??= $throwable;
    }

    /**
     * 毎日失敗すると分かっているもの。割合の計算から外すが、これだけで成功が
     * 1件も無いときは異常として扱う。
     */
    public function failAsExpected(Throwable $throwable): void
    {
        $this->expected++;
        $this->firstFailure ??= $throwable;
    }

    public function throwIfMostlyFailed(LoggerInterface $logger): void
    {
        $counts = sprintf('成功 %d 件、失敗 %d 件、想定内の失敗 %d 件', $this->succeeded, $this->failed, $this->expected);
        $logger->info(sprintf('%s: %sの集計 %s', $this->siteName->value, $this->process, $counts));

        if (! $this->firstFailure instanceof Throwable || ! $this->isMostlyFailed()) {
            return;
        }

        throw new RuntimeException(sprintf(
            '%s: %sの大半が失敗しました（%s）。最初の失敗: %s',
            $this->siteName->value,
            $this->process,
            $counts,
            // メッセージには SQL や HTML が丸ごと入りうるので、通知の本文には型だけを載せる。
            $this->firstFailure::class,
        ), previous: $this->firstFailure);
    }

    private function isMostlyFailed(): bool
    {
        if ($this->succeeded + $this->failed + $this->expected < $this->minAttempts) {
            return false;
        }

        return $this->succeeded === 0
            || $this->failed / ($this->succeeded + $this->failed) > self::MAX_FAILURE_RATIO;
    }
}
