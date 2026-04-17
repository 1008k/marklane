# Markdown Upload Importer

![Banner](assets/banner.png)

<div align="center">

[English](README.md) | [日本語](README-ja.md)

[![WordPress 5.6+](https://img.shields.io/badge/WordPress-5.6%2B-blue.svg)](https://wordpress.org/)
[![PHP 8.0+](https://img.shields.io/badge/PHP-8.0%2B-purple.svg)](https://www.php.net/)
[![License: GPL-2.0-or-later](https://img.shields.io/badge/License-GPL--2.0--or--later-green.svg)](https://www.gnu.org/licenses/gpl-2.0.html)

</div>

「文章はMarkdownで心地よく書きたい、でもWordPressへの投稿作業は省きたい」——そんな編集担当者のためのインポーターです。
手元の原稿と画像をそのままアップロードするだけで、面倒なコピペや画像設定の手間を最小限に抑えられます。

---

## 主な特徴

- **Markdownをそのまま投稿へ**: ファイルをアップロードするだけで、既存の投稿タイプに変換して取り込めます。
- **既存投稿のスマートな更新**: `slug`をもとに既存投稿を特定。修正後の再インポートでも重複せず、内容を上書き更新できます。
- **Dry Runによる事前検証**: カテゴリ割当や画像解決の結果を事前にプレビュー可能。実行前に実際の設定内容を検証できます。
- **相対パス画像の解決**: 本文中の相対パス画像をメディアライブラリから自動探索。`avif`や`webp`への変換も考慮してリンクを解決します。
- **Polylang連携**: `lang`や`translations`の指定により、多言語サイトの翻訳紐づけも自動化します。

---

## プレビュー

![Admin Mockup](assets/admin-mockup.png)

---

## 使いかた

1.  **原稿作成**: お手元のエディタでYAML frontmatter付きのMarkdownを作成します。frontmatter を省略した場合でも、ファイル名と最初の H1 から下書き投稿を作成できます。
2.  **アップロード**: `ツール > Markdown Upload Importer`を開き、ファイルをアップロード（またはメディアライブラリから選択）します。
3.  **Dry Run**: まずはDry Runを実行し、画像解決やタクソノミーの設定に問題がないか確認します。
4.  **保存**: 結果が問題なければ、`Import` を実行して投稿を作成または更新します。

`Ignore invalid frontmatter` を有効にすると、壊れている frontmatter のキーだけを無視して、正常な値はそのまま使います。YAML ブロック全体が壊れている場合は、ファイル名と最初の H1 を使って、選択中の投稿ステータスと日付オプションを維持したまま取り込みます。

### Frontmatter設定例

```yaml
---
title: "夜の庭の観察記録"          # 投稿タイトル
slug: "moonlit-garden-notes"      # 投稿スラッグ（更新判定のキー）
postType: "post"                  # 投稿タイプ（post/page/任意）
excerpt: "温室と庭の深夜記録。"   # 投稿の抜粋
status: "publish"                 # 公開ステータス (publish/draft)
date: "2026-04-06T23:00:00+09:00" # 投稿日時 (ISO 8601等)
category: ["園芸", "日記"]        # カテゴリ（新規作成にも対応）
tags: ["週末", "趣味"]            # タグ（新規作成にも対応）
taxonomies:
  location: ["東京", "自宅"]      # カスタムタクソノミー (タクソノミー名: [ターム])
featuredImage: "./hero.jpg"       # アイキャッチ画像（相対パスまたはURL）
lang: "ja"                        # Polylang 言語コード
translations:
  en: "moonlit-garden-notes-en"   # Polylang 他言語版記事の紐づけ (言語: スラッグ)
---
```

---

## 開発者向け

リポジトリ運用ルールと参照順は `docs/policy-index.yaml` を起点に確認してください。
実装判断は `docs/rules-coding.md`、文書表記は `docs/rules-writing.md`、開発コマンドは `CONTRIBUTING.md` を参照します。

---

## Frontmatter仕様詳細

| キー | 必須 | 説明 | 備考 |
| :--- | :---: | :--- | :--- |
| `title` | ✅ | 投稿のタイトル | `post_title` |
| `slug` | ✅ | 投稿のスラッグ | 更新判定の主キーになります。 |
| `postType` | | 投稿タイプ | デフォルトは `post` です。 |
| `status` | | 公開ステータス | `draft` または `publish`（デフォルト: `draft`） |
| `category` | | カテゴリ | 配列で指定。存在しない場合は新規作成します。 |
| `tags` | | タグ | 配列で指定。存在しない場合は新規作成します。 |
| `taxonomies` | | カスタムタクソノミー | `タクソノミー名: [ターム]` の形式で指定。 |
| `featuredImage` | | アイキャッチ画像 | 相対パス、Media Library の URL、または FIFU 有効時の外部 URL。 |
| `excerpt` | | 抜粋 | `post_excerpt` |
| `date` | | 投稿日時 | ISO 8601等。`post_date` に反映されます。 |
| `lang` | | Polylang 言語コード | 例: `ja` |
| `translations` | | Polylang 翻訳紐づけ | `言語コード: スラッグ` の形式で指定。 |

---

## よくある質問

**Q: 既存投稿を更新する際、以前の画像はどうなりますか？**  
A: 本文内の画像パスが解決され、メディアライブラリの既存画像に正しく紐づきます。以前にアップロードされた画像が重複して作成されることはありません。

**Q: `featuredImage` に外部 URL は使えますか？**  
A: [FIFU](https://wordpress.org/plugins/featured-image-from-url/) が有効なら使えます。FIFU が無効な場合、`featuredImage` は既存の Media Library attachment に解決できる必要があります。

**Q: YAML frontmatter が壊れていても取り込めますか？**  
A: はい。`Ignore invalid frontmatter` を有効にすると、可能な場合は壊れたキーだけを無視して正常な frontmatter を使います。YAML ブロック全体が壊れている場合は、タイトルを最初の H1、slug をファイル名から補完し、選択中の投稿ステータスと日付オプションを維持したまま取り込みます。

**Q: frontmatter がない Markdown でも取り込めますか？**  
A: はい。frontmatter がない場合でも、最初の H1 をタイトルに使い、スラッグはファイル名から補完して `draft` として取り込めます。

**Q: 画像の解決（本文内のパス置換）がうまくいきません。**  
A: 本プラグインは、**インポート対象のMarkdownファイルと同じディレクトリ**にある画像を探索します。原稿と画像を同じタイミングでアップロードし、かつ同一階層に配置されているか確認してください。

**Q: `markdown.md` と `images/` フォルダを一緒にアップロードして、`images/foo.jpg` のような相対パスも維持できますか？**  
A: ドラッグアンドドロップ経由では維持されません。同時アップロードした補助画像は Media Library 上でフラットなファイルとして扱われるため、フォルダ構造は再現されません。相対パスは、Markdown と画像が同じディレクトリに配置される運用か、既に uploads 側に目的の構造がある場合に向いています。

**Q: カスタムフィールド（ACF等）には対応していますか？**  
A: 現在のバージョンでは標準投稿項目とタクソノミーに特化しており、カスタムフィールドの保存には対応していません。

**Q: Pro版で `lang=ja` のようなカスタムフィールドはどう書きますか？**  
A: Pro版では frontmatter の `meta` を使います。たとえば `meta: { lang: "ja" }` の形式です。現在の Pro では、`sanitize_key()` で正規化できる meta key を自由に使えます。値の型は `string`, `int`, `float`, `bool`, `string[]` に制限しています。

**Q: 下書き状態のまま、内容だけを繰り返し更新することは可能ですか？**  
A: はい、YAML frontmatterの `status` を `draft` に設定したまま、`slug` をキーにして内容のみを繰り返しインポートして更新いただけます。

---

## 運用上のご注意

より確実に動作させるために、以下の運用を推奨しています。

*   **一意なファイル名**: 画像やMarkdownファイルには、重複を避けるために一意な（basenameが被らない）ファイル名を使ってください。
*   **Media Libraryの設定**: 安定した相対画像解決のため、WordPressの `設定 > メディア` > `アップロードしたファイルを年月ベースのフォルダーに整理する` を **オフ** にして運用することを強く推奨します。これにより、インポート対象のMarkdownと参照画像が同じディレクトリに配置されるようになります。
*   **フォルダ構造は保持しない**: Markdown と補助画像の同時ドラッグは利便性機能ですが、アップロード時に `images/foo.jpg` のようなネストしたフォルダ構造は再現しません。

---

## 動作環境

*   **WordPress**: 5.6 以上
*   **PHP**: 8.0 以上

---

## ライセンス

[GPL-2.0-or-later](LICENSE)。詳細は [LICENSE](LICENSE) を参照してください。
