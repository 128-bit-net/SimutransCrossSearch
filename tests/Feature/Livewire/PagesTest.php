<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire;

use App\Enums\PakFilter;
use App\Enums\PakSlug;
use App\Enums\SearchOrder;
use App\Enums\SiteName;
use App\Livewire\Pages;
use App\Models\Page;
use App\Models\Pak;
use App\Models\RawPage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Tests\Feature\TestCase;

final class PagesTest extends TestCase
{
    public function test_renders_successfully(): void
    {
        Livewire::test(Pages::class)
            ->assertOk();
    }

    public function test_default_state_selects_all_paks_and_sites(): void
    {
        Livewire::test(Pages::class)
            ->assertSet('paks', [
                PakSlug::Pak64->value => true,
                PakSlug::Pak128->value => true,
                PakSlug::Pak128Jp->value => true,
                PakFilter::Other->value => true,
            ])
            ->assertSet('sites', [
                SiteName::Japan->value => true,
                SiteName::Twitrans->value => true,
                SiteName::Portal->value => true,
            ]);
    }

    public function test_condition_update_resets_page_to_one(): void
    {
        Livewire::test(Pages::class)
            ->set('page', 3)
            ->call('onConditionUpdate')
            ->assertSet('page', 1);
    }

    public function test_changing_a_checkbox_searches_with_the_same_action_as_the_search_button(): void
    {
        $crawler = new Crawler(Livewire::test(Pages::class)->html());

        // チェックは7つとも、変えるとすぐ検索する囲みの中にある。
        $this->assertCount(7, $crawler->filter('input[type="checkbox"]'));
        $this->assertCount(7, $crawler->filterXPath('//*[@*[name()="wire:change"]="onConditionUpdate"]//input[@type="checkbox"]'));
    }

    public function test_livewire_does_not_write_the_url_by_itself(): void
    {
        // URL と履歴は pages-history.blade.php がまとめて書く。Livewire も書くと、「戻る」が何回も要る。
        $testable = Livewire::withQueryParams(['keyword' => 'bus', 'page' => '2'])->test(Pages::class);

        $testable->assertSet('keyword', 'bus')->assertSet('page', 2);
        $this->assertArrayNotHasKey('url', $testable->effects);
    }

    public function test_pagination_links_do_not_point_to_the_livewire_update_endpoint(): void
    {
        // WithPagination除去に伴い、ページネーションリンクの生成元パスをboot()で
        // 明示的に補っている(Livewire::originalPath())。これが無いと、Livewireの
        // アクション経由で再描画した際にリンク先がPOST専用の内部updateエンドポイント
        // になり、通常のリンククリック(GET)が405になる回帰を防ぐテスト。
        $pak = Pak::factory()->create(['slug' => PakSlug::Pak128]);
        // Fakerの乱数urlは60件生成すると衝突しうる(raw_pages/pagesのurlユニーク制約)ため、
        // テストの再現性を優先して明示的にユニークなurlを採番する。
        for ($i = 0; $i < 60; $i++) {
            $page = Page::factory()->create([
                'site_name' => SiteName::Japan,
                'url' => "https://example.test/page-{$i}",
                'raw_page_id' => RawPage::factory()->create(['url' => "https://example.test/raw-{$i}"])->id,
            ]);
            $page->paks()->attach($pak);
        }

        $html = Livewire::test(Pages::class)
            ->call('onConditionUpdate')
            ->html();

        $this->assertMatchesRegularExpression('#href="[^"]*[?&](amp;)?page=2[^"]*"#', $html);
        $this->assertStringNotContainsString('/update?', $html);
        $this->assertStringNotContainsString('/update&amp;', $html);
    }

    public function test_pagination_links_preserve_search_conditions_across_pages(): void
    {
        // 検索キーワード等がページネーションリンク（プレーンな<a href>によるURL遷移）に
        // 引き継がれず、2ページ目に遷移すると検索条件が失われる不具合の回帰テスト。
        $pak = Pak::factory()->create(['slug' => PakSlug::Pak128]);
        for ($i = 0; $i < 60; $i++) {
            $page = Page::factory()->create([
                'site_name' => SiteName::Japan,
                'title' => "Locomotive Addon {$i}",
                'url' => "https://example.test/loco-{$i}",
                'raw_page_id' => RawPage::factory()->create(['url' => "https://example.test/loco-raw-{$i}"])->id,
            ]);
            $page->paks()->attach($pak);
        }

        $html = Livewire::test(Pages::class)
            ->set('keyword', 'Locomotive')
            ->set('sort', SearchOrder::TitleFirst->value)
            ->set('paks.'.PakSlug::Pak64->value, false)
            ->call('onConditionUpdate')
            ->html();

        $this->assertMatchesRegularExpression('#href="[^"]*[?&](amp;)?page=2[^"]*"#', $html);
        $this->assertMatchesRegularExpression('#href="[^"]*keyword=Locomotive[^"]*"#', $html);
        $this->assertMatchesRegularExpression('#href="[^"]*sort=title[^"]*"#', $html);
        $this->assertMatchesRegularExpression('#href="[^"]*paks%5B'.PakSlug::Pak64->value.'%5D=0[^"]*"#', $html);
    }

