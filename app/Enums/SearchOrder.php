<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * 検索結果の並び順。
 */
enum SearchOrder: string
{
    /** 更新日の新しい順 */
    case Newest = 'newest';

    /** キーワードを題名に含む記事を先に。その中と残りは、更新日の新しい順 */
    case TitleFirst = 'title';
}
