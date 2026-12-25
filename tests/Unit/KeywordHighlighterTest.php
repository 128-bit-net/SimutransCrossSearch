<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\KeywordHighlighter;
use PHPUnit\Framework\Attributes\DataProvider;

final class KeywordHighlighterTest extends TestCase
{
    /**
     * @return array<string,array{string,string,string}>
     */
    public static function highlights(): array
    {
        return [
            '語なし' => ['', 'bus', 'bus'],
            '除外の語だけ' => ['-bus', 'bus', 'bus'],
            '2語' => ['赤い 電車', '赤い電車と青い電車', '[赤い][電車]と青い[電車]'],
            '重なる語は長い方' => ['電車 寝台電車', '寝台電車と電車', '[寝台電車]と[電車]'],
            '大文字と小文字' => ['BUS', 'Bus', '[Bus]'],
            '全角と半角' => ['ef65', 'ＥＦ６５形', '[ＥＦ６５]形'],
            'ひらがなとカタカナ' => ['ばす', 'バス停', '[バス]停'],
            '全角の語で半角カナ' => ['バス', 'ﾊﾞｽ停', '[ﾊﾞｽ]停'],
            '半角カナの語' => ['ﾊﾞｽ', 'バス停とﾊﾞｽ停とハス', '[バス]停と[ﾊﾞｽ]停とハス'],
            '正規表現の記号' => ['a.c /(', 'abc a.c /(', 'abc [a.c] [/(]'],
            '当たらない' => ['電車', '客車', '客車'],
        ];
    }

    #[DataProvider('highlights')]
    public function test_matched_words_are_marked(string $keyword, string $text, string $expected): void
    {
        $this->assertSame($expected, $this->plain((new KeywordHighlighter($keyword))->highlight($text)->toHtml()));
    }

    public function test_html_in_the_page_is_escaped(): void
    {
        $highlighter = new KeywordHighlighter('<b> & amp');
        $text = '<b>1 & 2</b> &amp;';

        $this->assertSame('[&lt;b&gt;]1 [&amp;] 2&lt;/b&gt; [&amp;][amp];', $this->plain($highlighter->highlight($text)->toHtml()));
        $this->assertSame('[&lt;b&gt;]1 [&amp;] 2&lt;/b&gt; [&amp;][amp];', $this->plain($highlighter->excerpt($text)->toHtml()));
    }

    public function test_excerpt_starts_a_little_before_the_first_match(): void
    {
        $excerpt = $this->excerpt('電車', str_repeat('前', 100).'電車'.str_repeat('後', 100));

        $this->assertSame('…'.str_repeat('前', 30).'[電車]'.str_repeat('後', 57).'…', $excerpt);
    }

    public function test_excerpt_starts_at_the_head_when_the_match_is_near_it_or_missing(): void
    {
        $this->assertSame(str_repeat('前', 30).'[電車]', $this->excerpt('電車', str_repeat('前', 30).'電車'));
        $this->assertSame(str_repeat('前', 89).'…', $this->excerpt('電車', str_repeat('前', 100)));
    }

    public function test_long_word_is_not_cut(): void
    {
        $word = str_repeat('長', 100);

        $this->assertSame('…'.str_repeat('前', 30)."[{$word}]…", $this->excerpt($word, str_repeat('前', 50).$word.'後ろ'));
    }

    private function excerpt(string $keyword, string $text): string
    {
        return $this->plain((new KeywordHighlighter($keyword))->excerpt($text)->toHtml());
    }

    /**
     * 読みやすいように、強調を [ ] に置き換える。
     */
    private function plain(string $html): string
    {
        return str_replace('</mark>', ']', (string) preg_replace('/<mark class="[^"]*">/', '[', $html));
    }
}
