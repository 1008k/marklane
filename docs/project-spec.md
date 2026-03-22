# プロジェクト仕様書

この文書は `Markdown Upload Importer` の正本仕様です。日々の実装判断は `docs/coding-rules.md`、セットアップと運用は `README.md` を参照してください。

## 1. プロジェクト概要
- プロジェクト名: `Markdown Upload Importer`
- 想定カテゴリ: `WordPress plugin`
- 目的: Markdown 記事を WordPress へ安全に取り込み、frontmatter をもとに既存投稿を新規作成または更新できるようにする
- 主な対象ユーザー: Happas blog の運用者、WordPress の編集担当者
- 対象範囲: WordPress 管理画面からの単一 `.md` ファイル取り込みと、その結果確認

## 2. 成功条件
- 単一 `.md` ファイルから投稿を作成できる
- `slug + post_type` が一致する既存投稿を更新できる
- frontmatter の主要項目が既存の投稿タイプ、タクソノミー、メタへ反映される
- Dry Run で保存予定内容とエラー内容を確認できる
- 失敗時に何が原因だったかを管理画面で判別できる

## 3. 非目的
- カスタム投稿タイプの登録
- カスタムフィールド定義の作成
- タクソノミーの新規設計
- Markdown エディタや差分エディタの提供
- 画像の自動ダウンロード、アイキャッチ自動生成、OGP 生成
- 複数ファイル一括取り込み、ZIP 取り込み、REST API 取り込み、WP-CLI 取り込み
- ACF / Pods の代替になる汎用データモデリング機能

## 4. 運用前提と既定値
- MVP は単一サイト運用を前提とする。WordPress マルチサイト対応は対象外
- 初期前提の対応環境は `WordPress 6.5+`, `PHP 8.0+`, `Composer`
- 投稿タイプとカスタムフィールドは既存のもののみを対象とする
- タクソノミーは既存のもののみを対象とするが、`category` と `post_tag` のターム追加だけはインポート時に許可する
- Markdown 内の外部 URL は取得しない。コンテンツ中に残すだけとする
- Markdown 内の相対パス画像やローカル参照は変換しない。検出した場合は警告として扱う
- 実装に追加依存を入れる場合は、必要性と保守コストを説明できること

## 5. 対応範囲

### 5.1 入力
- 単一の `.md` ファイル
- UTF-8 エンコード
- 改行コードは `LF` / `CRLF` を許容

### 5.2 出力
- WordPress 投稿の新規作成
- 既存 WordPress 投稿の更新

### 5.3 対象 WordPress 要素
- 標準投稿 `post`
- 既存のカスタム投稿タイプ
- 既存のカテゴリ、タグ、カスタムタクソノミー
- 既存のカスタムフィールド

## 6. ファイルアップロード仕様
- `.md` のアップロード許可は `upload_mimes` フィルタを利用して実装する
- 許可する MIME type は `text/markdown` と `text/plain`
- アップロードした `.md` は WordPress のアップロード領域に保存する
- Markdown 本文そのものは投稿メタへ二重保存しない
- 元 Markdown のソース・オブ・トゥルースは、アップロード済みの `.md` attachment とする

## 7. 投稿との関連付け
- 投稿と元 `.md` ファイルは以下の投稿メタで関連付ける
- `_mui_markdown_attachment_id`
- `_mui_markdown_source_hash`
- `_mui_markdown_imported_at`
- `source_hash` は、UTF-8 として読めたファイル全文を `LF` に正規化したうえで計算した `SHA-256` とする
- 同一投稿に対して `source_hash` が前回値と一致する場合は、保存処理をスキップして「変更なし」としてログを出す

## 8. Frontmatter 仕様

### 8.1 記法
- YAML frontmatter を使用する
- ファイル先頭が単独行 `---` の場合のみ frontmatter ありとみなす
- 次の単独行 `---` までを frontmatter として抽出する
- それ以降を Markdown 本文とする
- frontmatter が存在しない場合はエラーとする

### 8.2 必須項目
- `title`
- `slug`
- `category`
- `subCategory`
- `excerpt`

### 8.3 任意項目
- `postType`
- `tags`
- `status`
- `date`
- `meta`
- `taxonomies`

