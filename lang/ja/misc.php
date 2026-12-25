<?php

declare(strict_types=1);

use App\Enums\PakFilter;
use App\Enums\PakSlug;
use App\Enums\SearchOrder;
use App\Enums\SiteName;

return [
    PakSlug::Pak64->value => 'Pak64',
    PakSlug::Pak128->value => 'Pak128',
    PakSlug::Pak128Jp->value => 'Pak128.Japan',
    PakFilter::Other->value => 'その他',
    SiteName::Japan->value => '日本語wiki',
    SiteName::Twitrans->value => '実験室',
    SiteName::Portal->value => 'Portal',
    'order' => [
        SearchOrder::Newest->value => '更新日の新しい順',
        SearchOrder::TitleFirst->value => '題名に含むものを先に',
    ],
];
