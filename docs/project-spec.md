# プロジェクト仕様書

この文書は `Marklane` の正本仕様です。実装判断は `docs/rules-coding.md`、構造は `ARCHITECTURE.md`、セットアップと運用は `README.md` を参照してください。

## この文書の位置づけ
- この文書は単一プラグインとして「何を作るか」「どこまでを対象にするか」「何を満たせばよいか」を定義する
- 実装ルールやコーディングスタイルは `docs/rules-coding.md` で管理する
- 実装と衝突した場合は、この文書と `docs/rules-coding.md` を見直し、必要なら両方を更新する
- 実装や文書更新の前に、完了条件と確認方法を明確にする
- 未採用の将来機能はGitHub Issueを正本とし、この文書には現在有効な仕様だけを置く


### バッチ取り込み
- 複数のMarkdownファイルを選択した場合、各ファイルを単体と同じインポート処理で順番に実行する。
- Dry Runと本実行の両方に対応し、結果はファイルごとに表示する。原則として一部の失敗で残りを停止しない。
- 1回のリクエスト上限は既定50件とし、`marklane_batch_max_files`フィルターで変更できる。超過時は処理前にエラーとする。
- 単一ファイルを選んだ場合は従来と同じ処理・結果を使う。

## 1. プロジェクト概要
- プロジェクト名: `Marklane`
- 想定カテゴリ: `WordPress plugin`
- 目的: Markdown 記事を WordPress へ安全に取り込み、frontmatter をもとに既存投稿を新規作成または更新できるようにする
- 主な対象ユーザー: サイト運用者、WordPress の編集担当者
- 対象範囲: WordPress 管理画面からの単体・複数 `.md` ファイル取り込みと、その結果確認

## 公開向けプロダクト情報

### 一言でいうと

Markdownで原稿を管理するWordPress運用者が、転記せず下書きとして取り込めるプラグイン。

### キャッチコピー

- 課題解決型: Markdown原稿の転記と投稿設定を、WordPress管理画面でまとめて取り込む。
- 得られる結果型: Markdown原稿から、投稿情報をそろえたWordPress下書きを作る。
- 利用シーン型: ローカルで書いた記事を、公開前にWordPressで確認したいときに。

### 誰のどんな困りごとを解決するか

最優先の利用者は、Markdownで記事原稿を管理し、単一サイトのWordPressを運用するサイト運用者・編集担当者です。原稿を投稿画面へ転記し、タイトルやカテゴリ、タグ、日付、アイキャッチ、公開状態を個別に設定する作業を減らします。

### 提供する価値

- Markdown原稿と投稿設定をまとめて取り込めるため、原稿とWordPress上の投稿情報を対応付けて管理できます。
- 保存前にDry Runで作成・更新内容、警告、画像解決状況を確認できるため、投稿前に取り込み結果を確認できます。
- frontmatterがない原稿でも、ファイル名と最初のH1から下書きを作成できるため、投稿設定を最初からすべて書かなくても取り込みを始められます。

### 代表機能

- Markdown取り込み → WordPress管理画面から、投稿を新規作成または既存の投稿を更新できる。
- YAML frontmatterの反映 → タイトル、スラッグ、カテゴリ、タグ、日付、アイキャッチ、投稿状態を投稿情報へ反映できる。
- Dry Run → 保存前に予定される作成・更新、分類、画像解決、警告、エラーを確認できる。
- メディアライブラリの画像解決 → 原稿内の相対画像パスや`featuredImage`を、既存のメディアライブラリ添付ファイルに結び付けられる。
- 任意の表示拡張 → 有効化時に、Mermaidコードブロック、対応するコールアウト記法、表示数式をフロントエンドで表示できる。

### 選ばれる理由

- 手作業で原稿を転記して投稿設定を個別に入力する代わりに、Markdownとfrontmatterから投稿情報を一度に取り込めます。
- 保存前にDry Runで取り込み予定と警告・エラーを確認してから、投稿を作成または更新できます。
- 表示拡張を有効にしても、Mermaidは通常のコードブロックとして保存されるため、無効化時はプレーンなコードブロック表示に戻せます。

