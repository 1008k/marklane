# Markdown Upload Importer

英語版: [README.md](README.md)
紹介ページ: [日本語](https://happas.jp/markdown-upload-importer/) | [English](https://happas.jp/en/markdown-upload-importer/)

Markdown Upload Importerは、MarkdownファイルをWordPressにアップロードし、投稿として取り込めるWordPressプラグインです。

YAML frontmatter付きMarkdownのインポートに対応しており、WordPress管理画面からDry Run、既存投稿更新、カテゴリ・タグ連携、相対画像解決、Polylang連携を扱えます。

## このプラグインは？

「原稿はローカルで書きたいが、公開はWordPressで行いたい」という動機から開発しました。

Markdownファイル自体をWordPressへアップロードでき、YAML frontmatterを使って投稿情報をまとめて反映できます。さらに、既存投稿の更新、Dry Runによる事前確認、メディアライブラリ上のMarkdown attachment再利用にも対応しており、Markdown原稿からWordPress公開までの流れを扱いやすくします。

## 主な機能

- Markdownファイルのアップロードと投稿への取り込み
- 既存投稿の更新に対応した再インポート運用
- Dry Runによる保存前の確認
- Polylangを使った多言語向け記事の紐づけ
- frontmatterの設定によるカテゴリやタグなど、記事に付随するメタ情報の自動設定
- 相対パス画像と `featuredImage` の解決
- `league/commonmark` を使ったCommonMark + GFMベースのMarkdown変換

## このプラグインの強み

### 1. WordPressに `.md` をアップロードできる

このプラグインは、Markdownを単に読み込むだけではなく、WordPressで `.md` ファイルを扱えるようにしています。

- 新しく `.md` をアップロードしてインポートできる
- アップロード済みのMarkdown attachmentをメディアライブラリから選べる
- 既存投稿に紐づくMarkdown attachmentを再利用しやすい

Markdown原稿をWordPress外だけで管理するのではなく、WordPress側にもインポート元ファイルを残しておきたい運用に向いています。

### 2. Dry Runで保存前に確認できる

いきなり保存せず、まずDry Runで結果を確認できます。

- 新規作成か既存投稿更新か
- どの投稿が更新対象になるか
- カテゴリやタグ、タクソノミーの割り当て結果
- 相対画像や `featuredImage` の解決結果
- 実行時の警告やエラー

インポート系の処理で「何が起きるか分からない」を減らしやすい構成です。

### 3. 再インポート運用を想定

`slug + post_type`、またはPolylang利用時の `slug + post_type + lang` を基準に既存投稿を判定するため、Markdown原稿の修正後に再インポートして更新する運用と相性が良いです。

### 4. 画像運用を現実寄りに扱える

相対パス画像は、Markdown attachmentと同じディレクトリにあるMedia Library登録済み画像を解決対象にします。さらに、画像最適化で `avif` や `webp` に置き換えられたケースも考慮しています。

Markdown原稿と画像素材をセットで管理したい場合に扱いやすい設計です。

より安定して扱うには、WordPressのアップロード設定で年月ベースのフォルダ分けを無効にし、Markdownファイルや画像ファイルには完全に一意なファイル名を使うことを推奨します。

## 現時点でやらないこと

- カスタム投稿タイプの作成
- カスタムフィールドの保存
- タクソノミー定義の新規作成
- 複数ファイル一括取り込み
- ZIP取り込み
- REST API取り込み
- WP-CLI取り込み
- 外部画像URLの自動ダウンロード

## Frontmatter例

```yaml
---
title: "夜の庭の観察記録" # 必須 / post_title
slug: "moonlit-garden-notes" # 必須 / post_name
postType: "post" # 任意 / post_type
featuredImage: "./hero.jpg" # 任意 / _thumbnail_id
lang: "ja" # 任意 / Polylangの投稿言語
translations:
  en: "moonlit-garden-notes-en" # 任意 / 英語版投稿のslug
  fr: "notes-du-jardin-nocturne-fr" # 任意 / フランス語版投稿のslug
category:
  ["journal", "garden"] # 任意 / category taxonomy
tags:
  ["seasonal-notes", "greenhouse", "weekend"] # 任意 / post_tag taxonomy
excerpt: "週末に温室と庭を見回した内容をまとめた架空の記事です。" # 任意 / post_excerpt
status: "draft" # 任意 / post_status
---
![温室の写真](./hero.jpg)
```

## よくある使い方

- ローカルでMarkdown原稿を書く
- Markdown原稿と記事内画像を同じまとまりで管理し、ファイル名はできるだけ完全に一意にする
- 可能であれば、WordPressのアップロード設定で年月ベースのフォルダ分けを無効にしておく
- WordPress管理画面のツール→Markdown Upload Importerを開く
- アップロードボタンを押してWordPressのメディアライブラリを開き、Markdownや記事内で使っている画像をアップロード、またはアップロード済のMarkdownファイルを選ぶ
- Dry Runで結果を確認する
- 問題なければ本実行して投稿を作成または更新する

## 動作環境

- WordPress 5.6以上
- PHP 8.0以上

この互換性要件は、現在の実装と採用しているPHP構文、WordPress APIに基づいています。

## インストール

1. WordPress管理画面の `プラグイン > 新規追加` からプラグインをインストールします。
2. `Markdown Upload Importer` を有効化します。
3. `ツール > Markdown Upload Importer` を開きます。

手動インストールする場合は、配布用の `markdown-upload-importer` フォルダを `/wp-content/plugins/` に配置して、WordPress管理画面から有効化してください。

## ライセンス

GPL-2.0-or-later。詳細は [LICENSE](LICENSE) を参照してください。
