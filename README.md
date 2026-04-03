# Markdown Upload Importer

Markdown ファイルを WordPress に取り込み、YAML frontmatter をもとに投稿を新規作成または更新するための WordPress プラグインです。
単一ファイルのインポート、Dry Run、既存投稿更新、カテゴリ・タグ連携を管理画面から扱えます。

## Overview
- 主用途は、記事用 Markdown を WordPress へ安全に流し込むこと
- 仕様は WordPress の既存投稿タイプや既存タクソノミーにも拡張できる形で整理する
- 本プロジェクトはインポーター専用であり、投稿タイプ定義やメディア自動取得のような周辺機能は MVP に含めない
- 管理画面では、ドラッグドロップ、メディアライブラリ選択、Dry Run 後の同一ファイル再利用をサポートする

## Current Status
- MVP 実装済み
- 仕様の正本は `docs/project-spec.md`
- 実装判断の基準は `docs/coding-rules.md`
- 初回の背景メモは `docs/initial-brief.md`

## Planned Stack
- 想定カテゴリ: WordPress プラグイン
- 初期前提: `PHP 8.0+`, `WordPress 5.6+`, `Composer`
- 想定依存: `league/commonmark`, `symfony/yaml`
- MVP は単一サイト運用を前提とし、マルチサイト対応は対象外

## Scope
- 単一の UTF-8 Markdown ファイルをアップロードして取り込む
- メディアライブラリ上の既存 Markdown attachment からも取り込める
- frontmatter の `title`, `slug`, `excerpt`, `status`, `meta`, `taxonomies` などを既存 WordPress データへマッピングする
- 通常は `slug + post_type`、Polylang 連携時は `slug + post_type + lang` を基準に新規作成または更新する
- `category` と `post_tag` は未存在ならインポート時に新規作成する
- Dry Run と実行ログで保存前の確認と失敗理由を可視化する
- Polylang が有効な環境では、frontmatter の `lang` と `translations` から翻訳投稿を自動で紐づけられる

## Out of Scope
- カスタム投稿タイプ、カスタムフィールド、タクソノミーの作成
- Markdown エディタ機能
- 画像の自動ダウンロードやアイキャッチ自動生成
- 複数ファイル一括取り込み、ZIP 取り込み、REST API 取り込み

## Setup
1. WordPress のプラグインディレクトリにこのリポジトリを配置する
2. ルートで `composer install` を実行する
3. WordPress 管理画面で `Markdown Upload Importer` を有効化する
4. `ツール > Markdown Upload Importer` から `.md` ファイルをドラッグドロップするか、メディアライブラリから Markdown を選んで取り込む

ローカル開発時のクローン先フォルダ名は任意です。
ただし WordPress に配置する配布フォルダ名と zip 内のルートフォルダ名は `markdown-upload-importer` を維持してください。

Polylang を使う場合は、frontmatter に `lang` と `translations` を追加できます。独自のカスタムフィールドは不要です。

## Local WordPress with wp-env
- `wp-env` を使うと、Docker 上にこのプラグインをマウントしたローカル WordPress を起動できます
- このリポジトリでは `.wp-env.json` で `WordPress 5.6.14` と `PHP 8.0` を固定しています
- JavaScript パッケージ管理は `Bun` を既定とします。ただし `@wordpress/env` は Node エコシステムのツールなので、環境によっては `npm` / `npx` へ切り替える方が安定する場合があります

### Prerequisites
- `Docker Desktop` が起動していること
- `Bun` が使えること

### Start wp-env
1. ルートで `bun install` を実行する
2. `bun run wp-env:start` を実行する
3. サイトは `http://localhost:8888/`、管理画面は `http://localhost:8888/wp-admin/` を開く

### Stop / Reset wp-env
- 停止: `bun run wp-env:stop`
- 破棄: `bun run wp-env:destroy`
- Docker キャッシュの掃除: `bun run wp-env:clean`

### Notes
- ローカルの個別設定は `.wp-env.override.json` を作って上書きできます。このファイルは Git 管理しません
- Bun で問題が出る場合は `npx wp-env start` のように npm 系コマンドへ切り替えてください
- `wp-env` は Docker ベースの開発環境です。配布物ビルドや PHP 依存解決は引き続き `Composer` を使います

## Frontmatter Fields
- `title`
  必須。投稿タイトルとして使います。
- `slug`
  必須。投稿 slug と更新判定に使います。
