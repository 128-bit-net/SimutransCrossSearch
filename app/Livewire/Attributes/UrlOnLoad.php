<?php

declare(strict_types=1);

namespace App\Livewire\Attributes;

use Attribute;
use Livewire\Attributes\Url;
use Livewire\Mechanisms\HandleComponents\ComponentContext;

/**
 * ページを開いたときに、URL の値をプロパティへ入れる。URL への書き込みはしない。
 *
 * Livewire の `#[Url(history: true)]` は、変わったプロパティごとに履歴を足すので、1回の検索で
 * 「戻る」が何回も要ることがある。書き込みは pages-history.blade.php で1回にまとめる。
 */
#[Attribute]
final class UrlOnLoad extends Url
{
    /**
     * @param  ComponentContext  $context
     */
    #[\Override]
    public function pushQueryStringEffect($context): void
    {
        // 書き込みの指示を画面へ送らない。
    }
}
