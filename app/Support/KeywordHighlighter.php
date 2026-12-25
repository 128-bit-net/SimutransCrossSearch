<?php

declare(strict_types=1);

namespace App\Support;

use App\Actions\SearchPage\SplitKeyword;
use Illuminate\Support\HtmlString;

/**
 * 検索語に当たった所を `<mark>` で囲み、本文は最初に当たった所の前後を抜き出す。
 *
 * DB の検索は、大文字と小文字・全角と半角・ひらがなとカタカナを区別しないので、それに合わせる。
 * 小さい仮名（ィとイ）やアクセント記号の違いで当たったものは見つけられず、強調なしで先頭から出す。
 */
final readonly class KeywordHighlighter
{
    private const int LEAD_LENGTH = 30;

    /** 抜粋の幅。全角は2と数える。 */
    private const int EXCERPT_WIDTH = 180;

    private const string ELLIPSIS = '…';

    /** 検索語が無いときは null */
    private ?string $pattern;

    public function __construct(string $keyword)
    {
        $words = array_filter((new SplitKeyword)($keyword), fn (string $word): bool => ! str_starts_with($word, '-'));
        // 「電車」と「寝台電車」のように重なる語は、長い方で囲む。
        usort($words, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        $this->pattern = $words === [] ? null : '/('.implode('|', array_map($this->toPattern(...), $words)).')/iu';
    }

    public function hasWords(): bool
    {
        return $this->pattern !== null;
    }

    public function highlight(string $text): HtmlString
    {
        $parts = $this->pattern === null ? false : preg_split($this->pattern, $text, flags: PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return new HtmlString(e($text));
        }

        $html = '';
        foreach ($parts as $index => $part) {
            // 奇数番目が、当たった語。
            $html .= $index % 2 === 1 ? '<mark class="rounded-sm bg-yellow-200 text-inherit dark:bg-yellow-700 dark:text-white">'.e($part).'</mark>' : e($part);
        }

        return new HtmlString($html);
    }

    public function excerpt(string $text): HtmlString
    {
        if ($this->pattern === null || preg_match($this->pattern, $text, $matches, PREG_OFFSET_CAPTURE) !== 1) {
            return $this->highlight(mb_strimwidth($text, 0, self::EXCERPT_WIDTH, self::ELLIPSIS));
        }

        [$word, $offset] = $matches[0];
        $before = substr($text, 0, $offset);
        $lead = mb_substr($before, -self::LEAD_LENGTH);
        // 長い語でも、語そのものは途中で切らない。
        $width = max(self::EXCERPT_WIDTH, mb_strwidth($lead.$word) + mb_strwidth(self::ELLIPSIS));

        return $this->highlight(
            ($lead === $before ? '' : self::ELLIPSIS)
            .mb_strimwidth($lead.substr($text, $offset), 0, $width, self::ELLIPSIS)
        );
    }

    private function toPattern(string $word): string
    {
        return implode('', array_map(function (string $character): string {
            $variants = array_unique([$character, ...array_map(fn (string $mode): string => mb_convert_kana($character, $mode), ['a', 'A', 'c', 'C', 'k', 'h'])]);

            return '(?:'.implode('|', array_map(fn (string $variant): string => preg_quote($variant, '/'), $variants)).')';
        }, mb_str_split(mb_convert_kana($word, 'KV'))));
    }
}
