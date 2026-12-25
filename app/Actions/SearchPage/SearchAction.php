<?php

declare(strict_types=1);

namespace App\Actions\SearchPage;

use App\Enums\PakFilter;
use App\Enums\PakSlug;
use App\Enums\SearchOrder;
use App\Models\Page;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class SearchAction
{
    /**
     * @param  array{keyword:string,paks:array<int,int|string>,sites:array<int,string>,order?:SearchOrder,page?:int|numeric-string|null}  $data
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

        if (($data['order'] ?? SearchOrder::Newest) === SearchOrder::TitleFirst) {
            $this->addTitleFirstOrder($query, $data['keyword']);
        }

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
                $builder->where(fn (Builder $builder) => $this->addWordQuery($builder, $word));
            } elseif ($word !== '-') {
                $builder->whereNot(fn (Builder $builder) => $this->addWordQuery($builder, substr($word, 1)));
            }
        }
    }

    /**
     * 題名か本文に語を含む記事。
     *
     * 列の照合順序は濁点・半濁点を区別せず、「バス」で「パス」も当たる。仮名を含む語だけ、区別する照合順序で探す。
     * 仮名の無い語でも区別すると、「Skoda」で「Škoda」が当たらなくなる。
     *
     * @param  Builder<Page>  $builder
     */
    private function addWordQuery(Builder $builder, string $word): void
    {
        if (! $this->hasKana($word)) {
            $pattern = $this->toLikePattern($word);
            $builder->where('title', 'like', $pattern)->orWhere('text', 'like', $pattern);

            return;
        }

        foreach ($this->toKanaPatterns($word) as $pattern) {
            $builder->orWhereRaw('title like ? collate utf8mb4_0900_as_ci', [$pattern])
                ->orWhereRaw('text like ? collate utf8mb4_0900_as_ci', [$pattern]);
        }
    }

    /**
     * 除外しない語をすべて題名に含む記事を先にする。語の探し方は addWordQuery と同じ。
     *
     * @param  Builder<Page>  $builder
     */
    private function addTitleFirstOrder(Builder $builder, string $keyword): void
    {
        $conditions = [];
        $patterns = [];
        foreach ((new SplitKeyword)($keyword) as $word) {
            if (str_starts_with($word, '-')) {
                continue;
            }

            if ($this->hasKana($word)) {
                $conditions[] = '(title like ? collate utf8mb4_0900_as_ci or title like ? collate utf8mb4_0900_as_ci)';
                array_push($patterns, ...$this->toKanaPatterns($word));
            } else {
                $conditions[] = 'title like ?';
                $patterns[] = $this->toLikePattern($word);
            }
        }

        if ($conditions !== []) {
            $builder->orderByRaw('('.implode(' and ', $conditions).') desc', $patterns);
        }
    }

    private function hasKana(string $word): bool
    {
        return preg_match('/[\p{Hiragana}\p{Katakana}]/u', $word) === 1;
    }

    /**
     * 半角カナの濁点は1文字に数えるので、全角の語とは当たらない。全角と半角の両方の書き方で探す。
     *
     * @return array{string,string}
     */
    private function toKanaPatterns(string $word): array
    {
        $fullWidth = mb_convert_kana($word, 'KV');

        return [$this->toLikePattern($fullWidth), $this->toLikePattern(mb_convert_kana($fullWidth, 'kh'))];
    }

    /**
     * `%` `_` `\` を LIKE の特殊文字ではなく、ただの文字として探す。
     */
    private function toLikePattern(string $word): string
    {
        return '%'.addcslashes($word, '\\%_').'%';
    }
}