### 8.4 項目の意味と制約
- `title`: 投稿タイトル。文字列必須
- `slug`: 投稿スラッグ。更新判定にも使用する。WordPress 保存前に sanitize し、空になった場合はエラー
- `category`: Happas 運用ルール判定に使う親カテゴリ相当の論理値。既存カテゴリの slug または名前を指定できる
- `subCategory`: 実際に付与する子カテゴリ相当の論理値。既存カテゴリの slug または名前を指定できる
- `excerpt`: 投稿抜粋。文字列必須
- `postType`: 保存先投稿タイプ。未指定時は `post`
- `tags`: 投稿タグ。文字列配列のみ許可し、各値は tag slug または名前を指定できる
- `status`: `draft` または `publish` のみ許可。未指定時は `draft`
- `date`: 将来拡張用として受理は可能だが、MVP では保存せず警告を出す
- `meta`: 既存カスタムフィールドへ保存する連想配列。MVP では scalar 値のみ許可する
- `taxonomies`: 既存タクソノミーへ割り当てる連想配列。各値は文字列配列のみ許可し、実行時は slug 一致を優先し、見つからない場合のみ名前の完全一致を試す

### 8.5 Frontmatter 例
```yaml
---
title: "Featured Image from URL｜外部画像をサムネイルにできる"
slug: "featured-image-from-url"
postType: "post"
category: "wordpress"
subCategory: "plugin"
tags:
  - "wordpress"
  - "plugin"
excerpt: "外部画像をアイキャッチとして使いたいときに便利なプラグインです。"
status: "draft"
meta:
  plugin_url: "https://wordpress.org/plugins/featured-image-from-url/"
  pricing_note: "無料版あり・一部機能は有料"
taxonomies:
  post_tag:
    - "featured-image"
---
```

## 9. カテゴリとタクソノミーの運用ルール
- `category` と `subCategory` は Happas 固有ルール用の shorthand として扱う
- `category: "wordpress"` かつ `subCategory: "plugin"` の場合は、投稿に子カテゴリ `plugin` のみ付与し、親カテゴリ `wordpress` は直接付与しない
- `taxonomies.category` は、`category` / `subCategory` と同時指定できる
- `category` / `subCategory` と `taxonomies.category` が同時指定された場合は、`subCategory` によるカテゴリ割り当てへ `taxonomies.category` の値を追加マージする
- ターム解決は、まず slug 一致を試し、見つからない場合のみ名前の完全一致を試す
- `category` と `post_tag` は、指定タームが存在しない場合に限り slug と name に同じ値を使って新規作成できる
- `category` と `post_tag` 以外のカスタムタクソノミーは、指定タームが存在しない場合はエラーとし、保存処理を中止する

## 10. カスタム投稿タイプ・メタ・タクソノミー対応

### 10.1 基本方針
- 本プラグインは、既に存在する投稿タイプ、メタ、タクソノミーへのインポートを基本とする
- ただし `category` と `post_tag` のターム作成だけは例外として許可する
- 保存対象はホワイトリスト方式で制御する

### 10.2 ホワイトリスト
- 許可する投稿タイプ、メタキー、タクソノミーはコード上の設定配列で管理する
- MVP では管理画面からホワイトリストを編集しない
- 実装ではフィルターフックを用意し、環境ごとの上書きを可能にする

### 10.3 保存ルール
- `postType` がホワイトリスト外、または WordPress 上に存在しない場合はエラー
- `meta` の未許可キーは保存せず、警告ログへ記録する
- `meta` の値が scalar でない場合はエラー
- `taxonomies` の未許可キーは保存せず、警告ログへ記録する
- `taxonomies` の値が配列でない場合はエラー
- `category` と `post_tag` のタームが存在しない場合は、Dry Run では作成予定として表示し、本実行では新規作成してから割り当てる
- その他の `taxonomies` のタームが存在しない場合はエラー