### 利用シーン

- ローカルでMarkdown原稿を書き、WordPressには公開前の下書きとして取り込みたいとき。
- 同じスラッグの投稿を、修正したMarkdown原稿から更新したいとき。
- 記事本文の画像とアイキャッチを、既存のメディアライブラリのファイルに対応付けたいとき。

### 制約・対象外

- 対象は、単一サイトのWordPress管理画面から行う単一または複数の`.md`ファイル取り込みです。マルチサイト、ZIP、REST API、WP-CLIには対応しません。
- Block Editor固有のblocks、block themes、Interactivity API、wp-playground連携は、個別に仕様へ採用するまで対象外とします。
- カスタム投稿タイプ、カスタムフィールド、タクソノミーの定義や設計は行いません。
- 外部画像URLの自動ダウンロードは行いません。`featuredImage`の外部URLはFIFUが有効な場合に限ります。

### CTA

`Tools > Marklane` を開いて、Markdownを取り込む。

### 紹介ページ用の短文

Marklaneは、Markdownで管理した記事原稿をWordPress管理画面から取り込むプラグインです。frontmatterを使って投稿情報を反映し、Dry Runで作成・更新内容や警告を確認してから投稿できます。

### 製品一覧カード用の短文

Markdown原稿をWordPressの下書きへ取り込み、投稿設定と確認作業をまとめるプラグイン。

## 判断の軸

- 利用者が望むこと: Markdown原稿を転記せず、投稿設定も含めてWordPressへ取り込み、保存前に結果を確認できること。
- 運営・開発で大事にすること: 既存投稿やメタデータを尊重し、安全な取り込みと保守しやすい適用範囲を保つこと。
- このプロジェクトらしさ: 原稿管理はMarkdownのまま、Dry Runで確認してWordPressへ反映できること。

## 2. 成功条件
- 単一 `.md` ファイルから投稿を作成できる
- 通常は `slug + post_type`、Polylang 連携時は `slug + post_type + lang` が一致する既存投稿を更新できる
- frontmatter の主要項目が既存の投稿タイプとタクソノミーへ反映される
- Dry Run で保存予定内容とエラー内容を確認できる
- 失敗時に何が原因だったかを管理画面で判別できる
- Polylang が有効な場合に、frontmatter の言語情報から翻訳投稿を自動で紐づけできる

## 3. 非目的
- カスタム投稿タイプの登録
- カスタムフィールド定義の作成
- タクソノミーの新規設計
- Markdown エディタや差分エディタの提供
- 画像の自動ダウンロード、アイキャッチ自動生成、OGP 生成
- ZIP 取り込み、REST API 取り込み、WP-CLI 取り込み
- ACF / Pods の代替になる汎用データモデリング機能

## 4. 運用前提と既定値
- 単一サイト運用を前提とし、WordPressマルチサイトは対象外とする
- 対応環境は `WordPress 5.6+`, `PHP 8.0+`, `Composer`
- 投稿タイプは既存のもののみを対象とする
- タクソノミーは既存のもののみを対象とするが、`category` と `post_tag` のターム追加だけはインポート時に許可する
- Markdown 内の外部 URL は取得しない。コンテンツ中に残すだけとする
- WordPress の `uploads` を年月ディレクトリで分けない運用を推奨する。同一ディレクトリ配置を優先するが、uploads全体とMedia Libraryのbasenameフォールバックも利用できる
- Markdown 内の相対パス画像は、メディアライブラリ選択時はMarkdown attachmentの保存ディレクトリ、ローカル入力時はuploadsの想定配置先を基準に解決し、既存のMedia Library画像URLへ変換する
- `featuredImage` が相対パスの場合も、本文画像と同じ入力経路別の基準を使用する
- 画像解決の正本実装は `Marklane_Media_Resolver` とし、本文画像と `featuredImage` は同じ探索規則を共有する
- 実装に追加依存を入れる場合は、必要性と保守コストを説明できること

## 5. 対応範囲

