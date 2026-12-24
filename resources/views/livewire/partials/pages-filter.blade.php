{{-- チェックを変えたら、入力中のキーワードも一緒にすぐ検索する --}}
<div class="mb-2" wire:change="onConditionUpdate">
    <span role="group" aria-label="Pakset">
    @foreach (App\Enums\PakFilter::cases() as $pak)
    <label class="inline-block leading-6 text-gray-900 pr-3 font-medium dark:text-white">
        <input type="checkbox" class="w-4 h-4 text-blue-600 bg-gray-100 border-gray-300 rounded focus:ring-blue-500 dark:focus:ring-blue-600 dark:ring-offset-gray-800 focus:ring-2 dark:bg-gray-700 dark:border-gray-600" wire:model="paks.{{$pak->value}}" />
        {{__('misc.'.$pak->value)}}</label>
    @endforeach
    </span>

    <span role="group" aria-label="掲載サイト">
    @foreach (App\Enums\SiteName::cases() as $site)
    <label class="inline-block leading-6 text-gray-900 pr-3 font-medium dark:text-white">
        <input type="checkbox" class="w-4 h-4 text-blue-600 bg-gray-100 border-gray-300 rounded focus:ring-blue-500 dark:focus:ring-blue-600 dark:ring-offset-gray-800 focus:ring-2 dark:bg-gray-700 dark:border-gray-600" wire:model="sites.{{$site->value}}" />{{__('misc.'.$site->value)}}</label>
    @endforeach
    </span>
</div>
<label for="keyword" class="sr-only">キーワード</label>
{{-- Enter は form の送信で受ける。キー操作で受けると、日本語の変換を確定する Enter でも検索が走る。
    通信中もボタンは押せるままにする。押した操作は、いまの検索が終わってから実行される。
    wire:submit は、通信のたびに入力欄とボタンを使えなくして、キーボードの位置も失うので使わない --}}
<form x-on:submit.prevent="$wire.onConditionUpdate()" class="flex sm:inline-flex rounded-md shadow-sm" role="search">
    <input type="text" id="keyword" class="flex-1 min-w-0 px-4 py-2 text-base font-medium text-gray-900 bg-white border border-gray-200 rounded-s-lg hover:bg-gray-100 hover:text-blue-700 dark:bg-gray-800 dark:border-gray-700 dark:text-white dark:hover:text-white dark:hover:bg-gray-700" placeholder="キーワード" @error('keyword') aria-invalid="true" aria-describedby="keyword-error" @enderror wire:model="keyword" name="keyword" />
    <button type="submit" wire:loading.class="opacity-50" wire:target="onConditionUpdate,clear" class="shrink-0 whitespace-nowrap px-4 py-2 text-sm font-medium text-gray-900 bg-white border-t border-b border-gray-200 hover:bg-gray-100 hover:text-blue-700 dark:bg-gray-800 dark:border-gray-700 dark:text-white dark:hover:text-white dark:hover:bg-gray-700">検索</button>
    <button type="button" wire:loading.class="opacity-50" wire:target="onConditionUpdate,clear" class="shrink-0 whitespace-nowrap px-4 py-2 text-sm font-medium text-gray-900 bg-white border border-gray-200 rounded-e-lg hover:bg-gray-100 hover:text-blue-700 dark:bg-gray-800 dark:border-gray-700 dark:text-white dark:hover:text-white dark:hover:bg-gray-700" wire:click="clear">リセット</button>
</form>
@error('keyword')
    <p id="keyword-error" role="alert" class="text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
@enderror