## 11. Markdown パーサー仕様
- Markdown パーサーは `league/commonmark` を使用する
- YAML パーサーは `symfony/yaml` を使用する
- Composer 依存は `league/commonmark` と `symfony/yaml` を追加する
- Markdown 変換は `CommonMark Core + GFM` 拡張を有効にする
- 対応構文は見出し、段落、箇条書き、番号付きリスト、リンク、画像、コードブロック、水平線とする
- Markdown 内の生 HTML は入力として受け付けるが、保存前に WordPress 側のサニタイズを通す
- 変換後 HTML を `post_content` に保存し、表示時レンダリングは行わない
- 保存前の HTML は `wp_kses_post()` を通す

## 12. インポート処理仕様

### 12.1 全体フロー
1. `.md` ファイルをアップロード、またはメディアライブラリから既存 Markdown attachment を選択する
2. frontmatter を抽出する
3. YAML をパースする
4. 本文 Markdown を抽出する
5. Markdown を HTML に変換する
6. HTML をサニタイズする
7. 保存対象の投稿タイプ、メタキー、タクソノミー、タームを事前検証する
8. `category` と `post_tag` の不足タームがあれば、本実行時のみ新規作成する
9. `slug + post_type` による既存投稿判定を行う
10. `source_hash` を比較し、変更なしなら保存をスキップする
11. Dry Run の場合はここで終了し、保存予定内容とログだけを返す
12. 本実行で新規アップロードファイルの場合のみ attachment として保存する
13. 新規作成または更新を実行する
14. カテゴリ、タグ、タクソノミー、メタを保存する
15. attachment ID、source hash、imported at を投稿メタへ保存する
16. ログを表示する

### 12.2 更新判定
- 更新判定キーは `slug + post_type` とする
- 同一キーの既存投稿が 1 件なら更新する
- 一致する投稿が 0 件なら新規作成する
- 一致する投稿が複数件ある場合は、対象を特定できないためエラーとする

### 12.3 ステータスの優先順位
- 管理画面で「frontmatter の値を使う」を選んだ場合は frontmatter の `status` を使う
- 管理画面で `draft` または `publish` を明示選択した場合は、その値を優先する
- frontmatter に `status` がなく、画面指定もない場合は `draft` とする

### 12.4 保存先
- `post_content`: 変換後 HTML
- `post_title`: `title`
- `post_excerpt`: `excerpt`
- `post_name`: `slug`
- `post_status`: frontmatter または画面設定値
- `post_type`: `postType` または `post`

### 12.5 失敗時の挙動
- 保存処理開始前に、可能な検証はすべて先に実施する
- 新規作成または更新が始まった後に一部保存で失敗した場合、そのリクエストは失敗として扱い、失敗箇所をログへ残す
- 既存投稿更新の完全ロールバックは MVP 対象外とする
- 新規投稿作成後に後続処理で失敗した場合は、可能な範囲で作成直後の投稿削除を試み、削除に失敗した場合もその事実をログへ残す

## 13. 管理画面仕様
- メニューは `ツール > Markdown Upload Importer` とする
- 画面項目は、ドラッグドロップ領域、メディアライブラリ起動ボタン、既存 Markdown attachment 選択、投稿ステータス選択、既存 slug 更新の有無、Dry Run 実行チェック、実行ボタン、実行結果表示領域とする
- 投稿ステータス選択には `frontmatter の値を使う`, `draft`, `publish` を用意する
- Dry Run は実保存を行わず、作成予定または更新予定、タイトル、slug、投稿タイプ、カテゴリ、タクソノミー、タグ、保存予定メタ、エラー、警告を表示する
- Dry Run の直後は、直前に読み込んだ Markdown を同じ画面内で再利用できるようにする
- 実行結果は WordPress 標準 notice スタイルを使いつつ、プラグイン画面内の結果領域に表示する
- 既存 slug 更新を無効にした状態で既存投稿が見つかった場合は、上書きせずエラーを返す

## 14. エラー・警告仕様

### 14.1 エラー条件
- `.md` ファイルでない
- UTF-8 として読めない
- frontmatter が存在しない
- YAML 構文が不正
- 必須項目が不足
- `tags` が配列でない
- `status` が不正
- Markdown 本文が空
- 指定された `postType` が存在しない
- ホワイトリスト外の `postType`
- `slug + post_type` で複数投稿が見つかる
- 指定されたタクソノミーまたはタームが存在しない
- 投稿保存失敗

