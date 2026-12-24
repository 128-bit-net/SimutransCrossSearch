<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\FailureTally;
use App\Enums\SiteName;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use RuntimeException;
use Tests\Unit\TestCase;

final class FailureTallyTest extends TestCase
{
    /**
     * @return array<string,array{int,int,int,bool}>
     */
    public static function counts(): array
    {
        return [
            // 成功, 失敗, 想定内の失敗, 例外にするか
            '対象なし' => [0, 0, 0, false],
            '全部成功' => [7, 0, 0, false],
            '一部失敗' => [95, 5, 0, false],
            'ちょうど半分' => [10, 10, 0, false],
            '半分を超える' => [10, 11, 0, true],
            '全部失敗' => [0, 1, 0, true],
            '想定内の失敗は何件あっても数えない' => [1, 0, 500, false],
            '想定内の失敗は成功の割合も薄めない' => [10, 11, 500, true],
            '成功が1件も無ければ想定内だけでも異常' => [0, 0, 3, true],
        ];
    }

    #[DataProvider('counts')]
    public function test_throws_only_when_all_or_most_failed(int $succeeded, int $failed, int $expected, bool $throws): void
    {
        $failureTally = new FailureTally(SiteName::Japan, '抽出');
        $failureTally->succeed($succeeded);
        for ($i = 0; $i < $failed; $i++) {
            $failureTally->fail(new LogicException('failure '.$i));
        }

        for ($i = 0; $i < $expected; $i++) {
            $failureTally->failAsExpected(new LogicException('expected '.$i));
        }

        if (! $throws) {
            $failureTally->throwIfMostlyFailed(new NullLogger);
            $this->addToAssertionCount(1);

            return;
        }

        $this->assertThrows(
            fn () => $failureTally->throwIfMostlyFailed(new NullLogger),
            fn (RuntimeException $runtimeException): bool => str_starts_with(
                $runtimeException->getMessage(),
                sprintf('japan: 抽出の大半が失敗しました（成功 %d 件、失敗 %d 件、想定内の失敗 %d 件）', $succeeded, $failed, $expected),
            ) && $runtimeException->getPrevious() instanceof LogicException,
        );
    }

    public function test_does_not_judge_until_enough_updates_were_tried(): void
    {
        $failureTally = new FailureTally(SiteName::Japan, '抽出', FailureTally::MIN_UPDATE_ATTEMPTS);
        $failureTally->fail(new LogicException('failure'), FailureTally::MIN_UPDATE_ATTEMPTS - 1);
        $failureTally->throwIfMostlyFailed(new NullLogger);

        $failureTally->fail(new LogicException('failure'));

        $this->assertThrows(fn () => $failureTally->throwIfMostlyFailed(new NullLogger), RuntimeException::class);
    }

    public function test_message_does_not_include_the_message_of_the_original_failure(): void
    {
        $failureTally = new FailureTally(SiteName::Portal, '収集');
        $failureTally->fail(new LogicException('insert into raw_pages ... 巨大なHTML'), 100);

        $this->assertThrows(
            fn () => $failureTally->throwIfMostlyFailed(new NullLogger),
            fn (RuntimeException $runtimeException): bool => $runtimeException->getMessage()
                === 'portal: 収集の大半が失敗しました（成功 0 件、失敗 100 件、想定内の失敗 0 件）。最初の失敗: LogicException',
        );
    }
}
