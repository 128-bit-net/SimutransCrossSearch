<div>
    @include('livewire.partials.pages-filter')

    @include('livewire.partials.pages-history')

    @include('livewire.partials.pages-request-error')

    <div class="flex flex-col gap-2 mt-2 sm:flex-row sm:items-center sm:justify-between">
        @include('livewire.partials.pages-status')

        @include('livewire.partials.pages-order')
    </div>

    {{-- 条件が不正なときは検索しない。エラーと結果を並べると、どちらが正しいのか分からなくなる。 --}}
    @unless ($errors->has('keyword'))
        <div wire:loading.class="opacity-50">
            @include('livewire.partials.pages-pagination', ['label' => 'ページ送り（上）'])

            @include('livewire.partials.pages-results')

            @include('livewire.partials.pages-pagination', ['label' => 'ページ送り（下）'])
        </div>
    @endunless
</div>
