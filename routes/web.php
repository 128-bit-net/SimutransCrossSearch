<?php

declare(strict_types=1);

use App\Http\Controllers\PageController;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

// 検索は、URL で開いたとき（GET /）と、画面の操作（Livewire）の両方で走る。回数は合わせて数える。
Route::get('/', (new PageController)->index(...))->middleware('throttle:search');
Livewire::setUpdateRoute(fn (array $handle, string $path): RoutingRoute => Route::post($path, $handle)->middleware(['web', 'throttle:search']));

Route::feeds();
