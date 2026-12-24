<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class PageController extends Controller
{
    public function index(Request $request): RedirectResponse|View
    {
        // 途中で切れたり別の文字コードで書かれたりしたURL。サーバー側のLivewireは状態を
        // JSONにできず500になり、ブラウザ側もURLを読めずに止まるので、条件なしの画面へ送る。
        if (! mb_check_encoding(urldecode($request->server->getString('QUERY_STRING')), 'UTF-8')) {
            return redirect('/');
        }

        return view('index');
    }
}
