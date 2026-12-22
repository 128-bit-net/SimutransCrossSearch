<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /**
     * RefreshDatabase が DB を作り直す前に、接続先がテスト用の DB でなければ止める。
     * 設定キャッシュや DB_URL があると、phpunit.xml の DB_DATABASE は効かない。
     */
    #[\Override]
    final public function createApplication(): Application
    {
        $app = parent::createApplication();

        // 接続の設定を組み立てるだけで、DB にはまだつながない。
        $database = $app->make('db')->connection()->getDatabaseName();

        if ($database !== 'cs_test') {
            throw new RuntimeException(sprintf('テストの接続先が cs_test ではなく %s です。php artisan config:clear を実行し、DB_URL の指定を外してください。', $database));
        }

        return $app;
    }
}
