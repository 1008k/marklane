# Changelog Pro

## [Unreleased]
- 任意の非protected custom fieldを維持しつつ、protected metaの既定拒否とmeta権限確認を追加

## [1.6.3-pro]
- 共有スクリプト読み込みの安定性を改善
- 共有Mermaidと数式レンダリングの安定性を改善
- 共有インポーターの権限チェックを強化
- 共有インポーターの相対画像パス検証を強化

## [1.6.2-pro]
- 共有Extended Markdownアセットをcalloutを含むページだけで読み込むように改善
- 共有callout検出がblockquote外のmarkerを拾って不要配信する場合がある問題を修正

## [1.6.1-pro]
- 共有レンダラーの `:::details` をネイティブな折りたたみ要素として表示
- 共有calloutスタイルに種類別配色とCSS変数を追加

## [1.6.0-pro]
- custom field保存時にWindowsパスなどのバックスラッシュが消える問題を修正

## [1.4.9-pro]
- 複数MarkdownアップロードがPHPの同時アップロード上限に達した可能性を警告表示

## [1.4.8-pro]
- PHP要件を`8.0+`へ引き下げ

## [1.4.7-pro]
- 共有管理画面のPlugin Check対応を改善

## [1.4.6-pro]
- GitHub ActionsのcheckoutをNode 24ランタイム対応版へ更新

## [1.4.5-pro]
- 管理画面に公式ページ、frontmatter例、レビュー導線を追加
- custom taxonomy mappingをPro専用機能へ整理
- Pro管理画面をfree側の共通UIへ統合

## [1.4.4-pro]
- 補助画像アップロードの検証を強化
- public投稿タイプへのインポートを既定で許可

## [1.4.3-pro]
- 同じ`Tools > Marklane`画面をPro機能つきのインポート画面へ差し替え
- Dry Run / 実行結果でcustom fieldsのプレビューを表示
- custom fields の検証と保存を Pro 側の実装へ集約
- PHP要件を`8.1+`へ変更

## [1.4.2-pro]
- 管理画面アセットと配布パッケージを最適化

## [1.4.1-pro]
- Polylang利用時の既存投稿更新判定を改善
- インポート結果に既存投稿探索のデバッグ情報を表示するように
- Media LibraryからMarkdownと補助画像を一緒に選択できるように
- ドラッグ＆ドロップで複数Markdownを選んだ際のバッチ実行を修正

## [1.4.0-pro]
- FIFUが有効な場合、frontmatterの`featuredImage`に外部URLを指定可能に
- 壊れたfrontmatterを無視して本文を取り込み可能に
- Markdownと補助画像を管理画面から一緒にアップロード可能に
- 管理画面の結果表示とインポート処理の安定性を改善

## [1.3.1-pro]
- MarkdownのMedia Libraryアップロードを修正し、Polylang未導入時はwarningを出してインポートを継続

## [1.3.0-pro]
- Pro版のcustom field取り込みで、`meta`の任意key保存とDry Run preview表示に対応

## [1.2.0-pro]
- frontmatterがないMarkdownでも、ファイル名と最初のH1から下書き投稿を作成可能に
- 同名のMarkdownを再アップロードした際の既存attachment再利用を改善

## [1.1.0-pro]
- 管理画面から複数のMarkdownを順番に処理できるバッチ実行の基盤を追加
- Pro版向けの`meta`検証・保存拡張ポイントと、許可制のcustom field取り込み基盤を追加