- `excerpt`
  任意。投稿抜粋として保存します。未指定なら空文字です。
- `category`
  任意。WordPress の `category` taxonomy に割り当てます。文字列1件でも配列でも書けますが、正規形は配列です。
- `postType`
  任意。保存先投稿タイプです。未指定なら `post` です。
- `tags`
  任意。WordPress の `post_tag` taxonomy に割り当てます。文字列配列です。
- `status`
  任意。投稿ステータスです。`draft` または `publish` を使います。未指定なら `draft` です。
- `date`
  任意。投稿日時です。あれば `post_date` / `post_date_gmt` として保存します。`2026-03-27T18:45:00` や `2026-03-27T18:45:00+09:00` のような ISO 8601 形式を使えます。
- `lang`
  任意。Polylang 連携時の現在言語です。この Markdown 自体の言語を表します。
- `translations`
  任意。Polylang 連携時の `language => slug` 対応表です。各値には、その言語版の既存 WordPress 投稿 slug を書きます。
- `meta`
  任意。保存を許可した既存カスタムフィールドへ書き込む連想配列です。
- `taxonomies`
  任意。`category` と `post_tag` を除く既存カスタムタクソノミーへ割り当てる連想配列です。
- `featuredImage`
  任意。Media Library に登録済みの画像をアイキャッチに設定します。`./hero.jpg` のような相対パスは、Markdown attachment と同じディレクトリ基準で解決します。画像最適化プラグインで `avif` や `webp` に変換されている場合は、同じ basename の代替拡張子も探索します。

`translations` に現在の `lang` を含める場合は、この Markdown の `slug` と同じ値にしてください。

画像を相対パスで使う場合は、WordPress の `Settings > Media` で `Organize my uploads into month- and year-based folders` をオフにした運用を推奨します。Markdown と参照画像を同じアップロードディレクトリへ置く前提です。

```yaml
---
title: "Moonlit Garden Notes｜夜の庭の観察記録"
slug: "moonlit-garden-notes"
postType: "post"
featuredImage: "./hero.jpg"
lang: "ja"
translations:
  en: "moonlit-garden-notes"
  fr: "notes-du-jardin-nocturne"
category:
  - "journal"
  - "garden"
tags:
  - "seasonal-notes"
  - "greenhouse"
  - "weekend"
excerpt: "週末に温室と庭を見回した内容をまとめた架空の記事です。"
status: "draft"
---
![温室の写真](./hero.jpg)
```

この例では、現在のファイルは日本語記事で、英語版の `slug` は `moonlit-garden-notes`、フランス語版の `slug` は `notes-du-jardin-nocturne` という意味です。
`category` は WordPress の `category` taxonomy、`tags` は WordPress の `post_tag` taxonomy にそのまま割り当てます。

## Image Handling
- 本文画像は通常の Markdown 画像記法 `![alt](image.png)` を使います。
- `https://...` のような絶対 URL はそのまま本文へ残します。
- `./image.png` や `image.png` のような相対パスは、選択した Markdown attachment と同じディレクトリを基準に解決します。
- 相対パス画像は、実ファイルが存在するだけではなく、WordPress の Media Library attachment として登録済みである必要があります。
- 画像最適化プラグインが元画像を `avif` / `webp` などへ置き換えている場合は、同じ basename の代替拡張子を探索します。例: `hero.png` → `hero.avif`
- `featuredImage` も同じ解決ルールを使います。解決できた画像はアイキャッチに設定されます。
- 画像を相対パスで使う場合は、Markdown をメディアライブラリから選んでインポートする運用を推奨します。
- WordPress の `Settings > Media` で `Organize my uploads into month- and year-based folders` をオフにし、Markdown と参照画像を同じ `uploads` ディレクトリに置く運用を推奨します。
- ただし年月フォルダ運用がオンでも、同名ファイルが一意なら uploads 配下全体からのフォールバック解決を試みます。
- 画像ファイル名は記事単位で衝突しにくい一意な名前を推奨します。同名ファイルが複数ある運用だと、意図しない画像を参照してしまう原因になります。
- 例: `web-caching-layers-hero.png`, `web-caching-layers-diagram-01.png`
- Dry Run では `Resolved images` と `Featured image` に解決結果を表示します。
- `featuredImage` が解決できない場合はエラーになります。本文画像は解決できなくても警告を出し、元の記法を残します。

解決順は次のとおりです。

