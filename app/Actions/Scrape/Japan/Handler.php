<?php

declare(strict_types=1);

namespace App\Actions\Scrape\Japan;

use App\Actions\Scrape\DelistMissingPages;
use App\Actions\Scrape\FetchHtml;
use App\Actions\Scrape\SleepBetweenRequests;
use App\Actions\Scrape\UpdateOrCreateRawPage;
use App\Actions\Scrape\Wiki\WikiHandler;
use App\Enums\Encoding;
use App\Enums\SiteName;

final readonly class Handler extends WikiHandler
{
    private const int INTERVAL_SECONDS = 2;

    private const int RATE_LIMIT_COOLDOWN_SECONDS = 15;

    public function __construct(
        FetchHtml $fetchHtml,
        FindUrls $findUrls,
        UpdateOrCreateRawPage $updateOrCreateRawPage,
        SleepBetweenRequests $sleepBetweenRequests,
        DelistMissingPages $delistMissingPages,
    ) {
        parent::__construct(
            $fetchHtml,
            $findUrls,
            $updateOrCreateRawPage,
            $sleepBetweenRequests,
            $delistMissingPages,
            SiteName::Japan,
            Encoding::EUC_JP,
            self::INTERVAL_SECONDS,
            self::RATE_LIMIT_COOLDOWN_SECONDS,
        );
    }
}
