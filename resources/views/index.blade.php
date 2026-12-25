<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">

        <title>{{ $title ?? config('app.name') }}</title>

        <meta name="description" content="このサイトでは Simutrans Japan, Simutrans的な実験室, Simutrans Addon Portal に投稿されているアドオンをまとめて検索できます。">
        <meta name="keywords" content="Simutrans,Addon,シムトランス,アドオン,pak,pak128,pak128.japan">
        <meta name="author" content="128Na">

        <meta property="og:title" content="{{ config('app.name') }}">
        <meta property="og:type" content="website">
        <meta property="og:url" content="{{ url('/') }}">
        <meta property="og:image" content="{{ url('/icon.png') }}">
        <meta property="og:site_name" content="{{ config('app.name') }}">
        <meta property="og:description" content="このサイトでは Simutrans Japan, Simutrans的な実験室, Simutrans Addon Portal に投稿されているアドオンをまとめて検索できます。">

        <meta name="twitter:card" content="summary">

        <link rel="canonical" href="{{ url('/') }}">
        <link rel="shortcut icon" href="{{ url('/favicon.ico') }}" type="image/vnd.microsoft.ico" />
        @include('feed::links')

        {{-- 画面で使うクラスを変えたら composer run css で作り直す --}}
        <link rel="stylesheet" href="{{ url('/app.css') }}?v={{ md5_file(public_path('app.css')) }}">
    </head>
    <body class="dark:bg-gray-900 ">
        @include('header')
        <main class="px-4 lg:px-6 py-2.5 my-2.5">
            <div class="mx-auto max-w-screen-md">
                @include('greeting')
                <livewire:pages />
            </div>
        </main>
        @include('footer')
    </body>
</html>
