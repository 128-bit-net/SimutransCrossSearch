<?php

declare(strict_types=1);

namespace App\Models\Scopes\Portal;

use App\Enums\Portal\ArticlePostType;
use App\Enums\Portal\ArticleStatus;
use App\Models\Portal\Article;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** @implements Scope<Article> */
final class OnlyPublishAddon implements Scope
{
    /**
     * @param  Builder<covariant Article>  $builder
     * @param  Article  $model
     */
    #[\Override]
    public function apply(Builder $builder, Model $model): void
    {
        $builder
            // Portal は、削除された記事の行を status を変えずにしばらく残す。
            ->whereNull('deleted_at')
            ->where('status', ArticleStatus::Publish)
            ->whereIn('post_type', [
                ArticlePostType::AddonIntroduction,
                ArticlePostType::AddonPost,
            ]);
    }
}
