<?php

declare(strict_types=1);

namespace App\Actions\Scrape\Portal;

use App\Models\Portal\Article;
use Illuminate\Support\Collection;

final class AllUrl
{
    private const string TOP_URL = 'https://simutrans-portal.128-bit.net';

    /**
     * @return Collection<int,lowercase-string&non-falsy-string>
     */
    public function __invoke(): Collection
    {
        $urls = Article::select('id')
            ->get()
            ->map(fn (Article $article): string => sprintf('%s/articles/%s', self::TOP_URL, $article->id));

        // 公開中の記事が 1 件も無いことは通常ありえない。参照先の DB や公開状態の
        // 持ち方が変わったのに静かに終わるのを防ぐ（Japan\FindUrls と同じ）。
        if ($urls->isEmpty()) {
            throw new \RuntimeException('Portal: 公開中の記事が 0 件です。Portal の DB の接続先か構造が変わった可能性があります。');
        }

        return $urls;
    }
}
