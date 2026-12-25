<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 掲載元の一覧から消えた記事を、行を消さずに検索から外すための列。
     */
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table): void {
            $table->unsignedInteger('missing_count')->default(0)->comment('掲載元の一覧に続けて出なかった回数');
            $table->timestamp('delisted_at')->nullable()->comment('検索から外した日時');
        });
    }

    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table): void {
            $table->dropColumn(['missing_count', 'delisted_at']);
        });
    }
};
