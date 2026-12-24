<?php

declare(strict_types=1);

use App\Enums\SiteName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * 日本語wiki の「アドオン/」配下は主な Pakset 以外の置き場所なので、付いている Pak64 を外す。
     *
     * 抽出は元記事が更新されるまで既存の Page を直さないので、ここで直す。
     */
    public function up(): void
    {
        DB::table('page_pak')
            ->whereIn('page_id', DB::table('pages')
                ->select('id')
                ->where('site_name', SiteName::Japan->value)
                // 「アドオン/」（EUC-JP）。抽出の判定と同じく、大文字と小文字は区別しない。
                ->whereLike('url', '%\%a5\%a2\%a5\%c9\%a5\%aa\%a5\%f3\%2f%'))
            ->delete();
    }

    public function down(): void
    {
        // どの記事に付いていたかは残らない。戻すときは、抽出の決め方を戻して抽出し直す。
    }
};
