<header>
    <nav aria-label="サイト" class="px-4 lg:px-6 py-2.5 mb-2.5 dark:bg-gray-800 border-solid border-b" >
        <div class="flex flex-wrap justify-between items-center mx-auto max-w-screen-md">
            <h1 class="text-xl font-semibold whitespace-nowrap dark:text-white">
                <a href="/">{{ $title ?? config('app.name') }}</a>
            </h1>
            {{-- 狭い画面では検索結果を早く見せるため、フッターに同じリンクを出す --}}
            <div class="hidden md:block">
                <ul class="flex font-medium space-x-8">
                    <li>
                        <a
                            href="/feed"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="block p-2 text-gray-700 dark:text-white"
                        >Feed</a>
                    </li>
                    <li>
                        <a
                            href="https://github.com/128-bit-net/SimutransCrossSearch"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="block p-2 text-gray-700 dark:text-white"
                        >GitHub</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
</header>
