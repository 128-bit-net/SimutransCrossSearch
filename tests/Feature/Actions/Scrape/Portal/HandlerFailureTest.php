<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\Scrape\Portal;

use App\Actions\Scrape\Portal\Handler;
use App\Models\RawPage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Psr\Log\NullLogger;
use RuntimeException;
use Tests\Feature\CreatesPortalTables;
use Tests\Feature\TestCase;

final class HandlerFailureTest extends TestCase
{
    use CreatesPortalTables;

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        $this->createPortalTables();
        $this->createPortalArticle('記事A');
        $this->createPortalArticle('記事B');
    }

    public function test_writes_raw_pages(): void
    {
        app(Handler::class)(new NullLogger);

        $this->assertSame(2, RawPage::query()->count());
    }

    public function test_throws_when_every_chunk_fails(): void
    {
        DB::connection()->beforeExecuting(function (string $query): void {
            if (str_starts_with($query, 'insert into `raw_pages`')) {
                throw new RuntimeException('write failed');
            }
        });

        $this->assertThrows(
            fn () => app(Handler::class)(new NullLogger),
            RuntimeException::class,
            'portal: 収集の大半が失敗しました（成功 0 件、失敗 2 件、想定内の失敗 0 件）',
        );
    }
}
