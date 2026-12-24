<?php

declare(strict_types=1);

namespace Tests\Feature\Console\Commands\Pages;

use App\Enums\SiteName;
use App\Models\RawPage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Monolog\Handler\NullHandler;
use RuntimeException;
use Tests\Feature\TestCase;

final class ExtractCommandTest extends TestCase
{
    private const string LAST_EXTRACT = '2026-12-01 03:21:09';

    protected function setUp(): void
    {
        parent::setUp();

        config(['logging.channels.stdout' => ['driver' => 'monolog', 'handler' => NullHandler::class]]);
        Cache::put('last_extract', self::LAST_EXTRACT);
        $this->travelTo('2026-12-02 03:00:00');
    }

    public function test_example(): void
    {
        $testResponse = $this->get('/');

        $testResponse->assertStatus(200);
    }

    public function test_partial_failure_is_still_a_success(): void
    {
        Exceptions::fake();
        $this->createRawPage('Ok1', readable: true);
        $this->createRawPage('Ok2', readable: true);
        $this->createRawPage('Broken1', readable: false);

        $this->artisan('app:extract', ['name' => 'japan'])->assertSuccessful();

        $this->assertSame('2026-12-02 03:00:00', Cache::get('last_extract'));
        Exceptions::assertNothingReported();
    }

    public function test_mostly_failed_run_is_reported_and_does_not_update_last_extract(): void
    {
        $exceptionHandlerFake = Exceptions::fake();
        $this->createRawPage('Ok1', readable: true);
        foreach (['Broken1', 'Broken2', 'Broken3', 'Broken4'] as $name) {
            $this->createRawPage($name, readable: false);
        }

        $this->artisan('app:extract')->assertFailed();

        $this->assertSame(self::LAST_EXTRACT, Cache::get('last_extract'));
        $exceptionHandlerFake->assertReportedCount(1);
        $exceptionHandlerFake->assertReported(fn (RuntimeException $runtimeException): bool => str_contains($runtimeException->getMessage(), 'japan: 抽出の大半が失敗しました（成功 1 件、失敗 4 件'));
    }

    private function createRawPage(string $name, bool $readable): void
    {
        RawPage::factory()->create([
            'site_name' => SiteName::Japan,
            'url' => 'https://japanese.simutrans.com:443/index.php?Addon128%2F'.$name,
            'html' => '<html><head><title>'.$name.'</title></head><body><div id="body">本文</div>'
                .($readable ? '<div id="lastmodified">Last-modified: 2026-01-02 03:04:05 (金)</div>' : '').'</body></html>',
        ]);
    }
}
