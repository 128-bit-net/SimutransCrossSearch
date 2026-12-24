<div>
    @include('livewire.partials.pages-filter')

    @include('livewire.partials.pages-history')

    @include('livewire.partials.pages-request-error')

    @include('livewire.partials.pages-status')

    {{-- 条件が不正なときは検索しない。エラーと結果を並べると、どちらが正しいのか分からなくなる。 --}}
    @unless ($errors->has('keyword'))
        <div wire:loading.class="opacity-50">
            @include('livewire.partials.pages-pagination', ['label' => 'ページ送り（上）'])

            @include('livewire.partials.pages-results')

            @include('livewire.partials.pages-pagination', ['label' => 'ページ送り（下）'])
        </div>
    @endunless
</div>
