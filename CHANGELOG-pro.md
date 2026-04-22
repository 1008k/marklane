# Changelog Pro

## [Unreleased]

## [1.4.3-pro]
- 同じ`Tools > Marklane`画面をPro機能つきのインポート画面へ差し替えるようにした
- Dry Run / 実行結果でcustom fieldsのプレビューが表示されるようにした
- custom fields の検証と保存を Pro 側の実装へ集約した
- 配布メタデータのPHP要件を`8.1+`へ揃えた

## [1.4.2-pro]
- 管理画面アセットと配布パッケージを最適化した

## [1.4.1-pro]
- Polylang利用時の既存投稿更新判定を改善した
- インポート結果に既存投稿探索のデバッグ情報を表示するようにした
- Media LibraryからMarkdownと補助画像を一緒に選択できるようにした
- ドラッグ＆ドロップで複数Markdownを選んだ際のバッチ実行を修正した

## [1.4.0-pro]
- FIFUが有効な場合、frontmatterの`featuredImage`に外部URLを指定できるようにした
- 壊れたfrontmatterを無視して本文を取り込めるようにした
- Markdownと補助画像を管理画面から一緒にアップロードできるようにした
- 管理画面の結果表示とインポート処理の安定性を改善した

## [1.3.1-pro]
- MarkdownのMedia Libraryアップロードを修正し、Polylang未導入時はwarningを出してインポートを継続するようにした

## [1.3.0-pro]
- Pro版のcustom field取り込みで、`meta`の任意key保存とDry Run preview表示に対応した

## [1.2.0-pro]
- frontmatterがないMarkdownでも、ファイル名と最初のH1から下書き投稿を作成できるようにした
- 同名のMarkdownを再アップロードした際に、既存attachmentを再利用して重複ファイルが増えにくいよう改善した

## [1.1.0-pro]
- 管理画面から複数のMarkdownを順番に処理できるバッチ実行の基盤を追加した
- Pro版向けの`meta`検証・保存拡張ポイントと、許可制のcustom field取り込み基盤を追加した