### 5.1 入力
- 単体または複数の `.md` ファイル（1件5 MiB以下、1回最大50件）
- 既定の最大ファイルサイズは 5 MiB とする
- UTF-8 エンコード
- 改行コードは `LF` / `CRLF` を許容

### 5.2 出力
- WordPress 投稿の新規作成
- 既存 WordPress 投稿の更新

### 5.3 対象 WordPress 要素
- 標準投稿 `post`
- 既存のpublicなカスタム投稿タイプ
- 既存の `category`、`post_tag`、publicかつ管理画面で扱えるカスタムタクソノミーへ割り当てられる

## 6. ファイルアップロード仕様
- `.md` のアップロード許可は `upload_mimes` フィルタを利用して実装する
- Markdown の最大ファイルサイズは既定 5 MiB とし、`marklane_max_markdown_bytes` filter でサイト要件に応じて変更できる
- 許可する MIME type は `text/markdown` と `text/plain`
- ローカルのドロップゾーンまたはOSファイル選択から読み込んだ `.md` は一時データとして処理し、メディアライブラリの attachment には登録しない
- メディアライブラリで明示的にアップロード・選択した `.md` は attachment として保存・再利用する
- Markdown 本文そのものは投稿メタへ二重保存しない
- ローカル入力の元Markdownはサイト内に永続保存しない。元原稿の保管は利用者に委ねる。メディアライブラリ経由の元Markdownは既存attachmentを参照する
- 従来のMarklaneが保存したMarkdown attachmentには、生ファイルのSHA-256を `_marklane_markdown_file_hash` attachment metaとして保持している。ローカル入力では新たなattachmentを作成・再利用しない
- 既存のMarkdown attachment探索用のハッシュ照合は互換用ヘルパーに残るが、ローカル入力からattachmentを探して自動再利用する処理は行わない
- legacy fallback の上限は `marklane_markdown_attachment_legacy_scan_limit` filter で変更できる
- Marklane は元 `.md` attachment に追加のアクセス制御を付与しない。ファイルURLの到達可否は WordPress、Webサーバー、CDN等のサイト側設定に従い、投稿の `draft` / `publish` 状態とは独立して扱う

## 7. 投稿との関連付け
- 投稿と元 `.md` ファイルは以下の投稿メタで関連付ける
- `_marklane_markdown_attachment_id`
- `_marklane_markdown_source_hash`
- `_marklane_markdown_import_fingerprint`
- `_marklane_markdown_imported_at`
- `source_hash` は、UTF-8 として読めたファイル全文を `LF` に正規化したうえで計算した `SHA-256` とする
- import fingerprint は `source_hash` と、保存結果へ影響する投稿状態・日付モード・frontmatter救済・Markdown表示拡張・Polylang利用可否・明示した翻訳先の解決状態・fingerprint schema version から計算する
- 同一投稿で `source_hash` と import fingerprint が一致し、かつ選択したMarkdown attachment ID（ローカル入力の場合は0）も前回と同じ場合のみ本文等の保存をスキップして「変更なし」としてログを出す。入力経路・attachmentが変わったときは相対画像を含め再解決して保存する。Dry Runは保存しない
- `date_mode = current` は実行時刻自体が保存結果へ影響するため、fingerprint が一致しても保存をスキップしない

## 8. Frontmatter 仕様

### 8.1 記法
- YAML frontmatter を使用する
- ファイル先頭が単独行 `---` の場合のみ frontmatter ありとみなす
- 次の単独行 `---` までを frontmatter として抽出する
- それ以降を Markdown 本文とする
- frontmatter が存在しない場合でも Markdown 本文だけで取り込みできる
- 管理画面で救済オプションを有効にした場合、YAML frontmatter の構文エラー時は frontmatter を無視し、Markdown 本文だけで新規 `draft` を作成できる

### 8.2 自動補完項目
- `title`
- `slug`

これらは frontmatter で指定できるが、未指定の場合は補完する。`title` は最初の H1、見つからなければファイル名から補完し、`slug` はファイル名から補完する。補完後に `title` または `slug` が空になる場合はエラーとする。

