# AGENTS.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Commands

```bash
# 一式（dump-autoload + ide-helper + rector + phpstan + pint + css + docs-lint）
# ide-helper・rector・pint がファイルを書き換えるので、未コミットの変更が無い状態で実行する
composer run all

composer run pint        # Laravel Pint (format)
composer run pint:check  # Pint dry-run
composer run stan        # PHPStan
composer run rector      # Rector（ファイルを書き換える。見るだけなら vendor/bin/rector --dry-run）

composer run css         # 画面の CSS（public/app.css）を作り直す（requires Node.js）。Blade などで使う Tailwind のクラスを変えたら実行し、結果もコミットする
composer run docs        # docs-lint (npx github:128na/docs-lint#v1.0.0, requires Node.js)
```

### テスト

MySQL に `cs_test` を作っておき、`php artisan test` を実行する。

- Feature テストは接続先の DB を作り直す。`phpunit.xml` が DB 名を `cs_test` に固定するので、`.env` や環境変数の
  `DB_DATABASE` は使われない。ホストとユーザーは `.env` の値を使う
- 設定キャッシュや `DB_URL` で別の DB を向いていると、DB に触る前にエラーで止まる（`tests/Feature/TestCase.php`）。
  `php artisan config:clear` で直す。この確認を外さない

## デプロイ

**タグの push は本番への配備になる。** 名前を問わず、CI の後に `.github/workflows/main.yml` の `deploy` が走り、
`migrate --force` も実行する。ユーザーの承認なしにタグを作らない・push しない。

## Architecture

ドキュメントは [docs/README.md](docs/README.md) の規約に従う。
生きた文書は allowlist 制（`tools/docs-policy.json`）。記録は `docs/records/` に日付付きで不変。
