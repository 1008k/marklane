# Changelog

このリポジトリの公開向け変更を記録します。
形式は Keep a Changelog、バージョニングは Semantic Versioning を前提にします。公開向けの changelog は、配布物の動作に関わる機能追加、挙動変更、不具合修正、互換性更新だけを短く記録します。内部保守、文書調整、実装詳細、ローカル運用の変更は、利用者向け挙動に直接関わらない限り commit や PR に記録します。

## [Unreleased]

## [1.4.0]
### Added
- FIFUが有効な場合、frontmatterの`featuredImage`に外部URLを指定できるようにした
- `Ignore invalid frontmatter`オプションで、YAML frontmatterが壊れていても本文を新規draftとして取り込めるようにした
- Markdownと補助画像を管理画面から一緒にアップロードできるようにした

## [1.3.1]
### Fixed
- WordPress 5.6環境でMarkdownをMedia Libraryから読み込む際のアップロードエラーを修正した
- インポート時のwarning / successログを管理画面で読みやすいnotice表示に揃えた

## [1.2.0]
### Added
- frontmatterがないMarkdownでも、ファイル名と最初のH1から下書き投稿を作成できるようにした

### Fixed
- 同名のMarkdownを再アップロードした際に、既存attachmentを再利用して重複ファイルが増えにくいよう改善した

## [1.1.0]
### Changed
- Dry Runをチェックボックスではなく専用の実行ボタンへ変更した

## [1.0.2]
### Fixed
- Plugin Check警告への対応および多言語化の準備

## [1.0.1]
### Fixed
- Plugin Check対応を整理し、WordPress.org配布向けのパッケージを調整した


## [1.0.0]
### Added
- WordPress管理画面からMarkdownファイルをアップロードして投稿へ取り込めるようにした
- Dry Run、既存投稿更新、Polylang 連携、相対画像解決に対応した

## [0.1.6]
### Fixed
- 相対パス画像と `featuredImage` の解決を改善した

## [0.1.5]
### Fixed
- 既存投稿更新時の Markdown attachment 再利用を改善した

## [0.1.4]
### Fixed
- unquoted な ISO 8601 `date` をインポートできるよう改善した

## [0.1.2]
### Changed
- frontmatter 項目を整理し、カテゴリ、タグ、日付の取り込みを改善した

## [0.1.0]
### Added
- Initial release
