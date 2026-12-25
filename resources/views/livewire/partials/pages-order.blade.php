{{-- 題名と比べる語が無ければ、どちらを選んでも同じ並びになるので出さない --}}
@if ($this->highlighter->hasWords() && ! $errors->has('keyword'))
<label class="text-sm text-gray-700 dark:text-gray-300">
    並び順
    <select wire:model="sort" wire:change="onConditionUpdate" class="ml-1 px-2 py-1.5 text-sm text-gray-900 bg-white border border-gray-200 rounded-lg dark:bg-gray-800 dark:border-gray-700 dark:text-white">
        @foreach (App\Enums\SearchOrder::cases() as $order)
        <option value="{{ $order->value }}">{{ __('misc.order.'.$order->value) }}</option>
        @endforeach
    </select>
</label>
@endif
