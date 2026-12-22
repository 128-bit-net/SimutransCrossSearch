# AGENTS.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Commands

```bash
# 一式（dump-autoload + ide-helper + rector + phpstan + pint + docs-lint）
# ide-helper・rector・pint がファイルを書き換えるので、未コミットの変更が無い状態で実行する
composer run all

composer run pint        # Laravel Pint (format)
composer run pint:check  # Pint dry-run
composer run stan        # PHPStan
composer run rector      # Rector（ファイルを書き換える。見るだけなら vendor/bin/rector --dry-run）

composer run docs        # docs-lint (npx github:128na/docs-lint#v1.0.0, requires Node.js)
```

### テスト

**`php artisan test` をそのまま実行しない。** Feature テストは `RefreshDatabase` を使い、`phpunit.xml` は DB を
切り替えないので、`.env` の `DB_DATABASE`（開発用 DB）が `migrate:fresh` で作り直される。
テスト用の DB（例: `cs_test`）を作り、環境変数で指定する。設定キャッシュがあると指定が効かないので、先に消す。

```bash
php artisan config:clear
DB_DATABASE=cs_test php artisan test                  # bash
$env:DB_DATABASE='cs_test'; php artisan test          # PowerShell（同じシェルに値が残る）
```

## デプロイ

**タグの push は本番への配備になる。** 名前を問わず、CI の後に `.github/workflows/main.yml` の `deploy` が走り、
`migrate --force` も実行する。ユーザーの承認なしにタグを作らない・push しない。

## Architecture

ドキュメントは [docs/README.md](docs/README.md) の規約に従う。
生きた文書は allowlist 制（`tools/docs-policy.json`）。記録は `docs/records/` に日付付きで不変。
