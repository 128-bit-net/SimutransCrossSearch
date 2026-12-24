<?php

declare(strict_types=1);

namespace App\Actions\Extract\Twitrans;

use App\Actions\Extract\ChunkRawPages;
use App\Actions\Extract\MarkExtractFailed;
use App\Actions\Extract\UpdateOrCreatePageWithPaks;
use App\Actions\Extract\Wiki\ExtractLastModified;
use App\Actions\Extract\Wiki\WikiHandler;
use App\Enums\SiteName;

final readonly class Handler extends WikiHandler
{
    public function __construct(
        ChunkRawPages $chunkRawPages,
        ExtractLastModified $extractLastModified,
        ExtractContents $extractContents,
        UpdateOrCreatePageWithPaks $updateOrCreatePageWithPaks,
        MarkExtractFailed $markExtractFailed,
    ) {
        parent::__construct(
            $chunkRawPages,
            $extractLastModified,
            $extractContents,
            $updateOrCreatePageWithPaks,
            $markExtractFailed,
            SiteName::Twitrans,
        );
    }
}
