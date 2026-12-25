{{-- 検索や絞り込みのたびに URL と履歴を1つ足し、ブラウザの「戻る」で前の条件と結果に戻す --}}
@script
<script>
    const pick = ({ keyword, page, paks, sites, sort }) => JSON.parse(JSON.stringify({ keyword, page, paks, sites, sort }));

    // 初期値のままの条件は書かない。書き方はページ送りのリンクと同じ。
    window.searchUrl = ({ keyword, page, paks, sites, sort }) => {
        const url = new URL(location.pathname, location.origin);

        if (keyword !== '') {
            url.searchParams.set('keyword', keyword);
        }

        Object.entries({ paks, sites }).forEach(([name, selection]) => {
            if (Object.values(selection).includes(false)) {
                Object.entries(selection).forEach(([key, selected]) => url.searchParams.set(`${name}[${key}]`, selected ? '1' : '0'));
            }
        });

        if (sort !== @js(App\Enums\SearchOrder::Newest->value)) {
            url.searchParams.set('sort', sort);
        }

        if (page > 1) {
            url.searchParams.set('page', page);
        }

        return url;
    };

    history.replaceState({ conditions: pick($wire) }, '');

    let cancelInFlight = null;

    Livewire.interceptMessage(({ message, cancel, onSuccess, onFinish }) => {
        cancelInFlight = cancel;

        onSuccess(({ onSync }) => onSync(() => {
            const conditions = pick(message.component.canonical);

            // 同じ条件での検索と、「戻る」で戻した後では足さない。
            if (JSON.stringify(conditions) !== JSON.stringify(history.state?.conditions)) {
                history.pushState({ conditions }, '', window.searchUrl(conditions));
            }
        }));

        onFinish(() => {
            if (cancelInFlight === cancel) {
                cancelInFlight = null;
            }
        });
    });

    window.addEventListener('popstate', ({ state }) => {
        if (! state?.conditions) {
            return;
        }

        // 途中の検索の結果が後から届くと、「戻る」で選んだ条件を上書きしてしまう。
        cancelInFlight?.();
        Object.entries(pick(state.conditions)).forEach(([name, value]) => $wire.$set(name, value, false));
        $wire.$refresh();
    });
</script>
@endscript