    public function test_paks_and_sites_are_normalized_to_booleans_after_url_hydration(): void
    {
        // #[Url]によるクエリ文字列からの配列ハイドレートは値が真偽値ではなく
        // 文字列'0'/'1'になる。PHP側のarray_filter等では'0'はfalsy値として
        // 扱われ検索フィルタは正しく動作するが、フロントに送られるJSON上は
        // 非空文字列としてtruthyに評価され、チェックボックスの表示が実際の
        // 選択状態を反映しなくなる不具合の回帰テスト。assertSetはゆるい比較
        // ('0' == false は true)のため検知できず、instance()の値を厳密に
        // 比較する。
        $testable = Livewire::withQueryParams([
            'paks' => ['64' => '0', '128' => '1', '128-japan' => '1', 'other' => '0'],
            'sites' => ['japan' => '1', 'twitrans' => '0', 'portal' => '1'],
        ])->test(Pages::class);

        $this->assertSame([
            PakSlug::Pak64->value => false,
            PakSlug::Pak128->value => true,
            PakSlug::Pak128Jp->value => true,
            PakFilter::Other->value => false,
        ], $testable->instance()->paks);
        $this->assertSame([
            SiteName::Japan->value => true,
            SiteName::Twitrans->value => false,
            SiteName::Portal->value => true,
        ], $testable->instance()->sites);
    }

    public function test_clear_resets_keyword_paks_sites_and_page(): void
    {
        Livewire::test(Pages::class)
            ->set('keyword', 'foo')
            ->set('paks.'.PakSlug::Pak64->value, false)
            ->set('sites.'.SiteName::Japan->value, false)
            ->set('sort', SearchOrder::TitleFirst->value)
            ->set('page', 3)
            ->call('clear')
            ->assertSet('keyword', '')
            ->assertSet('sort', SearchOrder::Newest->value)
            ->assertSet('page', 1)
            ->assertSet('paks.'.PakSlug::Pak64->value, true)
            ->assertSet('sites.'.SiteName::Japan->value, true);
    }

    public function test_sort_from_the_url_is_applied_to_the_results(): void
    {
        $pak = Pak::factory()->create(['slug' => PakSlug::Pak128]);
        Page::factory()->create(['title' => 'New page', 'text' => 'bus', 'last_modified' => '2026-12-02'])->paks()->attach($pak);
        Page::factory()->create(['title' => 'Old bus', 'text' => 'text', 'last_modified' => '2026-12-01'])->paks()->attach($pak);
        $titles = fn (string $sort): array => Livewire::withQueryParams(['keyword' => 'bus', 'sort' => $sort])
            ->test(Pages::class)->instance()->pages->pluck('title')->all();

        $this->assertSame(['Old bus', 'New page'], $titles('title'));
        $this->assertSame(['New page', 'Old bus'], $titles('newest'));
        $this->assertSame(['New page', 'Old bus'], $titles('unknown'));
    }

    public function test_sort_is_offered_only_when_there_is_a_word_to_find(): void
    {
        Livewire::test(Pages::class)
            ->assertDontSee('並び順')
            ->set('keyword', '-bus')
            ->assertDontSee('並び順')
            ->set('keyword', 'bus')
            ->assertSee('並び順')
            ->set('keyword', str_repeat('あ', 101))
            ->assertDontSee('並び順');
    }

    public function test_negative_page_is_clamped_to_one(): void
    {
        $results = Livewire::test(Pages::class)
            ->set('page', -1)
            ->instance()
            ->pages;

        $this->assertSame(1, $results->currentPage());
    }

    public function test_keyword_over_max_length_fails_validation(): void
    {
        Livewire::test(Pages::class)
            ->set('keyword', str_repeat('あ', 100))
            ->assertHasNoErrors()
            ->set('keyword', str_repeat('あ', 101))
            ->assertHasErrors(['keyword' => 'max']);
    }

    public function test_search_results_reflect_keyword_filter(): void
    {
        $pak = Pak::factory()->create(['slug' => PakSlug::Pak128]);

        $matching = Page::factory()->create([
            'site_name' => SiteName::Japan,
            'title' => 'Steam Locomotive Addon',
        ]);
        $matching->paks()->attach($pak);

        $other = Page::factory()->create([
            'site_name' => SiteName::Japan,
            'title' => 'Bus Addon',
        ]);
        $other->paks()->attach($pak);

        $testable = Livewire::test(Pages::class)
            ->set('keyword', 'Locomotive');

        $results = $testable->instance()->pages;

        $this->assertCount(1, $results);
        $this->assertSame($matching->id, $results->first()->id);
    }

