{{-- 検索の通信に失敗したときの案内。Livewire 標準の英語の確認や、黒いダイアログの代わりに出す --}}
<div wire:ignore>
    <div id="request-error" role="alert" hidden class="mt-2 p-3 text-sm rounded-lg text-red-800 bg-red-50 dark:bg-gray-800 dark:text-red-400">
        <p id="request-error-message"></p>
        <button type="button" id="request-error-retry" class="mt-2 px-3 py-1.5 font-medium border border-current rounded-lg"></button>
    </div>
</div>

@script
<script>
    const box = document.getElementById('request-error');
    const message = document.getElementById('request-error-message');
    const button = document.getElementById('request-error-retry');
    let retry = null;

    const show = (text, buttonText, onRetry) => {
        message.textContent = text + '下の一覧は前の検索結果のままです。';
        button.textContent = buttonText;
        retry = onRetry;
        box.hidden = false;
    };

    // 入力中の条件は URL に入っているが、page は前の検索のもの。残すと新しい条件の途中のページが開く。
    const firstPageUrl = () => {
        const url = new URL(location.href);
        url.searchParams.delete('page');
        // # が付いたままだと、URL が同じときに読み直されない。
        url.hash = '';

        return url;
    };

    button.addEventListener('click', () => retry?.());

    Livewire.interceptRequest(({ request, onSend, onError, onFailure }) => {
        // 失敗した操作（検索・リセット）をそのままやり直す。入力中の条件は Livewire が持っている。
        const failedActions = () => [...request.messages].flatMap((requestMessage) => [...requestMessage.actions]);
        const resend = () => failedActions().forEach((action) => action.component.$wire.call(action.name, ...action.params));

        onSend(() => {
            // 「もう一度」を押した直後にボタンが消えて、キーボードの位置が先頭へ戻るのを防ぐ。
            if (box.contains(document.activeElement)) {
                document.getElementById('search-status').focus();
            }

            box.hidden = true;
        });

        onFailure(() => show('通信できませんでした。接続を確認してから、もう一度お試しください。', 'もう一度試す', resend));

        onError(({ response, preventDefault }) => {
            preventDefault();

            if (response.status === 419) {
                const isReset = failedActions().some((action) => action.name === 'clear');
                show(
                    'ページを開いてから時間が経ったため、検索できませんでした。',
                    isReset ? '再読み込みしてリセットする' : '再読み込みして検索する',
                    () => location.assign(isReset ? '/' : firstPageUrl()),
                );
            } else if (response.status === 429) {
                show('短い時間に検索が続いたため、いったん止めています。1分ほど待ってから、もう一度お試しください。', 'もう一度試す', resend);
            } else {
                show('サーバーで問題が起きて、検索できませんでした。少し待ってから、もう一度お試しください。', 'もう一度試す', resend);
            }
        });
    });
</script>
@endscript