### 8.3 任意項目
- `excerpt`
- `category`
- `postType`
- `tags`
- `status`
- `date`
- `lang`
- `translations`
- `featuredImage`

`lang` と `translations` は多言語連携時のみ使う任意項目であり、通常の単言語インポートでは不要とする。

### 8.4 項目の意味と制約
- `title`: 投稿タイトル。未指定時は最初の H1、見つからなければファイル名から補完する
- `slug`: 投稿スラッグ。更新判定にも使用する。未指定時はファイル名から補完する。WordPress 保存前に sanitize し、空になった場合はエラー
- `category`: 投稿へ付与するカテゴリの配列。各値は既存カテゴリの slug または名前を指定できる。未指定ならカテゴリは変更しない
- `excerpt`: 投稿抜粋。未指定なら空文字として保存する
- `postType`: 保存先投稿タイプ。未指定時は `post`
- `tags`: 投稿タグ。文字列配列のみ許可し、各値は tag slug または名前を指定できる
- `status`: `draft` または `publish` のみ許可。未指定時は `draft`
- frontmatter がない場合の既定値は `postType=post`, `status=draft`, `excerpt=''`, `category=[]`, `tags=[]` とする
- `date`: 任意の投稿日。妥当な日時として解釈できる場合は `post_date` / `post_date_gmt` として保存する。`2026-03-27T18:45:00` や `2026-03-27T18:45:00+09:00` のような ISO 8601 形式を受け付ける
- `lang`: Polylang の言語 slug。指定時は Polylang が有効で、対象投稿タイプを管理している必要がある
- `translations`: `language => slug` の連想配列。Polylang の翻訳候補を frontmatter だけで表現する。現在の `lang` を含める場合は `slug` と一致している必要がある
- `taxonomies`: publicかつ `show_ui` が有効な既存タクソノミーの `taxonomy => string[]`。`category`・`post_tag` はそれぞれ `category`・`tags` を使う
- `featuredImage`: アイキャッチとして設定する画像参照。Markdown attachment からの相対パス、または絶対 URL を受け付ける。相対パスは Media Library に登録済みの画像 attachment を解決できない場合エラー。絶対 URL は Media Library の既存 attachment URL と一致すれば通常のアイキャッチとして設定し、FIFU が有効な場合のみ外部 URL のまま設定できる。画像最適化プラグインで同じ basename の `avif` / `webp` などへ変換されている場合は、その代替拡張子も解決対象に含める

`translations` の値は、各言語版の既存 WordPress 投稿を探すための `slug` として扱う。
たとえば `lang: ja` かつ `translations.en: "moonlit-garden-notes"` の場合、この Markdown 自体は日本語記事であり、英語版投稿の `slug` が `moonlit-garden-notes` であることを意味する。
`translations` に現在の `lang` を含める場合は、その値は同じ frontmatter 内の `slug` と一致していなければならない。