    /**
     * @return array<string,array{string,bool}>
     */
    public static function urlBooleans(): array
    {
        return [
            'JS が書く false' => ['false', false],
            'JS が書く true' => ['true', true],
            'ページ送りが書く 0' => ['0', false],
            'ページ送りが書く 1' => ['1', true],
            '空' => ['', false],
        ];
    }

    #[DataProvider('urlBooleans')]
    public function test_url_filter_values_are_applied_to_state_and_results(string $value, bool $selected): void
    {
        [$pak64Page, $pak128Page] = $this->createPak64AndPak128Pages();

        $testable = Livewire::withQueryParams([
            'paks' => ['64' => $value, '128' => 'true', '128-japan' => 'true', 'other' => 'true'],
            'sites' => ['japan' => 'true', 'twitrans' => $value, 'portal' => 'true'],
        ])->test(Pages::class);

        $this->assertSame($selected, $testable->instance()->paks['64']);
        $this->assertSame($selected, $testable->instance()->sites['twitrans']);
        $this->assertEqualsCanonicalizing(
            $selected ? [$pak64Page->id, $pak128Page->id] : [$pak128Page->id],
            $testable->instance()->pages->pluck('id')->all(),
        );
    }

    public function test_string_filter_values_set_after_boot_are_still_treated_as_booleans(): void
    {
        // boot() の後に URL 由来の文字列が入っても（履歴の「戻る」など）、検索とページ送りは崩れない。
        // set() は1回ごとに1リクエストなので、直前に入れた値だけが文字列のまま残る。
        [$pak64Page, $pak128Page] = $this->createPak64AndPak128Pages();
        $pak128Page->update(['site_name' => SiteName::Twitrans]);

        $byPak = Livewire::test(Pages::class)
            ->set('paks', ['64' => 'false', '128' => 'true', '128-japan' => 'false', 'other' => 'false'])
            ->instance()
            ->pages;
        $this->assertSame([$pak128Page->id], $byPak->pluck('id')->all());
        $this->assertStringContainsString('paks[64]=0', urldecode($byPak->url(2)));

        $bySite = Livewire::test(Pages::class)
            ->set('sites', ['japan' => 'true', 'twitrans' => 'false', 'portal' => 'false'])
            ->instance()
            ->pages;
        $this->assertSame([$pak64Page->id], $bySite->pluck('id')->all());
        $this->assertStringContainsString('sites[twitrans]=0', urldecode($bySite->url(2)));
    }

    /**
     * @return array<string,array{array<string,string>,bool}>
     */
    public static function urlsWithoutOther(): array
    {
        return [
            'pak の指定なし' => [[], true],
            '3つとも選択' => [['64' => '1', '128' => '1', '128-japan' => '1'], true],
            '絞り込みあり' => [['64' => 'true', '128' => 'false', '128-japan' => 'true'], false],
            '全部外し' => [['64' => '0', '128' => '0', '128-japan' => '0'], false],
            'その他を明示' => [['64' => '0', '128' => '0', '128-japan' => '0', 'other' => '1'], true],
        ];
    }

    /**
     * @param  array<string,string>  $paks
     */
    #[DataProvider('urlsWithoutOther')]
    public function test_shared_urls_older_than_the_other_filter_keep_their_meaning(array $paks, bool $other): void
    {
        $testable = Livewire::withQueryParams($paks === [] ? [] : ['paks' => $paks])->test(Pages::class);

        $this->assertSame($other, $testable->instance()->paks[PakFilter::Other->value]);
    }

    public function test_pages_without_major_pak_are_listed_with_other_badge(): void
    {
        $page = Page::factory()->create(['site_name' => SiteName::Portal, 'title' => 'pak192 comic addon']);

        $testable = Livewire::test(Pages::class)
            ->assertSee('pak192 comic addon');

        $this->assertSame([$page->id], $testable->instance()->pages->pluck('id')->all());
        $this->assertMatchesRegularExpression('#<span[^>]*>その他</span>#u', $testable->html());

        $testable->set('paks.'.PakFilter::Other->value, false)
            ->assertDontSee('pak192 comic addon');
    }

    /**
     * @return array<string,array{string}>
     */
    public static function tooLongKeywords(): array
    {
        return [
            '文字数' => [str_repeat('長', 101)],
            '語数' => ['a b c d e f g h i j k'],
        ];
    }

