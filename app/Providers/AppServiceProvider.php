<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Notion\Notion;

final class AppServiceProvider extends ServiceProvider
{
    /**
     * 1つの接続元が1分間に検索できる回数。検索は全文を走査するので、大量に来るとサイト全体が遅くなる。
     * 人が続けて検索したりページを送ったりして届く回数ではない。
     */
    public const int SEARCHES_PER_MINUTE = 60;

    /**
     * Register any application services.
     */
    #[\Override]
    public function register(): void
    {
        $this->app->singleton(Notion::class, fn (Application $application): Notion => Notion::create(Config::string('services.notion.secret', '')));
    }

    public function boot(): void
    {
        RateLimiter::for('search', function (Request $request): Limit {
            // Livewire は1回の送信に部品をいくつも載せられ、その数だけ検索が走る。画面の部品は1つなので、
            // 2つ以上は受け付けない。
            $components = $request->input('components');
            abort_if(is_array($components) && count($components) > 1, 400);

            return Limit::perMinute(self::SEARCHES_PER_MINUTE)->by((string) $request->ip());
        });
    }
}
