<div>
    @include('livewire.partials.pages-filter')

    {{-- 条件が不正なときは検索しない。エラーと結果を並べると、どちらが正しいのか分からなくなる。 --}}
    @unless ($errors->has('keyword'))
        @include('livewire.partials.pages-pagination')

        @include('livewire.partials.pages-results')

        @include('livewire.partials.pages-pagination')
    @endunless
</div>
