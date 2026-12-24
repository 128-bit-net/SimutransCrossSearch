<?php

declare(strict_types=1);

namespace App\Actions\Extract\Japan;

use App\Actions\Extract\Wiki\WikiExtractContents;
use App\Enums\PakSlug;

final readonly class ExtractContents extends WikiExtractContents
{
    public function __construct()
    {
        parent::__construct(
            titleSuffix: ' - Simutrans日本語化･解説',
            bodySelector: 'div#body',
            pakByUrlPart: [
                '%a5%a2%a5%c9%a5%aa%a5%f3%2f' => null,  // アドオン/（主な Pakset 以外の置き場所）
                'addons%2f64%2f' => PakSlug::Pak64,  // Addons/64/
                'addon128%2f' => PakSlug::Pak128,  // Addon128/
                'addons%2f128%2f' => PakSlug::Pak128,  // Addons/128/
                'addon128japan%2f' => PakSlug::Pak128Jp,  // Addon128Japan/
            ],
        );
    }
}
