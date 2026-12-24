<?php

declare(strict_types=1);

namespace App\Actions\Extract\Twitrans;

use App\Actions\Extract\Wiki\WikiExtractContents;
use App\Enums\PakSlug;

final readonly class ExtractContents extends WikiExtractContents
{
    public function __construct()
    {
        parent::__construct(
            titleSuffix: ' - Simutrans的な実験室 Wiki*',
            bodySelector: 'div#content',
            pakByUrlPart: [
                'pak64/' => PakSlug::Pak64,
                'pak128/' => PakSlug::Pak128,
                'pak128.japan/' => PakSlug::Pak128Jp,
            ],
        );
    }
}
