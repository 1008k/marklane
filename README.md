# Markdown Upload Importer

Markdown ファイルを WordPress に取り込み、YAML frontmatter をもとに投稿を新規作成または更新するための `docs-first` なプラグインプロジェクトです。
現時点では実装より先に、対象範囲、運用ルール、受け入れ条件を固めることを優先します。

## Overview
- 主用途は、AI やコーディングエージェントが生成した記事用 Markdown を WordPress へ安全に流し込むこと
- 対象は Happas blog の運用効率化だが、仕様は WordPress の既存投稿タイプや既存タクソノミーにも拡張できる形で整理する
- 本プロジェクトはインポーター専用であり、投稿タイプ定義やメディア自動取得のような周辺機能は MVP に含めない

## Current Status
- 仕様の正本は `docs/project-spec.md`
- 実装判断の基準は `docs/coding-rules.md`
- 初回の前提と未確定事項は `docs/initial-brief.md`
- 詳細ドラフトは `仕様書ドラフト.md` に残し、必要事項は順次正本へ取り込む

## Planned Stack
- 想定カテゴリ: WordPress プラグイン
- 初期前提: `PHP 8.0+`, `WordPress 6.5+`, `Composer`
- 想定依存: `league/commonmark`, `symfony/yaml`
- MVP は単一サイト運用を前提とし、マルチサイト対応は対象外

## Scope
- 単一の UTF-8 Markdown ファイルをアップロードして取り込む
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
4. `ツール > Markdown Upload Importer` から `.md` ファイルを取り込む

## Development Commands
- 依存インストール: `composer install`
- 構文チェック: `Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }`
- テスト: `vendor\\bin\\phpunit --configuration phpunit.xml.dist`
- ビルド: 現時点では不要。PHP のみで構成し、配布時は `composer install --no-dev` を使う

## Repository Layout
- `README.md` : プロジェクト概要と現時点の前提
- `docs/initial-brief.md` : 初回要件整理メモ
- `docs/project-spec.md` : 仕様と受け入れ条件の正本
- `docs/coding-rules.md` : 実装判断ルール
- `AGENTS.md` : AI エージェント向け入口
- `plugin.php` : プラグインのエントリーポイント
- `includes/` : 管理画面、インポート、検証、変換のクラス群
- `tests/` : 現在の単体テスト
- `仕様書ドラフト.md` : 取り込み前の原案

## Notes
- 既定値や運用ルールは Happas blog 前提で書いているが、プロジェクト固有の値はハードコードせず、MVP はコード上のホワイトリスト設定で制御する
- 外部通信は WordPress 標準のアップロード処理と管理画面操作に限定し、Markdown 内の外部 URL は取得しない
- 依存パッケージはコミットせず、`vendor/` はローカルまたは配布ビルドで生成する
