<?php

declare(strict_types=1);

namespace App\Actions\Scrape;

use App\Enums\SiteName;
use App\Models\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * 掲載元の一覧に続けて出なかった記事を、検索から外す。
 *
 * 行は消さない。一覧にまた出れば、その日のうちに検索へ戻る。
 */
final class DelistMissingPages
{
    /**
     * 検索に出ている記事のうち、この割合を超えて一覧から消えていたら、記事が消えたのではなく、
     * 一覧を途中までしか取れなかった・URL の形が変わったとみなす。
     */
    private const float MAX_MISSING_RATIO = 0.3;

    /**
     * @param  Collection<int,covariant string>  $listedUrls  今回の一覧に出た、すべての記事の URL
     * @param  int  $missesUntilDelisted  何回続けて一覧に出なければ外すか
     */
    public function __invoke(SiteName $siteName, Collection $listedUrls, int $missesUntilDelisted, LoggerInterface $logger): void
    {
        // URL の一意制約は大文字と小文字を区別しない。同じ記事の URL が、一覧と違う書き方で残っていることがある。
        $listed = $listedUrls->mapWithKeys(fn (string $url): array => [strtolower($url) => true]);
        [$present, $missing] = Page::query()
            ->where('site_name', $siteName)
            ->get(['id', 'url', 'missing_count', 'delisted_at'])
            ->partition(fn (Page $page): bool => $listed->has(strtolower($page->url)));

        $returned = $present->where('missing_count', '>', 0);
        $this->update($returned, ['missing_count' => 0, 'delisted_at' => null]);

        $visibleMissing = $missing->whereNull('delisted_at');
        $visibleCount = $present->count() + $visibleMissing->count();
        if ($visibleMissing->count() > $visibleCount * self::MAX_MISSING_RATIO) {
            throw new RuntimeException(sprintf(
                '%s: 検索に出ている記事 %d 件のうち %d 件が、掲載元の一覧にありません。一覧の構造が変わった可能性があるので、検索から外しません。',
                $siteName->value,
                $visibleCount,
                $visibleMissing->count(),
            ));
        }

        [$toDelist, $toWait] = $visibleMissing->partition(fn (Page $page): bool => $page->missing_count + 1 >= $missesUntilDelisted);
        $this->update($visibleMissing, ['missing_count' => DB::raw('missing_count + 1')]);
        $this->update($toDelist, ['delisted_at' => now()]);

        foreach ($toDelist as $page) {
            $logger->info('delisted', [$page->url]);
        }
        $logger->info(sprintf(
            '%s: 一覧に無い記事の集計 外した %d 件、様子見 %d 件、戻した %d 件',
            $siteName->value,
            $toDelist->count(),
            $toWait->count(),
            $returned->whereNotNull('delisted_at')->count(),
        ));
    }

    /**
     * @param  Collection<int,Page>  $pages
     * @param  array<string,mixed>  $values
     */
    private function update(Collection $pages, array $values): void
    {
        foreach ($pages->pluck('id')->chunk(1000) as $ids) {
            // 記事の内容は変わらないので、updated_at は動かさない。
            Page::query()->toBase()->whereIn('id', $ids)->update($values);
        }
    }
}
