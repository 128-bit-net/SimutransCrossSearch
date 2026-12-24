<footer>
    <div class="px-4 lg:px-6 py-2.5 mt-2.5 dark:bg-gray-800 border-solid border-t" >
        <div class="flex flex-wrap justify-between items-center mx-auto max-w-screen-md">
            <div class="flex space-x-4 md:hidden">
                <a href="/feed" target="_blank" rel="noopener noreferrer" class="py-2 text-sm text-gray-700 dark:text-white">Feed</a>
                <a href="https://github.com/128-bit-net/SimutransCrossSearch" target="_blank" rel="noopener noreferrer" class="py-2 text-sm text-gray-700 dark:text-white">GitHub</a>
            </div>
            <span class="self-center text-sm dark:text-white">最終更新 crawl : {{ \Illuminate\Support\Facades\Cache::get('last_crawl', '-') }}, extract : {{ \Illuminate\Support\Facades\Cache::get('last_extract', '-') }}</span>
        </div>
    </div>
</footer>
