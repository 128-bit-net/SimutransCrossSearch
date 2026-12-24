{{-- 読み上げは要素の中身の変化で伝わるので、エラー中もこの要素自体は消さない --}}
<p id="search-status" role="status" tabindex="-1" class="mt-2 text-sm leading-5 text-gray-700 dark:text-gray-300 focus:outline-none">
    <span wire:loading.remove>
        @if ($errors->has('keyword'))
        @elseif ($this->pages->hasPages() && $this->pages->firstItem())
            {{ number_format($this->pages->total()) }}件中 {{ number_format($this->pages->firstItem()) }}〜{{ number_format($this->pages->lastItem()) }}件目
        @else
            {{ number_format($this->pages->total()) }}件
        @endif
    </span>
    <span wire:loading>検索中…</span>
</p>