### 8.5 画像運用ルール
- 本文画像は標準的な Markdown 画像記法 `![alt](path)` を使う
- 絶対 URL の画像はそのまま `post_content` に残す
- メディアライブラリから選択したMarkdownでは、そのattachmentの保存ディレクトリを基準に相対パス画像を解決する。ローカル入力ではMarkdown attachmentは作らず、uploadsの想定配置先を基準とし、既存画像attachmentを探索する
- 明示的な相対パスは、入力経路に応じたuploads内の基準ディレクトリ配下に限定し、`..`、絶対パス、symlinkによるディレクトリ外参照は解決しない
- 相対パス画像は、対応する実ファイルが存在し、かつ WordPress の Media Library attachment として登録済みである必要がある
- 管理画面で Markdown と補助画像を同時アップロードする場合、補助画像は Media Library へフラットに保存し、アップロード時にディレクトリ構造は保持しない
- WordPress の `Settings > Media` にある `Organize my uploads into month- and year-based folders` はオフ運用を推奨する
- ただし年月フォルダ運用がオンでも、uploads 配下に同 basename の画像 attachment が一意に存在する場合は、その画像をフォールバック解決の候補に含める
- 画像ファイル名は記事単位で衝突しにくい一意な命名を推奨する。同名ファイルが複数あると、意図しない画像を解決してしまうおそれがある
- 画像最適化プラグインが元画像を `avif` / `webp` などへ変換して元拡張子のファイルを削除する場合でも、同 basename の代替拡張子を探索して解決を試みる
- 代替拡張子の探索順は `元拡張子 -> avif -> webp -> jpg -> jpeg -> png -> gif` とする
- relative image 解決では、同一ディレクトリの実ファイル探索を優先し、見つからない場合に uploads 全体と Media Library を basename ベースでフォールバック探索する
- basename フォールバックで候補が複数ある場合は、Markdown attachment のディレクトリに最も近い候補を優先する。同順位なら拡張子優先順、その後にパス文字列順で決定する
- 解決後に本文へ保存する URL は `wp_get_attachment_url()` のフィルタ後 URL ではなく、uploads から組み立てた canonical URL を正本とする
- `featuredImage` も同じ解決ルールを使う。ただし絶対 URL は、Media Library の既存 attachment URL と一致する場合に通常解決し、FIFU が有効な場合は外部 URL のまま設定できる
- `featuredImage` が解決できない場合はエラーとする
- 本文画像が解決できない場合は警告とし、元の Markdown 記法を残す
- Dry Run では相対パス画像と `featuredImage` の解決結果を表示する
- 救済オプション有効時は、frontmatter 起因のエラーが出ても壊れたキーだけを無視し、正常な frontmatter の値は維持する
- YAML frontmatter の構文自体が壊れている場合は frontmatter 全体を無視し、`title` は最初の H1、`slug` はファイル名から補完する
- 救済オプションで部分救済または全体救済が発動した場合でも、投稿ステータスと日付は管理画面で選択されたオプションに従う
- 救済オプションが発動した場合は既存投稿更新を行わず、新規作成へ切り替える

### 8.6 Frontmatter 例
```yaml
---
title: "Moonlit Garden Notes｜夜の庭の観察記録"
slug: "moonlit-garden-notes"
postType: "post"
category:
  - "journal"
  - "garden"
tags:
  - "seasonal-notes"
  - "greenhouse"
  - "weekend"
excerpt: "週末に温室と庭を見回した内容をまとめた架空の記事です。"
status: "draft"
lang: "ja"
translations:
  en: "moonlit-garden-notes"
  fr: "notes-du-jardin-nocturne"
featuredImage: "./hero.jpg"
---
```

## カスタムフィールドとカスタムタクソノミー

- frontmatter の `meta` は `meta_key => value` の連想配列として受け付ける。値は文字列、整数、浮動小数点、真偽値、一次元の文字列配列に限る。文字列配列は単一meta値として保存する。
- meta key は `sanitize_key()` で正規化する。WordPressのprotected metaと `_marklane_*`、`_thumbnail_id` は既定で拒否し、特殊な環境では `marklane_allow_protected_meta_key` filter によるキー単位の明示許可を維持する。
- 保存時は `edit_post_meta` capability を投稿ID・キーごとに確認する。Dry Runと本実行は同じキー・値の検証を通るが、投稿IDを要する権限は実保存時に確認する。
- `taxonomies` は `taxonomy => string[]`。publicかつ `show_ui` が有効な既存タクソノミーのみ対象とし、タームの新規作成は `category` と `post_tag` のみ許可する。
- 一部のバッチ項目が失敗しても後続を続け、ファイル単位で成功・警告・失敗・変更なしを報告する。受信数が選択数に満たない場合は一部だけ保存しない。
- バッチ取り込み、カスタムフィールド、カスタムタクソノミーを提供する。

## 9. カテゴリとタグの運用ルール
- カテゴリ指定は `category` に一本化する
- タグ指定は `tags` に一本化する
- ターム解決は、まず slug 一致を試し、見つからない場合のみ名前の完全一致を試す
- `category` と `post_tag` は、指定タームが存在しない場合に限り slug と name に同じ値を使って新規作成できる
- `taxonomies` によるカスタムタクソノミー割り当ては、許可された既存タクソノミーを対象にする