    #[DataProvider('tooLongKeywords')]
    public function test_results_are_not_shown_together_with_a_keyword_error(string $keyword): void
    {
        $page = Page::factory()->create(['site_name' => SiteName::Portal, 'title' => '常に見えるはずの記事']);

        // 検索欄から
        $testable = Livewire::test(Pages::class)
            ->assertSee($page->title)
            ->set('keyword', $keyword)
            ->call('onConditionUpdate')
            ->assertHasErrors('keyword')
            ->assertSee('以下で指定してください')
            ->assertDontSee($page->title)
            ->assertDontSee('該当なし');

        // リセットすればエラーも消えて一覧に戻る
        $testable->call('clear')
            ->assertHasNoErrors()
            ->assertSee($page->title);

        // 共有された URL から
        Livewire::withQueryParams(['keyword' => $keyword])
            ->test(Pages::class)
            ->assertHasErrors('keyword')
            ->assertDontSee($page->title)
            ->assertDontSee('該当なし');
    }

    public function test_ten_words_are_accepted(): void
    {
        Livewire::test(Pages::class)
            ->set('keyword', "a b c d e\u{3000}f g h i j")
            ->assertHasNoErrors();
    }

    public function test_result_count_is_always_shown(): void
    {
        $this->assertSame('0件', $this->statusText(Livewire::test(Pages::class)->html()));

        Page::factory()->create(['site_name' => SiteName::Portal, 'title' => '1件だけ当たる記事', 'text' => '本文']);
        $html = Livewire::test(Pages::class)->html();
        $this->assertSame('1件', $this->statusText($html));
        $this->assertStringNotContainsString('<nav', $html);

        for ($i = 0; $i < 59; $i++) {
            Page::factory()->create([
                'site_name' => SiteName::Portal,
                'url' => 'https://example.test/count-'.$i,
                'raw_page_id' => RawPage::factory()->create(['url' => 'https://example.test/count-raw-'.$i])->id,
            ]);
        }

        $html = Livewire::withQueryParams(['page' => 2])->test(Pages::class)->html();
        $this->assertSame('60件中 51〜60件目', $this->statusText($html));
        // スマホ幅のページ送りにも、今のページと全体のページ数が出る。
        $this->assertStringContainsString('</span>2 / 2</span>', $html);
    }

    public function test_result_count_is_empty_while_the_keyword_is_invalid(): void
    {
        // 読み上げは同じ要素の中身の変化で伝わるので、エラー中も要素自体は残す。
        $html = Livewire::test(Pages::class)->set('keyword', str_repeat('長', 101))->html();

        $this->assertSame('', $this->statusText($html));
    }

    public function test_results_show_the_text_around_the_keyword(): void
    {
        Page::factory()->create([
            'site_name' => SiteName::Portal,
            'title' => '寝台電車セット',
            'text' => 'ページの先頭の案内。'.str_repeat('長い前置き。', 20).'ここで寝台電車を配布します。',
        ]);

        Livewire::test(Pages::class)
            ->assertSee('ページの先頭の案内。')
            ->assertDontSeeHtml('<mark')
            ->set('keyword', '寝台電車 -貨車')
            ->assertDontSee('ページの先頭の案内。')
            ->assertSeeHtml('寝台電車</mark>セット')
            ->assertSeeHtml('寝台電車</mark>を配布します。');
    }

    public function test_html_in_search_results_is_escaped(): void
    {
        Page::factory()->create([
            'site_name' => SiteName::Portal,
            'title' => '<b>bus</b>',
            'text' => '<img src=x onerror=alert(1)> bus',
        ]);

        foreach (['', 'bus', '<img', 'b'] as $keyword) {
            Livewire::test(Pages::class)
                ->set('keyword', $keyword)
                ->assertSee('1件')
                ->assertDontSeeHtml('<img')
                ->assertDontSeeHtml('<b>');
        }
    }

    /**
     * @return array{Page,Page}
     */
    private function createPak64AndPak128Pages(): array
    {
        $pak64Page = Page::factory()->create(['site_name' => SiteName::Japan]);
        $pak64Page->paks()->attach(Pak::factory()->create(['slug' => PakSlug::Pak64]));

        $pak128Page = Page::factory()->create(['site_name' => SiteName::Japan]);
        $pak128Page->paks()->attach(Pak::factory()->create(['slug' => PakSlug::Pak128]));

        return [$pak64Page, $pak128Page];
    }

    /**
     * 件数の表示（検索中の文言を除く）。
     */
    private function statusText(string $html): string
    {
        $this->assertSame(1, preg_match('#role="status".*?<span wire:loading.remove>(.*?)</span>#s', $html, $matches));

        return trim((string) preg_replace('/<!--.*?-->|\s+/s', ' ', $matches[1] ?? ''));
    }
}
