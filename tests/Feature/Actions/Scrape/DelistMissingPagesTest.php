<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\Scrape;

use App\Actions\Scrape\DelistMissingPages;
use App\Enums\SiteName;
use App\Models\Page;
use Psr\Log\NullLogger;
use RuntimeException;
use Tests\Feature\TestCase;

final class DelistMissingPagesTest extends TestCase
{
    private const array KEPT_URLS = ['https://example.com/?a%2f1', 'https://example.com/?a%2f2', 'https://example.com/?a%2f3'];

    private const string GONE_URL = 'https://example.com/?a%2fgone';

    private Page $gone;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::KEPT_URLS as $url) {
            Page::factory()->create(['site_name' => SiteName::Japan, 'url' => $url]);
        }

        $this->gone = Page::factory()->create(['site_name' => SiteName::Japan, 'url' => self::GONE_URL, 'updated_at' => '2026-01-01']);
    }

    public function test_page_is_delisted_after_missing_from_the_list_several_times_in_a_row(): void
    {
        $this->runWithList(self::KEPT_URLS);
        $this->runWithList(self::KEPT_URLS);
        $this->assertNull($this->gone->refresh()->delisted_at);

        $this->runWithList(self::KEPT_URLS);

        $this->assertSame([$this->gone->id], Page::query()->whereNotNull('delisted_at')->pluck('id')->all());
        $this->assertSame('2026-01-01', $this->gone->refresh()->updated_at?->toDateString());
    }

    public function test_misses_are_counted_from_zero_after_the_page_was_listed_again(): void
    {
        $this->runWithList(self::KEPT_URLS);
        $this->runWithList(self::KEPT_URLS);
        $this->runWithList([...self::KEPT_URLS, self::GONE_URL]);
        $this->runWithList(self::KEPT_URLS);

        $this->assertNull($this->gone->refresh()->delisted_at);
        $this->assertSame(1, $this->gone->missing_count);
    }

    public function test_delisted_page_returns_when_it_is_listed_again(): void
    {
        $this->gone->forceFill(['delisted_at' => now(), 'missing_count' => 3])->save();

        $this->runWithList([...self::KEPT_URLS, self::GONE_URL]);

        $this->assertNull($this->gone->refresh()->delisted_at);
        $this->assertSame(0, $this->gone->missing_count);
    }

    public function test_url_letter_case_and_other_sites_are_ignored(): void
    {
        $other = Page::factory()->create(['site_name' => SiteName::Twitrans, 'url' => 'https://example.com/other']);

        $this->runWithList(array_map(strtoupper(...), [...self::KEPT_URLS, self::GONE_URL]));

        $this->assertSame(0, $this->gone->refresh()->missing_count);
        $this->assertSame(0, $other->refresh()->missing_count);
    }

    public function test_nothing_is_delisted_when_too_many_pages_are_missing_at_once(): void
    {
        $this->assertThrows(
            fn () => $this->runWithList([self::KEPT_URLS[0], self::KEPT_URLS[1]], missesUntilDelisted: 1),
            RuntimeException::class,
            'japan: 検索に出ている記事 4 件のうち 2 件が、掲載元の一覧にありません。',
        );

        $this->assertSame(0, Page::query()->where('missing_count', '>', 0)->orWhereNotNull('delisted_at')->count());
    }

    public function test_pages_delisted_before_do_not_count_as_a_sudden_drop(): void
    {
        Page::factory()->count(5)->create(['site_name' => SiteName::Japan, 'delisted_at' => now(), 'missing_count' => 3]);

        $this->runWithList(self::KEPT_URLS, missesUntilDelisted: 1);

        $this->assertNotNull($this->gone->refresh()->delisted_at);
    }

    /**
     * @param  array<int,string>  $urls
     */
    private function runWithList(array $urls, int $missesUntilDelisted = 3): void
    {
        (new DelistMissingPages)(SiteName::Japan, collect($urls), $missesUntilDelisted, new NullLogger);
    }
}
