<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Portal\ArticlePostType;
use App\Enums\Portal\ArticleStatus;
use App\Models\Portal\Article;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Portal の DB はこのリポジトリのマイグレーションに無いので、必要な列だけをメモリ上に作る。
 */
trait CreatesPortalTables
{
    private function createPortalTables(): void
    {
        config(['database.connections.portal' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]]);
        DB::purge('portal');

        $builder = Schema::connection('portal');
        $builder->create('articles', function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->string('title');
            $blueprint->string('post_type');
            $blueprint->string('status');
            $blueprint->json('contents');
            $blueprint->timestamp('modified_at');
            $blueprint->timestamps();
            $blueprint->softDeletes();
        });
        $builder->create('categories', function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->string('type');
            $blueprint->string('slug');
        });
        $builder->create('article_category', function (Blueprint $blueprint): void {
            $blueprint->integer('article_id');
            $blueprint->integer('category_id');
        });
        $builder->create('tags', function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->string('name');
            $blueprint->text('description')->nullable();
        });
        $builder->create('article_tag', function (Blueprint $blueprint): void {
            $blueprint->integer('article_id');
            $blueprint->integer('tag_id');
        });
    }

    private function createPortalArticle(string $title): Article
    {
        $article = new Article([
            'title' => $title,
            'post_type' => ArticlePostType::AddonIntroduction,
            'status' => ArticleStatus::Publish,
            'contents' => ['description' => $title.'の説明'],
            'modified_at' => '2026-10-01 00:00:00',
        ]);
        $article->save();

        return $article;
    }
}
