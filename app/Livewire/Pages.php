<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Actions\SearchPage\SearchAction;
use App\Enums\PakFilter;
use App\Enums\SearchOrder;
use App\Enums\SiteName;
use App\Livewire\Attributes\UrlOnLoad;
use App\Models\Page;
use App\Rules\MaxSearchWords;
use App\Support\KeywordHighlighter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\Paginator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\Livewire;

final class Pages extends Component
{
    private const int MAX_KEYWORD_LENGTH = 100;

    private const int MAX_KEYWORD_WORDS = 10;

    #[Validate(['string', 'max:'.self::MAX_KEYWORD_LENGTH, new MaxSearchWords(self::MAX_KEYWORD_WORDS)])]
    #[UrlOnLoad]
    public string $keyword = '';

    #[UrlOnLoad]
    public int $page = 1;

    /**
     * @var array<string|int,bool>
     */
    #[UrlOnLoad]
    public array $paks = [
        PakFilter::Pak64->value => true,
        PakFilter::Pak128->value => true,
        PakFilter::Pak128Jp->value => true,
        PakFilter::Other->value => true,
    ];

    /**
     * @var array<string,bool>
     */
    #[UrlOnLoad]
    public array $sites = [
        SiteName::Japan->value => true,
        SiteName::Twitrans->value => true,
        SiteName::Portal->value => true,
    ];

    #[UrlOnLoad]
    public string $sort = SearchOrder::Newest->value;

    /**
     * `WithPagination`トレイトを外した分、ページネーションリンクの生成元URLを
     * 実際のページURLに合わせる処理（本来はトレイトの`boot()`が担っていた）を
     * ここで肩代わりする。これが無いと、Livewireのアクション経由でページ送り
     * リンクを再生成した際にリンク先がLivewireの内部エンドポイント（POST専用）
     * になってしまい、クリック時に405が返る。
     */
    public function boot(): void
    {
        Paginator::currentPathResolver(fn (): string => Livewire::originalPath());

        // #[UrlOnLoad]経由でハイドレートした配列の値は、真偽値ではなく文字列
        // （以前のURLの'true'/'false'、いまのURLの'1'/'0'）になる。チェックボックスの
        // 表示が実際の選択状態と食い違わないよう、ここで真偽値へ直す。
        $this->paks = $this->normalizedPaks();
        $this->sites = $this->normalizedSites();
        $this->sort = $this->searchOrder()->value;
    }

    /**
     * URLから開いたときだけの処理。
     */
    public function mount(): void
    {
        $this->applyUrlOlderThanOtherFilter();

        // #[Validate]は更新時にしか働かないので、URLで渡されたキーワードはここで検証する。
        try {
            $this->validateOnly('keyword');
        } catch (ValidationException $validationException) {
            $this->setErrorBag($validationException->validator->errors());
        }
    }

    public function render(): View
    {
        return view('livewire.pages');
    }

    /**
     * ページネーションリンクは通常のURL遷移（`?page=N`）で行われ、`#[UrlOnLoad] $page` が
     * 「今何ページ目か」を表す唯一の状態源。検索条件（キーワード・pak・サイト・並び順）を
     * 変えたときは、ここで明示的に1ページ目へ戻す。
     */
    public function onConditionUpdate(): void
    {
        $this->page = 1;
    }

    public function clear(): void
    {
        $this->reset('keyword', 'paks', 'sites', 'sort', 'page');
        $this->resetValidation();
    }

    /**
     * @return LengthAwarePaginator<int, Page>
     */
    #[Computed]
    public function pages(): LengthAwarePaginator
    {
        $pages = (new SearchAction)([
            'keyword' => $this->keyword,
            'paks' => $this->selectedPaks(),
            'sites' => $this->selectedSites(),
            'order' => $this->searchOrder(),
            // #[UrlOnLoad]は型不一致(TypeError)は弾くが、0以下の値はintとして許してしまうため、
            // ?page=-1 のような不正なURLでもここで1に丸める。
            'page' => max(1, $this->page),
        ]);

        // ページネーションリンク（プレーンな<a href>によるURL遷移）に検索条件を
        // 引き継がせる。request()->query()に頼るwithQueryString()はLivewireの
        // AJAXリクエスト中は正しく機能しない（アドレスバーではなくAJAX
        // エンドポイント自体のクエリ文字列を見てしまう）ため、コンポーネントの
        // プロパティから明示的に構築する。
        return $pages->appends([
            'keyword' => $this->keyword,
            'paks' => $this->normalizedPaks(),
            'sites' => $this->normalizedSites(),
            // 既定の並び順は URL に書かない（null は URL に出ない）。
            'sort' => $this->searchOrder() === SearchOrder::Newest ? null : $this->sort,
        ]);
    }

    #[Computed]
    public function highlighter(): KeywordHighlighter
    {
        return new KeywordHighlighter($this->keyword);
    }

    /**
     * URL などから知らない値が入っていれば、既定の並び順にする。
     */
    private function searchOrder(): SearchOrder
    {
        return SearchOrder::tryFrom($this->sort) ?? SearchOrder::Newest;
    }

    /**
     * @return array<int,int|string>
     */
    private function selectedPaks(): array
    {
        return array_keys(array_filter($this->normalizedPaks()));
    }

    /**
     * @return array<int,string>
     */
    private function selectedSites(): array
    {
        return array_keys(array_filter($this->normalizedSites()));
    }

    /**
     * boot()の後に文字列が入ることもあるので（履歴からの復元など）、検索に使う時点でも必ずここを通す。
     *
     * @return array<int|string,bool>
     */
    private function normalizedPaks(): array
    {
        return $this->normalizeSelection(array_column(PakFilter::cases(), 'value'), $this->paks);
    }

    /**
     * @return array<string,bool>
     */
    private function normalizedSites(): array
    {
        return $this->normalizeSelection(array_column(SiteName::cases(), 'value'), $this->sites);
    }

    /**
     * 知らないキーは捨て、値は真偽値にする（(bool) 'false' は true になるのでキャストは使えない）。
     *
     * @param  array<int,string>  $keys
     * @param  array<int|string,mixed>  $selection
     * @return array<string,bool>
     */
    private function normalizeSelection(array $keys, array $selection): array
    {
        $normalized = [];
        foreach ($keys as $key) {
            $normalized[$key] = filter_var($selection[$key] ?? false, FILTER_VALIDATE_BOOL);
        }

        return $normalized;
    }

    /**
     * 「その他」が無かった頃に共有されたURLの意味を保つ。
     *
     * 3つの主なPaksetで絞り込んでいたURLには「その他」を混ぜない。全部選ばれていたURLは
     * 「すべて」の意味なので、「その他」も含める。
     */
    private function applyUrlOlderThanOtherFilter(): void
    {
        $paks = request()->query('paks');
        if (! is_array($paks) || array_key_exists(PakFilter::Other->value, $paks)) {
            return;
        }

        $this->paks[PakFilter::Other->value] = ! in_array(false, $this->normalizedPaks(), true);
    }
}