## 10. カスタム投稿タイプ対応

### 10.1 基本方針
- 本プラグインは、既に存在する投稿タイプへのインポートを基本とする
- ただし `category` と `post_tag` のターム作成だけは例外として許可する
- 保存対象は WordPress に登録済みの public post type を既定で許可し、必要に応じてホワイトリストフィルターで制御する

### 10.2 ホワイトリスト
- 許可する投稿タイプは WordPress に登録済みの public post type を既定値とし、`attachment` はインポート先から除外する
- タクソノミーはWordPressで利用可能なものを対象とし、ホワイトリストで制御する
- 管理画面からホワイトリストは編集しない
- 実装ではフィルターフックを用意し、環境ごとの上書きを可能にする

### 10.3 保存ルール
- `postType` がホワイトリスト外、または WordPress 上に存在しない場合はエラー
- `meta` は許可されたキーと値型を検証して投稿メタに保存し、`taxonomies` は許可された既存タクソノミーへタームを割り当てる
- `category` または `post_tag` のタームが存在しない場合は、Dry Run では作成予定として表示し、本実行では新規作成してから割り当てる

## 11. Markdown パーサー仕様
- Markdown パーサーは `league/commonmark` を使用する
- YAML パーサーは `symfony/yaml` を使用する
- Composer 依存は `league/commonmark` と `symfony/yaml` を追加する
- Markdown 変換は `CommonMark Core + GFM` 拡張を有効にする
- 対応構文は見出し、段落、箇条書き、番号付きリスト、リンク、画像、コードブロック、水平線とする
- Markdown 内の生 HTML は入力として受け付けるが、保存前に WordPress 側のサニタイズを通す
- 管理画面で `Extended Markdown` を有効にした場合のみ、GitHub / Obsidian / GitLab 系の blockquote alert をフロント側で整形できる。追加アセットは callout を含むフロントページだけで読み込む
- `Extended Markdown` 有効時、Zenn / Docusaurus / Quarto 系の `:::` callout と Zenn `:::details` は保存前に GitHub alert 風の blockquote Markdown へ正規化する
- `:::details` はネイティブの `<details>/<summary>` 要素へ変換し、JavaScriptなしで折りたたみ表示できるようにする
- `Extended Markdown` は既定で無効とし、外部埋め込み記法や外部 URL の展開は行わない
- `Extended Markdown` の対応プロファイルは filter で絞り込めること
- 管理画面で `Math rendering` を有効にした場合のみ、`$$...$$` の display math をローカル同梱の Temml とブラウザ標準の MathML でフロント側表示できる。追加アセットは数式ブロックを含むフロントページだけで読み込み、inline math は通常文中の通貨表記との衝突を避けるため展開しない
- 相対パス画像は入力元ごとの基準ディレクトリと既存のフォールバック規則でMedia Libraryの画像attachmentを探し、見つかった場合はそのURLへ置換する
- 画像解決は `Marklane_Media_Resolver` が担当し、canonical URL の採用、最適化後拡張子フォールバック、uploads 全体の basename フォールバックを含む
- 変換後 HTML を `post_content` に保存し、通常本文の表示時レンダリングは行わない。ただし `Math rendering` 有効時の数式ブロックは、保存済みの軽いラッパーHTMLをフロント側で MathML 表示へ変換する
- 保存前の HTML は `wp_kses_post()` を通す
- 管理画面で `Mermaid` レンダリングを有効にした場合のみ、フロント側で `language-mermaid` コードブロックに対して Mermaid.js を読み込み、図として置換表示できる
- `Mermaid` レンダリングは保存済み HTML を書き換えず、本文中のコードブロックをフロント側だけで描画する
- `Mermaid` レンダリングは、プラグイン同梱の公式 Mermaid ESM runtime を利用し、必要な diagram chunk だけを遅延読み込みする。外部 CDN へ依存しない

## 12. インポート処理仕様

