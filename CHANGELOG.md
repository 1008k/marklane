# Changelog

## [Unreleased]

## [1.8.0]
- インポート成功後に入力をリセットして次のMarkdown取り込みへ進める導線を追加
- 管理画面の低頻度設定を詳細設定へまとめ、Dry Run / Importまでの操作距離を短縮
- Mermaid公式ESMの遅延読み込み構成を利用し、図を含むページの初期読み込みを軽量化

## [1.7.0]
- MarkdownアップロードのUTF-8/MIME検証を強化し、MIME拡張を管理画面の取り込みフローに限定
- 再取り込み時の投稿・画像・Markdown attachment探索を件数制限とhash優先へ整理し、大量メディア環境の負荷を改善
- source hashにimport fingerprintを組み合わせ、出力へ影響する設定変更時に必要な再取り込みを行うように改善
- 保存途中の失敗時に、新規投稿と未使用の新規タームを可能な範囲でロールバックするように改善

## [1.6.4]
- 既存投稿の再取り込み時の照合と復元処理を改善
- 補助画像とメディア解決時の検証を強化

## [1.6.3]
- スクリプト読み込みの安定性を改善
- Mermaidと数式レンダリングの安定性を改善
- インポート時の権限チェックを強化
- 相対画像パスの検証を強化

## [1.6.2]
- Extended Markdownの追加アセットをcalloutを含むページだけで読み込むように改善
- callout検出がblockquote外のmarkerを拾って不要配信する場合がある問題を修正

## [1.6.1]
- `:::details` をJavaScript不要のネイティブな折りたたみ要素として表示
- calloutの種類別配色と、テーマから上書きできるCSS変数を追加

## [1.6.0]
- GitHub alertsやZenn messageなどのcallout記法を任意で整える拡張Markdown設定を追加
- GitHub alertsなどのblockquote calloutが保存HTML上でも整形されるように改善
- `$$...$$` のdisplay mathを任意で表示できる Math rendering 設定を追加し、数式を含むページだけ追加アセットを読み込むように対応
- コードブロック内のWindowsパスなど、投稿保存時にバックスラッシュが消える問題を修正

## [1.5.1]
- Mermaid関連の設定UIと配布まわりを改善

## [1.5.0]
- `language-mermaid` コードブロックをフロント側で任意に図表示できる Mermaid レンダリング設定を追加

## [1.4.9]
- WordPress 7.0での動作確認を追加
- FIFU外部画像からローカル画像へ切り替える際のアイキャッチ再設定処理を修正

## [1.4.8]
- PHP要件を`8.0+`へ引き下げ

## [1.4.7]
- Plugin Check指摘に合わせて管理画面の翻訳とレビュー導線を調整
- 一時アップロードキャッシュ掃除のWordPress API準拠を改善

## [1.4.6]
- WordPress.org向けのshort descriptionを追加

## [1.4.5]
- 管理画面に公式ページ、frontmatter例、レビュー導線を追加
- インポート後の一時アップロードキャッシュ掃除を改善
- custom taxonomy mappingをPro専用機能へ整理

## [1.4.4]
- 補助画像アップロードの検証を強化
- public投稿タイプへのインポートを既定で許可
- Markdown互換前処理をフィルターフックで有効化できるように

## [1.4.3]
- Markdownアップロードで`text/markdown`系のMIME判定を追加
- PHP要件を`8.1+`へ変更

## [1.4.2]
- 管理画面アセットと配布パッケージを最適化

## [1.4.1]
- Polylang利用時の既存投稿更新判定を改善
- インポート結果に既存投稿探索のデバッグ情報を表示するように
- Media LibraryからMarkdownと補助画像を一緒に選択できるように

## [1.4.0]
- frontmatterの`featuredImage`にアイキャッチ画像を指定可能に（FIFUが有効な場合、外部URLも指定可能）
- 壊れたfrontmatterを無視して本文を取り込み可能に
- Markdownと補助画像を管理画面から一緒にアップロード可能に
- 管理画面の結果表示とインポート処理の安定性を改善

## [1.3.1]
- WordPress 5.6環境でMarkdownをMedia Libraryから読み込む際のアップロードエラーを修正
- インポート時のwarning / successログを管理画面で読みやすいnotice表示に整理

## [1.3.0]
- 配布ビルド向けのパッケージメタデータ管理を改善

## [1.2.0]
- frontmatterがないMarkdownでも、ファイル名と最初のH1から下書き投稿を作成可能に
- 同名のMarkdownを再アップロードした際の既存attachment再利用を改善

## [1.1.0]
- Dry Runをチェックボックスではなく専用の実行ボタンへ変更

## [1.0.2]
- Plugin Check警告への対応および多言語化の準備

## [1.0.1]
- Plugin Check対応を整理し、WordPress.org配布向けのパッケージを調整した

## [1.0.0]
- WordPress管理画面からMarkdownファイルをアップロードして投稿へ取り込み可能に
- Dry Run、既存投稿更新、Polylang連携、相対画像解決に対応

## [0.1.6]
- 相対パス画像と`featuredImage`の解決を改善

## [0.1.5]
- 既存投稿更新時のMarkdown attachment再利用を改善

## [0.1.4]
- unquotedなISO 8601 `date` のインポートを改善

## [0.1.2]
- frontmatter項目を整理し、カテゴリ、タグ、日付の取り込みを改善

## [0.1.1]
- インポートプレビューの表示を改善

## [0.1.0]
- Initial release
