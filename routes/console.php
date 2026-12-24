<?php

declare(strict_types=1);

use Illuminate\Console\Application;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schedule;

// 抽出は、時刻で分けずに収集が終わってから始める。収集が長引いて重なると、その日に取った分の反映が
// 翌日になる。収集が失敗しても、取れた分と前回までに失敗した分があるので抽出する。
Schedule::command('app:scrape')->dailyAt('1:00')->withoutOverlapping()->onOneServer()
    // 出力を捨てる。Artisan::call だと、記事ごとの記録が cron の出力に出る。
    // 抽出が途中で強制終了されても気づけるよう、失敗は例外にして schedule:run に通知させる。
    ->then(fn () => Process::path(base_path())->forever()->quietly()->run(Application::formatCommandString('app:extract'))->throw());

Schedule::command('app:notion-sync')->dailyAt('7:00')->withoutOverlapping()->onOneServer();
