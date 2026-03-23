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
- 初期前提: `PHP 8.0+`, `WordPress 6.5+`, `Composer`
- 想定依存: `league/commonmark`, `symfony/yaml`
- MVP は単一サイト運用を前提とし、マルチサイト対応は対象外

## Scope
- 単一の UTF-8 Markdown ファイルをアップロードして取り込む
- メディアライブラリ上の既存 Markdown attachment からも取り込める
- frontmatter の `title`, `slug`, `excerpt`, `status`, `meta`, `taxonomies` などを既存 WordPress データへマッピングする
- `slug + post_type` を基準に新規作成または更新する
- `category` と `post_tag` は未存在ならインポート時に新規作成する
- Dry Run と実行ログで保存前の確認と失敗理由を可視化する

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

## Development Commands
- 依存インストール: `composer install`
- 構文チェック: `Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }`
- テスト: `vendor\\bin\\phpunit --configuration phpunit.xml.dist`
- 配布準備: `composer install --no-dev`

## Distribution
1. 配布用ディレクトリ `dist/markdown-upload-importer` を作り直す
2. `markdown-upload-importer.php`, `composer.json`, `composer.lock`, `readme.txt`, `includes/`, `languages/`, `vendor/` をコピーする
3. `dist/markdown-upload-importer/markdown-upload-importer.php` の `Plugin Name` と `Text Domain` を確認する
4. 必要なら `dist/markdown-upload-importer.zip` を作る

リポジトリのローカルフォルダ名を変更していても問題ありません。
配布時はこのセクションの `markdown-upload-importer` を基準にパッケージングしてください。

## Release Automation
- GitHub Release を `v1.0.0` のようなタグ名で公開すると、Actions が `markdown-upload-importer-v1.0.0.zip` を自動生成して Release に添付する
- zip の中身は `markdown-upload-importer/` フォルダ直下にプラグイン配布物が入る
- 配布物は `composer install --no-dev` を実行した内容で作られる

PowerShell 例:
```powershell
Remove-Item .\dist\markdown-upload-importer -Recurse -Force -ErrorAction SilentlyContinue
New-Item .\dist\markdown-upload-importer -ItemType Directory | Out-Null
Copy-Item .\markdown-upload-importer.php,.\composer.json,.\composer.lock,.\readme.txt .\dist\markdown-upload-importer\
Copy-Item .\includes .\languages .\vendor .\dist\markdown-upload-importer\ -Recurse
Compress-Archive -Path .\dist\markdown-upload-importer -DestinationPath .\dist\markdown-upload-importer.zip -Force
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
