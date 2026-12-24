<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * 検索画面の Pak の絞り込み。
 *
 * PakSlug は paks テーブルの slug そのものなので、テーブルに行を持たない
 * 「その他」はここにだけ置く。
 */
enum PakFilter: string
{
    case Pak64 = PakSlug::Pak64->value;

    case Pak128 = PakSlug::Pak128->value;

    case Pak128Jp = PakSlug::Pak128Jp->value;

    /** 主な Pakset がどれも付いていない記事 */
    case Other = 'other';
}
