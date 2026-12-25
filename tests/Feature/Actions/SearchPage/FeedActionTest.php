<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\SearchPage;

use App\Actions\SearchPage\FeedAction;
use App\Enums\SiteName;
use App\Models\Page;
use Tests\Feature\TestCase;

/**
 * D1: Feed 経路でも raw_pages（生 HTML）を露出しない。
 */
final class FeedActionTest extends TestCase
{
    public function test_get_does_not_eager_load_raw_page_relation(): void
    {
        Page::factory()->create([
            'site_name' => SiteName::Japan,
            'title' => 'Addon',
            'text' => 'body',
        ]);

        $pages = (new FeedAction)->get();

        $this->assertCount(1, $pages);
        $this->assertFalse($pages->first()?->relationLoaded('rawPage'));
    }

    public function test_does_not_return_delisted_pages(): void
    {
        Page::factory()->create(['title' => '掲載中']);
        Page::factory()->create(['title' => '掲載元で消えた', 'delisted_at' => now()]);

        $this->assertSame(['掲載中'], (new FeedAction)->get()->pluck('title')->all());
    }

    public function test_feed_description_states_the_number_of_items_it_returns(): void
    {
        Page::factory()->count(FeedAction::MAX_ITEMS + 1)->create();

        $testResponse = $this->get('/feed')->assertOk();

        $this->assertSame(FeedAction::MAX_ITEMS, substr_count((string) $testResponse->getContent(), '<entry>'));
        $testResponse->assertSee(sprintf('記事%d件', FeedAction::MAX_ITEMS), false);
    }
}