### 12.1 全体フロー
1. `.md` ファイルをアップロード、またはメディアライブラリから既存 Markdown attachment を選択する
2. frontmatter を抽出する
3. YAML をパースする
4. 本文 Markdown を抽出する
5. Markdown を HTML に変換する
6. 相対パス画像があれば、メディアライブラリ経由では元attachmentの場所、ローカル入力ではuploadsの想定配置先を基準にMedia Library画像へ解決する
7. `featuredImage` があれば同じ探索規則で解決する
8. HTML をサニタイズする
9. 保存対象の投稿タイプ、タクソノミー、タームを事前検証する
10. `category` と `post_tag` の不足タームがあれば、本実行時のみ新規作成する
11. 通常は `slug + post_type`、Polylang 連携時は `slug + post_type + lang` による既存投稿判定を行う
12. `source_hash` と import fingerprint を比較し、両方が前回値と一致する場合は保存をスキップする
13. Dry Run の場合はここで終了し、保存予定内容とログだけを返す
14. 本実行ではメディアライブラリから選択したMarkdownのみ既存attachmentを参照する。ローカル入力のMarkdownはattachmentを作成しない
15. 新規作成または更新を実行する
16. カテゴリ、タグ、タクソノミー、アイキャッチを保存する
17. `lang` があれば Polylang に投稿言語を設定し、`translations` で見つかった投稿を翻訳セットへ紐づける
18. source hash、import fingerprint、imported at を投稿メタへ保存する。メディアライブラリ経由の場合のみattachment IDを保存する
19. ログを表示する

### 12.2 更新判定
- 更新判定キーは、通常は `slug + post_type`、Polylang 連携時は `slug + post_type + lang` とする
- 同一キーの既存投稿が 1 件なら更新する
- 一致する投稿が 0 件なら新規作成する
- 一致する投稿が複数件ある場合は、対象を特定できないためエラーとする
- `translations` に含まれる他言語投稿が未作成でもエラーにはせず、警告ログのみ残す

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
- `featuredImage`: 解決できた場合は `_thumbnail_id`

### 12.5 失敗時の挙動
- 保存処理開始前に、可能な検証はすべて先に実施する
- 新規作成または更新が始まった後に一部保存で失敗した場合、そのリクエストは失敗として扱い、失敗箇所をログへ残す
- 既存投稿更新の完全ロールバックは対象外とする
- 新規投稿作成後に後続処理で失敗した場合は、可能な範囲で作成直後の投稿削除を試み、削除に失敗した場合もその事実をログへ残す
- 本実行中に Marklane が新規作成した `category` / `post_tag` タームは、失敗時に未使用であれば削除を試み、既に他の投稿で使用されている場合は保持する

## 13. 管理画面仕様
- メニューは `ツール > Marklane` とする
- 画面項目は、ドラッグドロップ兼OSファイル選択領域、独立したメディアライブラリ選択ボタン、投稿ステータス選択、既存 slug 更新の有無、`Dry Run` ボタン、`Import` ボタン、実行結果表示領域とする
- 投稿ステータス選択には `frontmatter の値を使う`, `draft`, `publish` を用意する
- `Ignore invalid frontmatter` オプションを用意し、有効時は frontmatter 起因のエラーで壊れたキーだけを warning として無視する。YAML 構文自体が壊れている場合は frontmatter 全体を無視して本文救済を行う
- Dry Run は実保存を行わず、作成予定または更新予定、タイトル、slug、投稿タイプ、カテゴリ、タクソノミー、タグ、エラー、警告を表示する
- 相対パス画像や `featuredImage` を解決した場合は、Dry Run で解決結果も表示する
- `lang` がある場合は、Dry Run で対象言語と翻訳候補ごとの既存投稿有無を表示する
- Dry Run の直後は、直前に読み込んだ Markdown を同じ画面内で再利用できるようにする
- 実行結果は WordPress 標準 notice スタイルを使いつつ、プラグイン画面内の結果領域に表示する
- 既存 slug 更新を無効にした状態で既存投稿が見つかった場合は、上書きせずエラーを返す