1. 絶対 URL は Media Library attachment の URL と照合します。`wp_get_attachment_url()` で変換済みの URL だけでなく、uploads から組み立てた canonical URL にも一致判定します。
2. 相対パスは Markdown source attachment と同じディレクトリで、まず元のファイル名を探します。
3. 同じディレクトリで見つからなければ、同じ basename の代替拡張子を優先順付きで探します。優先順は `元拡張子 -> avif -> webp -> jpg -> jpeg -> png -> gif` です。
4. それでも見つからなければ、uploads 配下全体と Media Library attachment を同じ basename で再探索し、Markdown ディレクトリに最も近い候補を採用します。
5. 解決できた本文画像 URL は、CDN フィルタ後 URL ではなく uploads の canonical URL を本文へ保存します。

管理画面ログの意味は次のとおりです。

- `source path in uploads was unavailable`
  Markdown source attachment の実パスが取れず、相対解決の基準ディレクトリを決められなかった状態です。
- `was not found in the Markdown directory, optimized variant candidates, or matching Media Library entries`
  元ファイル名、代替拡張子、uploads 全体の basename フォールバックまで試しても候補が見つからなかった状態です。
- `matched a file in uploads, but no Media Library attachment was registered`
  実ファイル自体は見つかったものの、WordPress attachment として未登録だった状態です。

例:

```yaml
---
title: "Caching Layers"
slug: "caching-layers"
postType: "post"
featuredImage: "web-caching-layers.png"
---
![構成図](web-caching-layers.png)
```

## Development Commands
- 依存インストール: `composer install`
- `wp-env` 依存インストール: `bun install`
- `wp-env` 起動: `bun run wp-env:start`
- `wp-env` 停止: `bun run wp-env:stop`
- `wp-env` 破棄: `bun run wp-env:destroy`
- メタデータ同期: `composer sync-meta`
- メタデータ検証: `composer check-meta`
- 配布物ビルド: `composer build-dist`
- 構文チェック: `Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }`
- テスト: `vendor\\bin\\phpunit --configuration phpunit.xml.dist`
- 配布準備: `composer install --no-dev`

## Distribution
`composer build-dist` を実行すると、`composer sync-meta` を先に実行したうえで `dist/markdown-upload-importer` を作成します。`ZipArchive` が利用できる環境では `dist/markdown-upload-importer.zip` も作成します。配布用 zip の正本は GitHub Release workflow が生成する成果物です。

1. `composer build-dist` を実行する
2. `dist/markdown-upload-importer/markdown-upload-importer.php` の `Plugin Name` と `Text Domain` を確認する
3. ローカルで zip が生成された場合だけ `dist/markdown-upload-importer.zip` を確認する
4. 正式配布は GitHub Release の成果物を使う

リポジトリのローカルフォルダ名を変更していても問題ありません。
配布時はこのセクションの `markdown-upload-importer` を基準にパッケージングしてください。

## Release Automation
- GitHub Release を `v1.0.0` のようなタグ名で公開すると、Actions が `tools/build-dist.php` を使って `markdown-upload-importer-v1.0.0.zip` を自動生成して Release に添付する
- zip の中身は `markdown-upload-importer/` フォルダ直下にプラグイン配布物が入る
- 配布物は `composer install --no-dev` を実行した内容で作られる

PowerShell 例:
```powershell
composer build-dist
```

## Repository Layout
- `README.md` : プロジェクト概要と現時点の前提
- `docs/initial-brief.md` : 初回要件整理メモ
- `docs/project-spec.md` : 仕様と受け入れ条件の正本
- `docs/coding-rules.md` : 実装判断ルール
- `AGENTS.md` : AI エージェント向け入口
- `markdown-upload-importer.php` : プラグインのエントリーポイント
- `includes/` : 管理画面、インポート、検証、変換のクラス群
- `languages/` : プラグインの翻訳ファイル
- `tests/` : 現在の単体テスト

## Notes
- 既定値や運用ルールは特定サイトに依存しすぎないようにし、プロジェクト固有の値はハードコードせず、MVP はコード上のホワイトリスト設定で制御する
- 外部通信は WordPress 標準のアップロード処理と管理画面操作に限定し、Markdown 内の外部 URL は取得しない
- 依存パッケージはコミットせず、`vendor/` はローカルまたは配布ビルドで生成する
- `dist/` の配布物はコミットせず、必要な zip は GitHub Release workflow で生成する
