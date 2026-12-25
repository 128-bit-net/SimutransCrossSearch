# Known Risks（保護すべき挙動の台帳）

「壊れてはいけない挙動」の台帳。1 行＝1 保護挙動。Assurance Audit の採点結果を記録し、
今後の棚卸し・監査の対象にする（`docs/dependency-debt.md` と同じ運用思想）。

- **制御**: None（無し）/ Detective（事後に検知・通知のみ）/ Preventive（事前に阻止）
- **Status**: 🔴 Missing/Stale/Weak ・ 🟡 Structural Weakness/SPOF ・ 🟢 OK
- 是正が完了したら Status とテスト欄を更新する（行は削除せず履歴として残す）。
- 初回診断の根拠は [records/2026-06-22_assurance-audit.md](records/2026-06-22_assurance-audit.md) を参照。

## A. Scrape / Extract パイプライン

| ID | 保護すべき挙動 / Expected Outcome | 制御 | テスト | Status | 是正条件 | 記録日 |
|----|----------------------------------|------|--------|--------|----------|--------|
| A1 | 1 サイト/1URL の失敗で他サイト・他 URL の処理が止まらない | Preventive（ハンドラ毎の try/catch + `ScrapeAction`/`ExtractAction` でのサイト毎 try/catch。全サイト試行後、失敗があれば最初の1件を再送出し、呼び出し元(`ScrapeCommand`/`ExtractCommand`)の `report()`/終了コード/`last_crawl`・`last_extract` 更新スキップを維持。2件目以降は `report()` で同じ通知経路に載せ、その `report()` が通知先の障害で失敗してもログに残して最初の1件を必ず投げ直す） | 7（`Extract/Japan/HandlerIsolationTest` + `Scrape/Japan/HandlerIsolationTest` + `Scrape/ScrapeActionTest`×2 + `Extract/ExtractActionTest::test_one_site_failure_does_not_stop_other_sites_and_is_rethrown` + `ScrapeActionTest`・`ExtractActionTest::test_first_failure_is_rethrown_even_when_reporting_the_others_fails`） | 🟢 OK | — | 2026-06-22（2026-08-20 是正: `ScrapeAction` に一覧取得段階の失敗が他サイトを巻き込む欠落を発見、try/catch追加。当初案はDiscord通知/`last_crawl`更新スキップも巻き添えで失っていたため、全サイト試行後に再送出する形に修正。`ExtractAction` にも同型の欠落が残存、未対応。2026-12-24 是正: `ExtractAction` も `ScrapeAction` と同じ形に揃えた。複数サイトが失敗すると最初の1件しか通知されない欠落も両方で是正） |
| A2 | HTTP 失敗時に RawPage を空/部分 HTML で上書きしない | Preventive（`FetchHtml` で `Http::get()->throw()`。非2xx も例外として扱い upsert に到達しない。4xx は解消しないため即失敗、5xx/接続エラーのみ `retry()` で再試行） | 5（`FetchHtmlTest::test_throws_on_non_2xx...` + `test_does_not_retry_on_4xx...` + `test_retries_on_5xx...` + `Scrape/Japan/HandlerFailureTest`×2） | 🟢 OK | — | 2026-06-22 |
| A3 | 同一 RawPage に extract を再実行しても Page 重複が出ない（冪等） | Preventive（`pages_url_unique` + HasOne） | 2（`Extract/UpdateOrCreatePageTest`） | 🟢 OK | — | 2026-06-22 |
| A4 | 抽出失敗時にスクレイプ済データ（RawPage）を破壊しない | Preventive（`MarkExtractFailed`：削除せず `extract_failed_at` で隔離、成功時にクリア。`extract_failed_at` に index 追加済み） | 4（`MarkExtractFailedTest`×3 + `HandlerIsolationTest`） | 🟢 OK | — | 2026-06-22 |
| A5 | 同一 URL の重複行を作らない | Preventive（DB 一意制約） | 2（`Models/UrlUniqueConstraintTest`） | 🟢 OK | — | 2026-06-22 |
| A6 | 収集・抽出の全滅や大半の失敗に気づける（成功扱いにして「最終更新」を進めない） | Detective（一覧0件は3サイトとも例外。個別の失敗は `FailureTally` がサイトごとに数え、過半数または成功0件なら例外にし、A1 の経路で `report()`/終了コード/「最終更新」へ反映。抽出では、更新が無くて飛ばした分は数えず、試した記事が5件に満たない日は判定しない（いつも失敗する少数の記事で毎日鳴らさないため）。Portal の公開終了は「記事の参照」として別に数え、前からの公開終了は割合に入れない。通知が Discord に届くかは `LOG_STACK` の設定による。限界: `extract_failed_at` は失敗の理由を持たないので、Portal の DB 障害の翌日に記事が大量に消えていると、前からの公開終了と区別できず見逃す） | 19（`FailureTallyTest`×3 + `Scrape/Twitrans/FindUrlsTest` + `Scrape/Portal/AllUrlTest` + 各サイトの `HandlerFailureTest`・`WikiHandlerFailureTest`×11 + `ScrapeCommandTest` + `ExtractCommandTest` + `Logging/ConvertDiscordTest`） | 🟢 OK | — | 2026-12-24（実験室の一覧0件と、個別ページ・抽出の全滅が成功扱いで、通知も出ていなかった） |
| A7 | 収集した分を、その日のうちに抽出する | Preventive（抽出は時刻を決めず、収集のスケジュールが終わった後に続けて実行。収集が失敗した日も実行する。限界: `schedule:run` 自体が途中で止まった日や、収集が強制終了された日（サーバーの sh の動きによる）は、抽出されないことがある） | 4（`Console/ScheduleTest`×4） | 🟢 OK | — | 2026-12-24（収集が2時間を超えると、3:00 の抽出と重なっていた） |
| A8 | 掲載元で消えた記事だけが検索から外れ、残っている記事は外れない | Preventive（一覧を取れて収集の大半が成功した日だけ、`DelistMissingPages` が一覧と突き合わせる。wiki は3回続けて出なかったら、Portal は非公開か削除になったら、`pages.delisted_at` を付けて検索・フィード・Notion から外す。行は消さず、一覧に戻れば検索にも戻る。検索に出ている記事の3割を超えて一覧に無いときは、一覧の側の異常とみて外さず、例外にして通知する。限界: 3割以下が3回続けて抜けた一覧では、残っている記事も外れる（回数は日数ではなく収集の回数）。本当に3割を超えて消えたときは、`missing_count` と `delisted_at` を手で直すまで毎日通知が出る。Portal の退会者の記事は、`articles` だけでは分からないので外れない） | 12（`Scrape/DelistMissingPagesTest`×6 + `Scrape/Portal/HandlerFailureTest`・`Scrape/Twitrans/HandlerDelistTest`×3 + `SearchActionTest`・`FeedActionTest`・`SyncActionTest` 各1） | 🟢 OK | — | 2026-12-25（消えた記事が検索に残り続けていた） |

