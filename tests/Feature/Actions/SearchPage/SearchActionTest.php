<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\SearchPage;

use App\Actions\SearchPage\SearchAction;
use App\Enums\PakFilter;
use App\Enums\PakSlug;
use App\Enums\SearchOrder;
use App\Enums\SiteName;
use App\Models\Page;
use App\Models\Pak;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\TestCase;

final class SearchActionTest extends TestCase
{
    use RefreshDatabase;

    private Pak $pak128;

    private Pak $pak64;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pak128 = Pak::factory()->create(['slug' => PakSlug::Pak128]);
        $this->pak64 = Pak::factory()->create(['slug' => PakSlug::Pak64]);
    }

    public function test_filters_by_site_and_pak(): void
    {
        $page1 = Page::factory()->create(['site_name' => SiteName::Japan]);
        $page1->paks()->attach($this->pak128);

        $page2 = Page::factory()->create(['site_name' => SiteName::Portal]);
        $page2->paks()->attach($this->pak128);

        $page3 = Page::factory()->create(['site_name' => SiteName::Japan]);
        $page3->paks()->attach($this->pak64);

        $searchAction = new SearchAction;

        $result = $searchAction([
            'keyword' => '',
            'sites' => [SiteName::Japan->value],
            'paks' => [PakSlug::Pak128->value],
        ]);

        $this->assertCount(1, $result);
        $this->assertSame($page1->id, $result->first()->id);
    }

    public function test_filters_by_keyword_including_exclude_logic(): void
    {
        $page1 = Page::factory()->create([
            'site_name' => SiteName::Japan,
            'title' => 'Train Addon',
            'text' => 'This is a train',
        ]);
        $page1->paks()->attach($this->pak128);

        $page2 = Page::factory()->create([
            'site_name' => SiteName::Japan,
            'title' => 'Bus Addon',
            'text' => 'This is a bus',
        ]);
        $page2->paks()->attach($this->pak128);

        $page3 = Page::factory()->create([
            'site_name' => SiteName::Japan,
            'title' => 'Electric Train Addon',
            'text' => 'This is an electric train',
        ]);
        $page3->paks()->attach($this->pak128);

        $searchAction = new SearchAction;

        $baseQuery = [
            'sites' => [SiteName::Japan->value],
            'paks' => [PakSlug::Pak128->value],
        ];

        // Search for 'Train'
        $result = $searchAction(array_merge($baseQuery, ['keyword' => 'Train']));
        $this->assertCount(2, $result); // page1, page3

        // Search for 'Train -Electric'
        $result = $searchAction(array_merge($baseQuery, ['keyword' => 'Train -Electric']));
        $this->assertCount(1, $result); // page1 only

        // Search for 'Bus'
        $result = $searchAction(array_merge($baseQuery, ['keyword' => 'Bus']));
        $this->assertCount(1, $result); // page2
        $this->assertSame($page2->id, $result->first()->id);
    }

    public function test_delisted_pages_are_not_found(): void
    {
        $listed = Page::factory()->create(['site_name' => SiteName::Japan, 'title' => 'Bus']);
        Page::factory()->create(['site_name' => SiteName::Japan, 'title' => 'Bus', 'delisted_at' => now()]);

        $result = (new SearchAction)([
            'keyword' => 'Bus',
            'sites' => [SiteName::Japan->value],
            'paks' => array_column(PakFilter::cases(), 'value'),
        ]);

        $this->assertSame([$listed->id], collect($result->items())->pluck('id')->all());
    }

    public function test_orders_by_last_modified_desc(): void
    {
        $page1 = Page::factory()->create([
            'site_name' => SiteName::Japan,
            'last_modified' => now()->subDays(2),
        ]);
        $page1->paks()->attach($this->pak128);

        $page2 = Page::factory()->create([
            'site_name' => SiteName::Japan,
            'last_modified' => now(),
        ]);
        $page2->paks()->attach($this->pak128);

        $page3 = Page::factory()->create([
            'site_name' => SiteName::Japan,
            'last_modified' => now()->subDays(1),
        ]);
        $page3->paks()->attach($this->pak128);

        $searchAction = new SearchAction;

        $result = $searchAction([
            'keyword' => '',
            'sites' => [SiteName::Japan->value],
            'paks' => [PakSlug::Pak128->value],
        ]);

        $this->assertCount(3, $result);
        $this->assertSame($page2->id, $result->items()[0]->id);
        $this->assertSame($page3->id, $result->items()[1]->id);
        $this->assertSame($page1->id, $result->items()[2]->id);
    }

    /**
     * @return array<string,array{string}>
     */
    public static function unicodeSpaces(): array
    {
        return [
            '半角' => [' '],
            '全角' => ["\u{3000}"],
            '全角と半角の混在' => [" \u{3000} "],
            'ノーブレーク' => ["\u{00A0}"],
            'タブ' => ["\t"],
        ];
    }

    #[DataProvider('unicodeSpaces')]
    public function test_splits_keyword_by_unicode_spaces(string $space): void
    {
        $both = $this->createPage('N700系 新幹線', '本文A');
        $this->createPage('0系 新幹線', '本文B');
        $this->createPage('N700 の模型', '本文C');

        $this->assertSame([$both->id], $this->searchIds('新幹線'.$space.'N700'));
        $this->assertSame([$both->id], $this->searchIds($space.'新幹線'.$space.'-本文B'.$space));
    }

    public function test_like_wildcards_are_searched_as_literal_characters(): void
    {
        $percent = $this->createPage('増量トラック', '積載量が100%増えます');
        $underscore = $this->createPage('snake_case_bus', '本文');
        $backslash = $this->createPage('インストール先', 'C:\simutrans\addons');
        $plain = $this->createPage('snakeXcase', '積載量が100トン');

        $this->assertSame([$percent->id], $this->searchIds('100%'));
        $this->assertSame([$underscore->id], $this->searchIds('snake_case'));
        $this->assertSame([$backslash->id], $this->searchIds('simutrans\addons'));

        $this->assertEqualsCanonicalizing([$underscore->id, $backslash->id, $plain->id], $this->searchIds('-100%'));
        $this->assertEqualsCanonicalizing([$percent->id, $backslash->id, $plain->id], $this->searchIds('-snake_case'));
        $this->assertEqualsCanonicalizing([$percent->id, $underscore->id, $plain->id], $this->searchIds('-simutrans\addons'));
    }

    public function test_voiced_marks_are_distinguished(): void
    {
        $bus = $this->createPage('路線バス', '本文A');
        $path = $this->createPage('インストール先のパス', '本文B');
        $textOnly = $this->createPage('大型車', '観光バスの詰め合わせ');

        $this->assertEqualsCanonicalizing([$bus->id, $textOnly->id], $this->searchIds('バス'));
        $this->assertSame([$path->id], $this->searchIds('パス'));
        $this->assertSame([$path->id], $this->searchIds('-バス'));
    }

    /**
     * @return array<string,array{string,string}>
     */
    public static function sameWords(): array
    {
        return [
            'ひらがなとカタカナ' => ['路線バス', 'ばす'],
            '半角カナ' => ['ｷﾊ40系', 'キハ'],
            '半角カナの濁点' => ['ﾃﾞｨｰｾﾞﾙ機関車', 'ディーゼル'],
            '半角カナの濁点とひらがな' => ['ﾔｰﾄﾞ', 'やーど'],
            '半角カナの語' => ['路線バス', 'ﾊﾞｽ'],
            '小さい仮名' => ['ディーゼル', 'デイーゼル'],
            '全角の英数字と仮名' => ['Ｎ７００のりば', 'n700のりば'],
            'アクセント記号' => ['Škoda', 'Skoda'],
        ];
    }

    #[DataProvider('sameWords')]
    public function test_other_differences_of_characters_are_ignored(string $title, string $keyword): void
    {
        $page = $this->createPage($title, '本文');

        $this->assertSame([$page->id], $this->searchIds($keyword));
    }

    public function test_zero_can_be_excluded(): void
    {
        $this->createPage('0系', '本文A');
        $other = $this->createPage('N系', '本文B');

        $this->assertSame([$other->id], $this->searchIds('-0'));
    }

    public function test_invalid_utf8_keyword_matches_nothing_instead_of_failing(): void
    {
        $this->createPage('タイトル', '本文');

        $this->assertSame([], $this->searchIds("\xFF\xFE"));
    }

    public function test_other_filter_returns_only_pages_without_any_major_pak(): void
    {
        $withoutPak = Page::factory()->create(['site_name' => SiteName::Portal]);
        $pak64Page = Page::factory()->create(['site_name' => SiteName::Portal]);
        $pak64Page->paks()->attach($this->pak64);
        $pak128Page = Page::factory()->create(['site_name' => SiteName::Portal]);
        $pak128Page->paks()->attach($this->pak128);

        $all = array_column(PakFilter::cases(), 'value');

        $this->assertSame([$withoutPak->id], $this->searchIds('', [PakFilter::Other->value]));
        $this->assertSame([$pak64Page->id], $this->searchIds('', [PakFilter::Pak64->value]));
        $this->assertEqualsCanonicalizing(
            [$withoutPak->id, $pak64Page->id],
            $this->searchIds('', [PakFilter::Pak64->value, PakFilter::Other->value]),
        );
        $this->assertEqualsCanonicalizing([$withoutPak->id, $pak64Page->id, $pak128Page->id], $this->searchIds('', $all));
        $this->assertSame([], $this->searchIds('', []));
    }

    public function test_other_filter_does_not_escape_site_and_keyword_conditions(): void
    {
        // 「その他」は OR で足すので、括弧が外れるとサイトや語の条件を無視してしまう。
        $hit = Page::factory()->create(['site_name' => SiteName::Portal, 'title' => 'pak192 comic bus', 'text' => '本文']);
        Page::factory()->create(['site_name' => SiteName::Portal, 'title' => 'pak96 train', 'text' => '本文']);
        Page::factory()->create(['site_name' => SiteName::Japan, 'title' => 'pak48 bus', 'text' => '本文']);

        $result = (new SearchAction)([
            'keyword' => 'bus',
            'sites' => [SiteName::Portal->value],
            'paks' => [PakFilter::Pak64->value, PakFilter::Other->value],
        ]);

        $this->assertSame([$hit->id], $result->pluck('id')->all());
    }

    public function test_narrowing_by_pak_keeps_every_pak_of_the_page(): void
    {
        $page = Page::factory()->create(['site_name' => SiteName::Portal]);
        $page->paks()->attach([$this->pak64->id, $this->pak128->id]);

        $result = (new SearchAction)([
            'keyword' => '',
            'sites' => [SiteName::Portal->value],
            'paks' => [PakFilter::Pak64->value],
        ]);

        $this->assertEqualsCanonicalizing(
            [PakSlug::Pak64, PakSlug::Pak128],
            $result->first()->paks->pluck('slug')->all(),
        );
    }

    public function test_title_first_order_puts_pages_with_every_word_in_the_title_first(): void
    {
        $newest = $this->createPage('橋の作り方', '京急のバスも使う', '2026-12-04');
        $oneWord = $this->createPage('京急の駅', 'バスの停留所', '2026-12-03');
        $titleNew = $this->createPage('京急バス', '本文', '2026-12-02');
        $titleOld = $this->createPage('ﾊﾞｽ 京急', '本文', '2026-12-01');
        $similar = $this->createPage('京急パス', '京急のバス', '2026-11-30');

        $this->assertSame(
            [$titleNew->id, $titleOld->id, $newest->id, $oneWord->id, $similar->id],
            $this->searchIds('京急 バス -船', order: SearchOrder::TitleFirst),
        );
        $this->assertSame(
            [$newest->id, $oneWord->id, $titleNew->id, $titleOld->id, $similar->id],
            $this->searchIds('京急 バス -船'),
        );
    }

    public function test_title_first_order_without_a_word_to_find_is_newest_first(): void
    {
        $old = $this->createPage('bus', '本文', '2026-12-01');
        $new = $this->createPage('train', '本文', '2026-12-02');

        $this->assertSame([$new->id, $old->id], $this->searchIds('', order: SearchOrder::TitleFirst));
        $this->assertSame([$new->id, $old->id], $this->searchIds('-ship', order: SearchOrder::TitleFirst));
    }

    private function createPage(string $title, string $text, string $lastModified = '2026-01-01'): Page
    {
        $page = Page::factory()->create(['site_name' => SiteName::Japan, 'title' => $title, 'text' => $text, 'last_modified' => $lastModified]);
        $page->paks()->attach($this->pak128);

        return $page;
    }

    /**
     * @param  array<int,string>  $paks
     * @return array<int,int>
     */
    private function searchIds(string $keyword, array $paks = ['128'], SearchOrder $order = SearchOrder::Newest): array
    {
        return (new SearchAction)([
            'keyword' => $keyword,
            'sites' => array_column(SiteName::cases(), 'value'),
            'paks' => $paks,
            'order' => $order,
        ])->pluck('id')->all();
    }
}
