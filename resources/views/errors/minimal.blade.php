{{-- Laravel 標準の 404/500 などのひな形を差し替える。DB・キャッシュ・CDN が落ちていても出るよう、この1枚で完結させる --}}
<!DOCTYPE html>
<html lang="ja">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="robots" content="noindex">
        <title>@yield('message') | {{ config('app.name') }}</title>
        <style>
            :root { color-scheme: light dark; }
            body { margin: 0; font-family: system-ui, sans-serif; line-height: 1.7; }
            main { max-width: 36rem; margin: 0 auto; padding: 4rem 1rem; }
            h1 { margin: 0; font-size: 1.25rem; }
        </style>
    </head>
    <body>
        <main>
            <h1>@yield('message')</h1>
            <p>
                @if (trim($__env->yieldContent('code')) === '404')
                    URL が間違っているか、ページが無くなっています。
                @else
                    少し待ってから、もう一度お試しください。
                @endif
                （エラー @yield('code')）
            </p>
            <p><a href="/">{{ config('app.name') }}のトップへ</a></p>
        </main>
    </body>
</html>