## B. Notion 同期

| ID | 保護すべき挙動 / Expected Outcome | 制御 | テスト | Status | 是正条件 | 記録日 |
|----|----------------------------------|------|--------|--------|----------|--------|
| B1 | 再実行で Notion ページを重複作成しない | Preventive（URL 突合で create/update 分岐） | 2（`test_sync_action_creates_updates_and_deletes_pages` + `test_does_not_create_duplicate_when_page_already_exists_in_notion`） | 🟢 OK | — | 2026-06-22 |
| B2 | 1 件の Notion API エラーでバッチ全体が止まらない | Preventive（delete/add 両方とも項目単位 try/catch + 継続 + 失敗件数を error ログ。`addNewNotionPages` は `keyNotionPagesByUrl()` で URL 解析失敗も個別隔離。URL が無い Notion ページは削除対象から除外） | 3（`test_continues_syncing_when_one_item_fails` + `test_continues_deleting_when_one_delete_fails` + `test_does_not_delete_notion_page_without_url`） | 🟢 OK | — | 2026-06-22 |
| B3 | 未変更項目を毎回 re-PUSH せず API クォータを浪費しない | None（`synced_at`/状態フラグ無し） | 0 | 🔴 Missing | **記録のみ**。API 呼び出し回数が問題化したら `synced_at` を導入 | 2026-06-22 |
| B4 | Notion シークレットを例外/ログ/Discord に流出させない | Preventive（`SecretScrubber` で送出前に伏字化。C3 と一体） | 8（C3 のテストと共有） | 🟢 OK | — | 2026-06-22 |

## C. シークレット / 資格情報の取扱い