## 14. エラー・警告仕様
### 14.1 エラー条件
- 次の条件は、`Ignore invalid frontmatter` が無効な場合、または救済対象外の失敗に当たる場合にエラーとする
- `.md` ファイルでない
- UTF-8 として読めない
- YAML 構文が不正
- 補完後の `title` または `slug` が空
- `category` が配列または文字列でない
- `tags` が配列でない
- `status` が不正
- `date` が妥当な日時でない
- Markdown 本文が空
- 指定された `postType` が存在しない
- ホワイトリスト外の `postType`
- `slug + post_type` で複数投稿が見つかる
- `translations` があるのに `lang` がない
- `lang` または `translations` があるのに Polylang が使えない
- 指定された Polylang の言語が存在しない
- 指定されたタクソノミーまたはタームが存在しない
- `featuredImage` が解決できない
- 投稿保存失敗

### 14.2 警告条件
- 許可されていないタクソノミー
- 相対パス画像を解決できなかった
- 救済オプション有効時に、壊れた frontmatter キーを無視して継続した
- `source_hash` と import fingerprint が前回と同一で、保存をスキップした
- `category` または `post_tag` のタームを新規作成した
- `translations` に指定された他言語投稿がまだ存在しない

## 15. セキュリティ仕様
- 管理画面の実行は nonce 検証を必須とする
- 実行権限は `edit_others_posts` と `upload_files` を両方持つユーザーに限定する
- 新規投稿では対象投稿タイプの `edit_posts`、既存投稿では対象投稿の `edit_post` を検証し、`publish` 保存時は対象投稿タイプの `publish_posts` も検証する
- ターム割り当てでは対象 taxonomy の `assign_terms`、ターム新規作成では `manage_terms` を検証する
- 選択された Markdown と補助画像 attachment は、ファイルパスを読む前に対象 attachment の `read_post` を検証する
- アップロードは WordPress 標準 API を利用する
- HTML は `wp_kses_post()` でサニタイズする
- 許可されていない投稿タイプとタクソノミーは保存しない
- エラーログには機密情報やファイル本文をそのまま出力しない
- repository、ソースコード、ログには秘密情報を含めない

## 16. 非機能要件
- 保守しやすい責務分離になっていること
- バリデーション失敗時の挙動が明示されていること
- ローカル開発と CI で同じ依存解決結果を再現できること
- 重要ロジックに対する自動テスト方針があること
- 外部通信や権限追加の有無を説明できること

## 17. テスト方針
- `Marklane_Frontmatter_Parser` では frontmatter 抽出、UTF-8 検証、YAML エラーを単体テストする
- `Marklane_Validator` では補完後の必須値、ホワイトリスト、taxonomy 競合ルール、status 制約、`meta` の警告付き無視を単体テストする
- `Marklane_Post_Mapper` では frontmatter から WordPress 保存データへの変換を単体テストする
- `Marklane_Media_Resolver` では相対画像、`featuredImage`、canonical URL、basename フォールバック、代替拡張子フォールバックを単体寄りの統合テストで検証する
- `Marklane_Importer` では `slug + post_type` および `slug + post_type + lang` による新規作成、更新、重複検出、Dry Run、Polylang 連携を統合テストする
- 管理画面は nonce、権限チェック、保存結果表示を手動確認または WordPress 統合テストで検証する

## 18. 受け入れ条件
- `.md` ファイルをアップロードして投稿作成できる
- 同一 `slug + post_type` の既存投稿を更新できる
- Polylang 利用時に `lang` / `translations` から翻訳投稿を紐づけできる
- Markdown が HTML として正常表示される
- frontmatter の `title`, `slug`, `excerpt`, `status`, `tags` が反映される
- `category` に指定した値が WordPress の `category` taxonomy へ反映される
- 既存 `postType` に値を保存できる
- source hash、import fingerprintが投稿に紐付く。元 `.md` のattachment IDはメディアライブラリから選択した場合だけ保持する
- Dry Run で内容確認できる
- エラー時に原因が分かる
- テスト方針と対象外の範囲が文書化されている
