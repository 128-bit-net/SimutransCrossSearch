<?php

declare(strict_types=1);

namespace App\Actions\SearchPage;

use App\Enums\PakFilter;
use App\Enums\PakSlug;
use App\Models\Page;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class SearchAction
{
    /**
     * @param  array{keyword:string,paks:array<int,int|string>,sites:array<int,string>,page?:int|numeric-string|null}  $data
     * @return LengthAwarePaginator<int,Page>
     */
    public function __invoke(array $data): LengthAwarePaginator
    {
        $query = Page::query()
            ->listed()
            // 絞り込みに使った Pak だけでなく、記事に付いている Pak をすべて表示する。
            ->with('paks')
            ->whereIn('site_name', $data['sites']);

        $this->addPakQuery($query, $data['paks']);
        $this->addKeywordQuery($query, $data['keyword']);

        return $query->orderBy('last_modified', 'desc')
            ->paginate(perPage: 50, page: (int) ($data['page'] ?? 1))
            ->withQueryString();
    }

    /**
     * @param  Builder<Page>  $builder
     * @param  array<int,int|string>  $paks
     */
    private function addPakQuery(Builder $builder, array $paks): void
    {
        $paks = array_map(strval(...), $paks);
        $allFilters = array_column(PakFilter::cases(), 'value');

        // 「その他」を含めて全部選ばれていれば、すべての記事が当てはまる。
        if (array_diff($allFilters, $paks) === []) {
            return;
        }

        $builder->where(function (Builder $builder) use ($paks): void {
            $builder->whereHas('paks', fn (Builder $builder) => $builder->whereIn('slug', $paks));

            if (in_array(PakFilter::Other->value, $paks, true)) {
                $builder->orWhereDoesntHave('paks', fn (Builder $builder) => $builder->whereIn('slug', PakSlug::cases()));
            }
        });
    }

    /**
     * @param  Builder<Page>  $builder
     */
    private function addKeywordQuery(Builder $builder, string $keyword): void
    {
        foreach ((new SplitKeyword)($keyword) as $word) {
            if (! str_starts_with($word, '-')) {
                $pattern = $this->toLikePattern($word);
                $builder->where(function (Builder $builder) use ($pattern): void {
                    $builder->where('title', 'like', $pattern);
                    $builder->orWhere('text', 'like', $pattern);
                });
            } elseif ($word !== '-') {
                $pattern = $this->toLikePattern(substr($word, 1));
                $builder->where('title', 'not like', $pattern);
                $builder->where('text', 'not like', $pattern);
            }
        }
    }

    /**
     * `%` `_` `\` を LIKE の特殊文字ではなく、ただの文字として探す。
     */
    private function toLikePattern(string $word): string
    {
        return '%'.addcslashes($word, '\\%_').'%';
    }
}
