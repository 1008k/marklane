# Marklane

![Marklane バナー：WordPress向けMarkdown一括インポートプラグイン](assets/banner.png)

<div align="center">

[English](README.md) | [日本語](README-ja.md)

[![WordPress 6.4+](https://img.shields.io/badge/WordPress-6.4%2B-blue.svg)](https://wordpress.org/)
[![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-purple.svg)](https://www.php.net/)
[![License: GPL-2.0-or-later](https://img.shields.io/badge/License-GPL--2.0--or--later-green.svg)](https://www.gnu.org/licenses/gpl-2.0.html)

</div>

**複数のMarkdownを、投稿設定ごとWordPressへ。**

`Marklane`は、Markdownの記事を投稿設定ごとWordPressへ取り込めるプラグインです。保存前の事前確認と変更なし投稿のスキップに対応し、本文は独自ショートコードを使わない標準HTMLで保存します。設定やプラグインを無効化しても本文の内容は失われませんが、図表や数式などの表示形式は変わる場合があります。

YAML frontmatterで、タイトル・公開状態・カテゴリ・画像に加え、**カスタムフィールドや既存のカスタムタクソノミー**も指定できます。Markdownの作成方法や保管場所を問わず、WordPressへの転記や設定作業を減らせます。

公式サイト: <https://happas.jp/marklane/>

---

## 基本機能

- **一括取り込み**: 複数のMarkdownをまとめて取り込み、ファイルごとの成功・警告・失敗を確認できます。単体の取り込みにも対応します。
- **frontmatterで投稿設定**: タイトル、slug、投稿タイプ、公開状態、日付、カテゴリ、タグ、アイキャッチ、対応するカスタムフィールド、既存のカスタムタクソノミーを反映できます。
- **事前確認**: 保存前に投稿の作成・更新予定、分類、使用する画像、警告、エラーを確認できます。
- **既存投稿の更新**: slugなどから対象投稿を照合し、再取り込みで更新できます。
- **画像の紐づけ**: 本文の相対パス画像やアイキャッチ画像をメディアライブラリの画像に紐づけられます。
- **多言語対応**: 投稿言語の指定と翻訳投稿の紐づけに対応します（Polylang連携）。

### 任意の拡張機能

- **Mermaidの図表表示**: 設定を有効にすると、` ```mermaid ` コードブロックを含むフロントページで図として表示できます。
- **拡張Markdown**: 設定を有効にすると、GitHub alertsやZenn messageのようなcallout記法を整えて表示できます。
- **数式表示**: 設定を有効にすると、`$$...$$` の数式ブロックを含むフロントページで数式として表示できます。
- **リンクカード**: 設定を有効にすると、単独行のURLやMarkdownリンクをタイトル・説明・任意のサムネイルを含むカードに変換できます（既定では無効）。
- **軽量なフロント読み込み**: 拡張Markdown、Mermaid、数式、リンクカードの追加アセットは、対応する本文を含むページでだけ読み込みます。

## プラグイン連携

以下のプラグインは必須ではありません。有効にしている場合に連携機能を利用できます。

- **[Polylang](https://wordpress.org/plugins/polylang/)**: `lang`で投稿言語を指定し、`translations`で翻訳投稿を紐づけます。Polylangの管理対象の投稿タイプでは、既存投稿の照合にも言語を使います。
- **[Featured Image from URL（FIFU）](https://wordpress.org/plugins/featured-image-from-url/)**: `featuredImage`に外部URLを指定してアイキャッチ画像に設定できます。

カスタムフィールド（`meta`）と既存のカスタムタクソノミー（`taxonomies`）にはWordPress標準のAPIを使います。ACFやPods専用の連携ではなく、フィールドの保存形式や権限によって対応範囲が異なります。

---

## プレビュー

![Marklaneの管理画面：ドロップゾーン、投稿設定、事前確認・取り込みボタン](assets/admin-mockup.png)

---

## インストール

- **WordPress管理画面から**: `プラグイン > 新規プラグインを追加` で `Marklane` を検索し、インストール・有効化します。
- **ZIPを手動アップロード**: [GitHub Releases](https://github.com/1008k/marklane/releases) から最新の配布ZIPをダウンロードし、`プラグイン > 新規プラグインを追加 > プラグインのアップロード` から有効化します。

---

## 使いかた

1. **原稿作成**: YAML frontmatter付きのMarkdownを用意します。frontmatterは省略できます。
2. **ファイル選択**: `ツール > Marklane`を開き、Markdownと関連画像をドラッグ＆ドロップするか、「ファイルを選択」を押します。WordPressに原稿を保存・再利用する場合は「メディアライブラリから選択」を使います。
3. **投稿設定**: 投稿ステータスと投稿日を選びます。既存投稿を更新する場合は、詳細設定で「既存投稿の更新を許可」を有効にします。
4. **事前確認**: 作成・更新予定、使用する画像、分類、警告やエラーを確認します。
5. **取り込み**: 問題がなければ「取り込む」を押します。

Markdownの取り込みは既定で1回最大50件（1件5 MiBまで）です。ローカルからアップロードする場合は、Markdownと関連画像の合計にPHPの`max_file_uploads`による上限も適用されます。この上限はファイル選択欄に表示します。

投稿日は次の3つから選べます。

| 選択肢 | 新規投稿 | 既存投稿の更新 |
| --- | --- | --- |
| frontmatterに従う | frontmatterの`date`（指定時） | frontmatterの`date`（指定時） |
| 現在日時 | 取り込み時の日時 | 取り込み時の日時 |
| 現在日時（更新時は維持） | 取り込み時の日時 | 既存の投稿日 |

「frontmatterに従う」で`date`を省略した場合はWordPressの標準動作に従います。最終更新日はWordPressが別に管理します。

「frontmatterのエラーを無視」を有効にすると、壊れているfrontmatterのキーだけを無視して、正常な値はそのまま使います。YAMLブロック全体が壊れている場合は、タイトルを最初のH1（なければ拡張子を除いたファイル名）、slugをファイル名から補完し、選択中の投稿ステータスと日付オプションを維持したまま取り込みます。

> **元Markdownの保存について:** ドロップゾーンへのドラッグ＆ドロップまたはローカルファイル選択で取り込んだ `.md` は、メディアライブラリへ保存しません。再取り込みする場合は元ファイルを手元で保管してください。WordPress側に元原稿を残したい場合は、**「メディアライブラリから選択」**から明示的にアップロード・選択します。保存済み `.md` の公開範囲は投稿の下書き状態とは連動せず、サイトのuploads・CDN等のアクセス制御に依存します。

### Frontmatter設定例

```yaml
---
title: "夜の庭の観察記録"          # 投稿タイトル
slug: "moonlit-garden-notes"      # 投稿スラッグ（更新判定のキー）
postType: "post"                  # 投稿タイプ（post/page/任意）
excerpt: "温室と庭の深夜記録。"   # 投稿の抜粋
status: "publish"                 # 投稿ステータス (publish/draft)
date: "2026-04-06T23:00:00+09:00" # 投稿日時 (ISO 8601等)
category: ["園芸", "日記"]        # カテゴリ（新規作成にも対応）
tags: ["週末", "趣味"]            # タグ（新規作成にも対応）
featuredImage: "./hero.jpg"       # アイキャッチ画像（相対パスまたはURL）
lang: "ja"                        # Polylang言語コード
translations:
  en: "moonlit-garden-notes-en"   # Polylang他言語版記事の紐づけ (言語: スラッグ)
---
```

## Frontmatter仕様詳細

| キー | 説明 | 未指定時の動作 | 備考 |
| :--- | :--- | :--- | :--- |
| `title` | 投稿のタイトル | 最初のH1、なければファイル名 | `post_title`に反映します。 |
| `slug` | 投稿のスラッグ | ファイル名から補完 | 更新判定の主キーになります。 |
| `postType` | 投稿タイプ | `post` | 登録済みのpublicな投稿タイプは既定で許可されますが、attachmentは除外されます。 |
| `status` | 投稿ステータス | `draft` | `draft` または `publish`。 |
| `category` | カテゴリ | 更新時は変更しない | 配列で指定。存在しない場合は新規作成します。 |
| `tags` | タグ | 指定なし | 配列で指定。存在しない場合は新規作成します。 |
| `featuredImage` | アイキャッチ画像 | 指定なし | 相対パス、メディアライブラリのURL、またはFIFU有効時の外部URL。 |
| `excerpt` | 抜粋 | 空文字 | `post_excerpt` |
| `date` | 投稿日時 | 指定なし | ISO 8601等。`post_date` に反映されます。 |
| `lang` | Polylang言語コード | 指定なし | 例: `ja` |
| `translations` | Polylang翻訳紐づけ | 指定なし | `言語コード: スラッグ`の形式で指定。 |
| `meta` | カスタムフィールド | 指定なし | スカラー値または文字列配列の連想配列。保護キーは既定で拒否されます。 |
| `taxonomies` | カスタムタクソノミー | 指定なし | `taxonomy: [term, ...]`の形式で指定。既存のpublicかつ`show_ui`有効なもののみ対象（`category`・`post_tag`は専用キーを使用）。 |

サイトごとの投稿タイプ、タクソノミー、メタキーの許可範囲は`marklane_whitelist`フィルターで調整できます。

---

## よくある質問

**Q: 下書き状態のまま、内容だけを繰り返し更新することは可能ですか？**  
A: はい。「既存投稿の更新を許可」を有効にし、投稿ステータスを「下書き」にするか、frontmatterの`status`に`draft`を指定して「frontmatterに従う」を選びます。同じ投稿を繰り返し更新できます。

**Q: YAML frontmatterが壊れていても取り込めますか？**

A: はい。「frontmatterのエラーを無視」を有効にすると、可能な場合は壊れたキーだけを無視して正常なfrontmatterを使います。YAMLブロック全体が壊れている場合は、タイトルを最初のH1（なければ拡張子を除いたファイル名）、slugをファイル名から補完し、選択中の投稿ステータスと日付オプションを維持したまま取り込みます。

**Q: frontmatterがないMarkdownでも取り込めますか？**

A: はい。frontmatterがない場合でも、最初のH1（なければ拡張子を除いたファイル名）をタイトルに使い、スラッグはファイル名から補完して`draft`として取り込めます。

**Q: 既存投稿を更新する際、以前の画像はどうなりますか？**  
A: 本文中の相対画像パスは、対応する既存のメディアライブラリ画像を探して解決します。画像の照合結果によっては解決できない場合もあります。

**Q: `featuredImage`に外部URLは使えますか？**

A: [FIFU](https://wordpress.org/plugins/featured-image-from-url/)が有効なら使えます。FIFUが無効な場合、`featuredImage`は既存のメディアライブラリの添付ファイルに解決できる必要があります。

**Q: 画像の解決（本文内のパス置換）がうまくいきません。**  
A: メディアライブラリから選んだMarkdownは保存先ディレクトリ、ローカルから選んだMarkdownはWordPressのuploads内の想定配置先を基準に探索します。見つからない場合はuploadsやメディアライブラリのファイル名でも照合します。

**Q: `markdown.md` と `images/` フォルダを一緒にアップロードして、`images/foo.jpg` のような相対パスも維持できますか？**  
A: ドラッグ＆ドロップ経由では維持されません。同時アップロードした補助画像はメディアライブラリ上でフラットなファイルとして扱われるため、フォルダ構造は再現されません。ローカル入力ではMarkdown自体は保存されないため、画像はWordPressのuploadsに存在するものから解決します。メディアライブラリ経由の場合は、保存済みMarkdownと画像を同じディレクトリに置くと予測しやすくなります。

**Q: Mermaidの図は表示できますか？**

A: はい、任意で対応できます。`ツール > Marklane` でMermaidの図表表示を有効にすると、`language-mermaid` コードブロックを含むフロントページだけで図のレンダラーを読み込みます。投稿内容自体は通常のコードブロックのまま保存されるので、無効化するとそのままコードブロック表示へ戻せます。

**Q: GitHub alertsやZenn風のcalloutは表示できますか？**

A: はい、任意で対応できます。`ツール > Marklane` で拡張Markdownを有効にすると、GitHub / Obsidian / GitLab 系のblockquote alertsをフロント側で整えて表示します。Zenn / Docusaurus / Quarto 系の `:::` calloutは、取り込み時にGitHub alert風のblockquoteへ正規化してから表示を整えます。tweetやvideoなどの外部埋め込み記法は展開しません。リンクカードは別の設定です。

**Q: リンクカードに対応していますか？**

A: サイト管理者が `ツール > Marklane` でリンクカードを有効化すると、前後を空行で区切った単独行のHTTP(S) URLまたはプレーンテキストのラベルを持つMarkdownリンクを、タイトル・説明・ドメイン・任意のサムネイル付きのカードに変換します（既定では無効）。リンクテキストがリンク先URLそのものの場合はOGPタイトルを使い、それ以外はリンクテキストを優先します。文中・リスト・引用・画像や装飾付きラベルのリンクはそのままです。事前確認・取り込み時にリンク先にアクセスし、タイトル・説明・画像URLをキャッシュします。既存投稿はサイト管理者が投稿一覧から一括操作「リンクカード情報を取得」を実行すると適用できます。取得済みの情報は再利用し、未取得分は一括操作を再実行して取得できます。本文にはカード固有の属性を保存せず通常リンクのままにし、メタデータは投稿メタに保持してフロントのJSでカードを組み立てます。閲覧時に追加のメタデータ取得は行いません。設定を無効にすると再取り込みなしで通常リンクに戻り、有効にすると保存済みの情報から再びカードを表示します。JSやプラグインを停止しても通常リンクのままです。メタデータを取得できない場合、新規URLは通常リンクのままとし、同じURLの保存済みカードは維持します。新規取得には、検証済みの公開IPv4に接続先を固定できるcURL環境が必要です。公開HTTPSのサムネイルは閲覧者のブラウザが遅延読み込みし、標準のフロント表示ではリファラーを送信しません。画像の読み込みに失敗した場合は画像だけを取り除きます。サーバー側での画像取得・メディア保存は行いません。画像配信元には閲覧者のIPアドレスが伝わり、画像の容量・配信可否は配信元に依存します。未キャッシュURLの取得は、取り込みと一括操作それぞれ1リクエストにつき最大5件までです。設定を無効にして再取り込みすると、対象投稿のカード用投稿メタも削除します。

**Q: 数式は表示できますか？**

A: はい、任意で対応できます。`ツール > Marklane` で数式表示を有効にすると、`$$...$$` の数式ブロックを含むフロントページだけで数式として表示します。インライン数式は展開しません。内部的には、Marklane同梱のローカルレンダラーでブラウザ標準のMathMLへ変換します。

**Q: テーマ側でこれらのスタイルを上書きできますか？**

A: はい。拡張Markdownのcallout、Mermaidの図表表示、数式、リンクカードは通常のHTMLとCSSクラスで出力されるため、テーマ側のCSSで上書きできます。Marklaneは `marklane-callout`, `marklane-mermaid`, `marklane-math`, `marklane-link-card` などのクラスを出力します。テーマのCSSがMarklaneのCSSより後に読み込まれる場合は同じセレクタで上書きできます。そうでない場合は `.entry-content .marklane-callout` のように少し具体度を上げてください。

## 画像運用のご注意

より確実に動作させるために、以下の運用を推奨しています。

*   **一意なファイル名**: 画像やMarkdownファイルには、重複を避けるために一意な（basenameが被らない）ファイル名を使ってください。
*   **メディアライブラリの設定**: 相対画像をより予測しやすく解決するため、WordPressの `設定 > メディア` > `アップロードしたファイルを年月ベースのフォルダーに整理する` は **オフ** を推奨します。オンのままでも、uploads全体とメディアライブラリのbasename一致によるフォールバック探索を利用できます。
*   **フォルダ構造は保持しない**: Markdownと補助画像の同時ドラッグは利便性機能ですが、アップロード時に `images/foo.jpg` のようなネストしたフォルダ構造は再現しません。

---

## 高度なカスタマイズ

以下は必要な場合だけ使う任意設定です。互換性調整やテーマ側の見た目調整を行う場合に参照してください。

### Markdown互換フィルター

Marklaneは既定では `league/commonmark` による標準的なCommonMark挙動を使います。必要な場合は、テーマの `functions.php` などでMarkdown互換前処理を有効化できます。

```php
add_filter('marklane_enable_markdown_compatibility_preprocessing', '__return_true');
```

対象パターンを調整したい場合は、`marklane_markdown_compatibility_strong_boundary_pattern` フィルターで正規表現を差し替えられます。たとえば、日本語のカギ括弧だけに絞る場合は次のように指定します。

```php
add_filter('marklane_enable_markdown_compatibility_preprocessing', '__return_true');
add_filter(
    'marklane_markdown_compatibility_strong_boundary_pattern',
    static function (): string {
        return '/(?<!\*)\*\*((?=\S)(?:(?!\*\*)[^\n])*?[」』])\*\*(?=[\p{L}\p{N}])/u';
    }
);
```

### Mermaidの図表表示

`ツール > Marklane` でMermaidの図表表示を有効にすると、次のようなMermaidコードブロックを含むフロントページでだけMermaid.jsを読み込みます。

````md
```mermaid
graph TD
  A[Markdown原稿] --> B[Marklane Import]
  B --> C[公開済み投稿]
```
````

Mermaidのレンダラーは、Mermaidコードブロックを含むフロントページでだけ読み込みます。ローカル同梱した公式Mermaid ESM runtimeを利用し、必要なdiagram chunkだけを遅延読み込みします。

### 拡張Markdown

`ツール > Marklane` で拡張Markdownを有効にすると、次のようなcallout記法をフロント側で整えて表示できます。Zenn風の `:::` ブロックは、取り込み時にGitHub alert風のblockquoteへ正規化されるため、後から設定を無効にしても投稿本文は読みやすいblockquoteとして残ります。

```md
> [!NOTE]
> GitHub風の注記です。

:::message alert
Zenn風の警告メッセージです。
:::

:::details 詳細
折りたたみ対象の本文です。
:::

```

`:::details` はブラウザ標準の折りたたみ可能な `<details>` 要素として表示します。JavaScriptは不要で、読者が開くまで閉じた状態になります。

高度なサイトでは、対応プロファイルをfilterで絞れます。

```php
add_filter(
    'marklane_extended_markdown_profiles',
    static function (): array {
        return array('colon_callouts');
    }
);
```

これらの見た目はテーマ側のCSSで上書きできます。calloutの種類ごとに1つの色変数を用意し、タイトルと先頭側の枠線に使います。背景は同じ色を薄く混ぜ、文字と余白をコンパクトにして角をわずかに丸めています。Marklaneは次のような通常のCSSクラスを出力します。

| クラス | 用途 |
| --- | --- |
| `marklane-callout` | Callout全体 |
| `marklane-callout__title` | 明示的に指定したcalloutタイトル |
| `marklane-callout-note` | Noteのcallout |
| `marklane-callout-tip` | Tipのcallout |
| `marklane-callout-info` | Infoのcallout |
| `marklane-callout-important` | Importantのcallout |
| `marklane-callout-warning` | Warningのcallout |
| `marklane-callout-caution` | Cautionのcallout |
| `marklane-callout-danger` | Dangerのcallout |
| `marklane-details` | 折りたたみブロック |
| `marklane-details__summary` | 折りたたみの見出し |
| `marklane-details__content` | 折りたたみの本文 |
| `marklane-mermaid` | Mermaid図のコンテナ |
| `marklane-math` | ブロック数式のコンテナ |
| `marklane-link-card` | リンクカード全体 |

テーマのCSSがMarklaneのCSSより後に読み込まれる場合は同じセレクタで上書きできます。そうでない場合は、少し具体度を上げてください。

```css
:root {
  --marklane-callout-color-note: #3157b7;
  --marklane-callout-color-warning: #9a6700;
}

.entry-content .marklane-math {
  margin-block: 1.5em;
}

.entry-content .marklane-callout {
  border-radius: 0;
}
```

変数名の `note` または `warning` を `tip`, `info`, `important`, `caution`, `danger` に置き換えると、それぞれの種類を変更できます。

### 数式表示

`ツール > Marklane` で数式表示を有効にすると、次のような数式ブロックを含むフロントページでだけ数式として表示します。

```md
$$
\text{円換算支払額} = \text{決済外貨額} \times \text{基準為替レート}
$$
```

通常文中の通貨表記と衝突しやすいため、インライン数式は展開しません。

内部的には、Marklane同梱のローカルレンダラーでブラウザ標準のMathMLへ変換します。

### リンクカード

サイト管理者が `ツール > Marklane` で**リンクカード**を有効にすると、前後を空行で区切った単独行のHTTP(S) URLやプレーンテキストのラベルを持つMarkdownリンクをリンクカードとして表示できます。

```md
https://example.com/article

[記事タイトル](https://example.com/article)
```

リンク先URLそのものではないリンクテキストはカードタイトルに使います。プレーンテキストのラベルを持つ参照リンクにも対応します。

通常のリンクへ戻したい場合は、設定を無効化するだけで構いません。既存投稿への適用は設定を有効にして投稿一覧の一括操作「リンクカード情報を取得」を実行します。見た目は `.marklane-link-card` クラスで調整できます。

---

## 開発者向け

### 投稿検索の診断ログ

通常の取り込み結果には投稿検索の診断情報を表示しません。調査時だけ、WordPressのデバッグを有効にしてMarklaneのログ出力を許可できます。

```php
// wp-config.php（WordPress読み込み前）
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
define('WP_DEBUG_DISPLAY', false);
```

```php
// サイト専用プラグインまたはmu-pluginに追加
add_filter('marklane_debug_logging', '__return_true');
```

標準設定では`wp-content/debug.log`で確認できます。取り込み1回につき診断ログを1回だけ出力し、スラッグ、投稿タイプ、言語、照合した投稿ID、候補IDを記録します。記事本文やタイトルは記録しません。ログをWebから直接閲覧できないように保護し、調査後はデバッグ設定を元に戻してください。

リポジトリ運用ルールと参照順は `docs/policy-index.yaml` を起点に確認してください。
実装判断は `docs/rules-coding.md`、開発コマンドは `CONTRIBUTING.md` を参照し、共有の文書表記基準は `AGENTS.md` の解決順で参照します。

---

## 動作環境

*   **WordPress**: 6.4以上
*   **PHP**: 8.2以上

---

## 開発を支援

Marklaneは無料で利用できます。継続的な開発を応援いただける場合は、[GitHub Sponsors](https://github.com/sponsors/1008k) から支援できます。支援は任意で、利用できる機能には影響しません。

---

## ライセンス

[GPL-2.0-or-later](LICENSE)。詳細は [LICENSE](LICENSE) を参照してください。
