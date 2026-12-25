<?php

declare(strict_types=1);

namespace App\Actions\SearchPage;

use App\Models\Page;
use Illuminate\Database\Eloquent\Collection;

final class FeedAction
{
    public const int MAX_ITEMS = 50;

    /**
     * @return Collection<int,Page>
     */
    public function get(): Collection
    {
        return Page::query()
            ->listed()
            ->with('paks')
            ->orderBy('last_modified', 'desc')
            ->limit(self::MAX_ITEMS)
            ->get();
    }
}
