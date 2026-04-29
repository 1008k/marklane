# 機能アイデアメモ

この文書は、今後の実装候補を整理するための検討メモです。
無料版の正本仕様は `docs/project-spec.md`、Pro 版の仕様メモは `docs/pro-spec.md` を優先します。
ここにある項目は採用決定済みではなく、実装着手前に仕様、README、テスト方針へ反映するか判断します。

## 無料版向きの候補
- 投稿編集画面から frontmatter 付き Markdown をダウンロードする
- Dry Run で既存投稿との差分を表示する
- インポート結果の履歴を管理画面で確認できるようにする
- 既存 Markdown attachment から再インポートしやすい導線を追加する
- frontmatter の最小テンプレートを管理画面からコピーできるようにする
- 画像解決プレビューを表形式で詳しく表示する

## Pro 版向きの候補
- 複数 Markdown の一括インポート
- ZIP インポート
- カスタムフィールド / ACF 向けの frontmatter 入出力
- 予約投稿や公開キュー
- WP-CLI 対応
- チーム運用向けのインポートログ / 監査ログ
- 複数投稿の Markdown 一括エクスポート

## 投稿編集画面からの Markdown ダウンロード

### 目的
- WordPress 上で編集した投稿を Markdown としてバックアップできるようにする
- WordPress 側で調整した内容をローカル原稿へ戻し、再編集後に Marklane で再インポートできるようにする
- WordPress を公開先にしつつ、Markdown 原稿を手元や Git で管理し続けやすくする

### 想定 UI
- 投稿編集画面に `Download Markdown` または `Export Markdown` ボタンを追加する
- 対象投稿から frontmatter 付き `.md` ファイルを生成してダウンロードする
- まずは権限を満たす編集者だけが利用できる管理画面機能として扱う

### 出力候補
- `title`
- `slug`
- `postType`
- `excerpt`
- `status`
- `date`
- `category`
- `tags`
- `taxonomies`
- `featuredImage`
- `lang`
- `translations`

本文は `post_content` から Markdown へ変換する。

### 注意点
- 元 Markdown の完全復元ではなく、現在の投稿内容から再編集しやすい Markdown を生成する機能として定義する
- WordPress に保存されている本文は HTML のため、HTML から Markdown への変換で書式や空白が変わる可能性がある
- Markdown 変換ライブラリを追加する場合は、依存の必要性、保守状況、WordPress 5.6+ / PHP 8.1+ との互換性を確認する
- カスタムフィールドや ACF の出力は Pro 版候補として扱い、無料版では標準投稿フィールドとタクソノミーを優先する

### 最小実装候補
- 標準投稿フィールドを frontmatter 化する
- カテゴリとタグを frontmatter 化する
- `featuredImage` を URL またはファイル名で出力する
- `post_content` を CommonMark 風 Markdown へ変換する
- 投稿編集画面に 1 つのダウンロードボタンを追加する