| ID | 保護すべき挙動 / Expected Outcome | 制御 | テスト | Status | 是正条件 | 記録日 |
|----|----------------------------------|------|--------|--------|----------|--------|
| C1 | デバッグページが config/スタックトレースを露出しない | Preventive（`.env.example`/`.ci`/`.deploy` すべて `APP_DEBUG=false`、コード既定も false） | 2（`Http/JsonErrorResponseTest` + `Http/WebErrorResponseTest`） | 🟢 OK | — | 2026-06-22 |
| C2 | JSON 例外が生のトレースを返さない | Preventive（`APP_DEBUG=false` で汎用 JSON エラー） | 2（`Http/JsonErrorResponseTest`×2） | 🟢 OK | — | 2026-06-22 |
| C3 | 例外レポート（log/Discord）に機密値を混入させない | Preventive（`SecretScrubber`（伏字化対象は5文字以上の値のみ。"root"等の短い開発用パスワードでの誤爆を回避）+ `RedactSecretsProcessor`/tap + `ConvertDiscord`（親クラスの `addMessageStacktrace` を no-op 化し、未伏字化の生トレースでの上書きも防止） で送出前に伏字化） | 8（`SecretScrubberTest`×5 + `RedactSecretsProcessorTest` + `ConvertDiscordTest`×2） | 🟢 OK | — | 2026-08-26（assurance-audit是正: `test_scrub_array_recurses_and_masks_throwable` が `json_encode` 経由でアサートしており例外オブジェクトの伏字化を検証できていなかった欠陥を修正。`scrubArray()` の戻り値を直接アサートする形に変更し、5文字境界値テストを追加） |
| C4 | 実シークレットを git に混入させない | Preventive（`.gitignore` で `.env` 除外、committed な `.env.*` は空値） | N/A | 🟢 OK | — | 2026-06-22 |

## D. 公開検索 / Feed / API

| ID | 保護すべき挙動 / Expected Outcome | 制御 | テスト | Status | 是正条件 | 記録日 |
|----|----------------------------------|------|--------|--------|----------|--------|
| D1 | raw_pages（生 HTML）を公開経路に露出しない | Preventive（検索/Feed で rawPage を eager-load しない、Page に html 列無し） | 2（`PublicPageDataTest::test_search_does_not_eager_load_raw_page_relation` + `SearchPage/FeedActionTest`） | 🟢 OK | — | 2026-06-22 |
| D2 | 非公開コンテンツを検索/Feed に出さない | N/A（Page に公開状態の概念が無い） | — | — | 対象外（将来 status 列を足す場合は再評価） | 2026-06-22 |
| D3 | API/Feed 応答に内部フィールドを含めない | Preventive（公開API廃止、Feed は `Page::toFeedItem()`） | 2（`RetiredPublicApiTest` + `PublicPageDataTest::test_feed_item_does_not_expose_internal_fields_or_raw_html`） | 🟢 OK | — | 2026-06-22 |
| D4 | 半分書かれた Page 行を検索に見せない（原子性） | Preventive（`UpdateOrCreatePageWithPaks` が Page 更新 + Pak 同期を `DB::transaction()` で原子化。3 Handler すべてこれを使用） | 3（`Extract/UpdateOrCreatePageWithPaksTest`） | 🟢 OK | — | 2026-08-26（assurance-audit是正: 「DB::transaction が呼ばれたか」のモック確認と正常系コミットのみで、実際に途中失敗させてロールバックを確認するテストが無かった欠落を発見。`test_page_update_is_rolled_back_when_pak_sync_fails` を追加し、SyncPak/UpdateOrCreatePage が final のため実コードの契約違反経路で本物の失敗を起こしロールバックを検証） |
| D5 | 大量の検索でサイト全体を遅くさせない | Preventive（検索は全文を走査するので、接続元（IP）ごとに1分60回まで。URL で開いた分と画面の操作を合わせて数え、超えたら 429。1回の送信に載せられる部品は1つ。フィードは対象外。限界: 多数の接続元から来る場合は防げない） | 3（`Http/SearchRateLimitTest`×3） | 🟢 OK | — | 2026-12-24 |
| D6 | 収集したページの題名・本文に入っている HTML を、検索結果で動かさない | Preventive（検索語の強調のために `HtmlString` で出すので、Blade の自動エスケープが効かない。`KeywordHighlighter` が語の前後と語そのものを1つずつエスケープする） | 2（`KeywordHighlighterTest::test_html_in_the_page_is_escaped` + `Livewire/PagesTest::test_html_in_search_results_is_escaped`） | 🟢 OK | — | 2026-12-24 |

<!--
運用メモ:
- この台帳は Assurance Audit（assurance-audit スキル）の採点結果を反映する。
- Coverage（量）ではなく Confidence（守られているか）を追跡する台帳。
- 改修完了行は Status を 🟢/🟡 に更新し、テスト欄に本数を反映する。
-->