### 14.2 警告条件
- 許可されていないメタキー
- 許可されていないタクソノミー
- `date` が指定されたが未使用
- 相対パス画像またはローカル参照を検出した
- `source_hash` が前回と同一で、保存をスキップした
- `category` または `post_tag` のタームを新規作成した

## 15. セキュリティ仕様
- 管理画面の実行は nonce 検証を必須とする
- 実行権限は `edit_others_posts` と `upload_files` を両方持つユーザーに限定する
- アップロードは WordPress 標準 API を利用する
- HTML は `wp_kses_post()` でサニタイズする
- 許可されていない投稿タイプ、メタキー、タクソノミーは保存しない
- エラーログには機密情報やファイル本文をそのまま出力しない

## 16. 実装構成案

### 16.1 ディレクトリ構成
```text
happas-markdown-importer/
|- plugin.php
|- composer.json
|- includes/
|  |- class-admin-page.php
|  |- class-importer.php
|  |- class-frontmatter-parser.php
|  |- class-markdown-converter.php
|  |- class-post-mapper.php
|  |- class-validator.php
|  `- class-logger.php
`- assets/
```

### 16.2 クラス責務
- `MUI_Admin_Page`: 管理画面表示、フォーム処理、実行結果表示
- `MUI_Importer`: インポート全体の制御、新規作成または更新判定、保存処理の呼び出し
- `MUI_Frontmatter_Parser`: frontmatter 抽出、YAML パース
- `MUI_Markdown_Converter`: Markdown から HTML への変換
- `MUI_Post_Mapper`: frontmatter と WordPress 投稿データのマッピング、カテゴリ、タグ、タクソノミー、メタの反映
- `MUI_Validator`: 必須項目チェック、ホワイトリスト判定、整合性検証
- `MUI_Logger`: エラー、警告、成功メッセージの管理

## 17. 非機能要件
- 保守しやすい責務分離になっていること
- バリデーション失敗時の挙動が明示されていること
- ローカル開発と CI で同じ依存解決結果を再現できること
- 重要ロジックに対する自動テスト方針があること
- 外部通信や権限追加の有無を説明できること

## 18. テスト方針
- `MUI_Frontmatter_Parser` では frontmatter 抽出、UTF-8 検証、YAML エラーを単体テストする
- `MUI_Validator` では必須項目、ホワイトリスト、taxonomy 競合ルール、status 制約を単体テストする
- `MUI_Post_Mapper` では frontmatter から WordPress 保存データへの変換を単体テストする
- `MUI_Importer` では `slug + post_type` による新規作成、更新、重複検出、Dry Run を統合テストする
- 管理画面は nonce、権限チェック、保存結果表示を手動確認または WordPress 統合テストで検証する

## 19. MVP 範囲
- `.md` アップロード
- frontmatter 解析
- Markdown から HTML への変換
- 投稿の新規作成または更新
- `excerpt`, `slug`, `status` の反映
- Happas の `category / subCategory` ルール対応
- `tags` の反映
- 既存 `postType` への対応
- 既存 `meta / taxonomy` への対応
- Dry Run
- 実行ログ

## 20. 将来拡張候補
- 複数ファイル一括インポート
- ZIP 対応
- インポート履歴
- 差分プレビュー
- 添付済み `.md` からの再インポート
- `date` の正式反映
- WP-CLI 対応
- REST API 経由のインポート
- マルチサイト対応

## 21. 受け入れ条件
- `.md` ファイルをアップロードして投稿作成できる
- 同一 `slug + post_type` の既存投稿を更新できる
- Markdown が HTML として正常表示される
- frontmatter の `title`, `slug`, `excerpt`, `status`, `tags` が反映される
- `category: wordpress` と `subCategory: plugin` のとき `plugin` カテゴリのみ付与される
- 既存 `postType`, `meta`, `taxonomy` に値を保存できる
- 元 `.md` の attachment ID と source hash が投稿に紐付く
- Dry Run で内容確認できる
- エラー時に原因が分かる
- テスト方針と未対応事項が文書化されている
