<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use App\Enums\PakSlug;
use App\Enums\SiteName;
use App\Models\Page;
use App\Models\Pak;
use App\Models\RawPage;
use Illuminate\Database\Migrations\Migration;
use Tests\Feature\TestCase;

final class DetachPaksFromJapanOtherAddonPagesTest extends TestCase
{
    public function test_only_pages_under_the_other_addon_namespace_lose_their_pak(): void
    {
        $pak64 = Pak::factory()->create(['slug' => PakSlug::Pak64]);
        $pak128 = Pak::factory()->create(['slug' => PakSlug::Pak128]);

        $other = $this->createPage(SiteName::Japan, 'https://japanese.simutrans.com:443/index.php?%A5%A2%A5%C9%A5%AA%A5%F3%2FTrain', $pak64);
        $addons64 = $this->createPage(SiteName::Japan, 'https://japanese.simutrans.com:443/index.php?Addons%2F64%2FTrain', $pak64);
        $addon128 = $this->createPage(SiteName::Japan, 'https://japanese.simutrans.com:443/index.php?Addon128%2FTrain', $pak128);
        $portal = $this->createPage(SiteName::Portal, 'https://example.test/?%A5%A2%A5%C9%A5%AA%A5%F3%2FTrain', $pak64);

        $migration = require database_path('migrations/2026_12_24_000000_detach_paks_from_japan_other_addon_pages.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(method_exists($migration, 'up'));
        $migration->up();

        $this->assertSame([], $this->slugs($other));
        $this->assertSame([PakSlug::Pak64], $this->slugs($addons64));
        $this->assertSame([PakSlug::Pak128], $this->slugs($addon128));
        $this->assertSame([PakSlug::Pak64], $this->slugs($portal));
    }

    private function createPage(SiteName $siteName, string $url, Pak $pak): Page
    {
        $page = Page::factory()->create([
            'site_name' => $siteName,
            'url' => $url,
            'raw_page_id' => RawPage::factory()->create(['url' => $url])->id,
        ]);
        $page->paks()->attach($pak);

        return $page;
    }

    /**
     * @return list<PakSlug>
     */
    private function slugs(Page $page): array
    {
        return array_values($page->paks()->get()->map(fn (Pak $pak): PakSlug => $pak->slug)->all());
    }
}
