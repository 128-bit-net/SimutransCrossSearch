<?php

declare(strict_types=1);

namespace App\Actions\SearchPage;

final class SplitKeyword
{
    /**
     * 全角スペースなども含む Unicode の空白で語に分ける。
     *
     * @return list<string>
     */
    public function __invoke(string $keyword): array
    {
        // 不正な UTF-8 のままだと /u の正規表現が失敗し、条件なしの検索になってしまう。
        $words = preg_split('/\s+/u', mb_scrub($keyword), flags: PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique($words ?: []));
    }
}
