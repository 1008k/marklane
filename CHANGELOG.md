# Changelog

このリポジトリの公開向け変更を記録します。
形式は Keep a Changelog、バージョニングは Semantic Versioning を前提にします。公開向けの changelog は、配布物の動作に関わる機能追加、挙動変更、不具合修正、互換性更新だけを短く記録します。内部保守、文書調整、実装詳細、ローカル運用の変更は、利用者向け挙動に直接関わらない限り commit や PR に記録します。

## [Unreleased]
### Added
- FIFU が有効な場合、frontmatter の `featuredImage` に外部 URL を指定できるようにした
- `Recover invalid frontmatter` オプションで、YAML frontmatter が壊れていても本文を新規 draft として取り込めるようにした

## [1.3.1] - 2026-04-14
### Fixed
- WordPress 5.6 環境で Markdown を Media Library から読み込む際のアップロードエラーを修正した
- インポート時の warning / success ログを管理画面で読みやすい notice 表示に揃えた

## [1.2.0] - 2026-04-12
### Added
- frontmatter がない Markdown でも、ファイル名と最初の H1 から下書き投稿を作成できるようにした

### Fixed
- 同名の Markdown を再アップロードした際に、既存 attachment を再利用して重複ファイルが増えにくいよう改善した

## [1.1.0] - 2026-04-10
### Changed
- Dry Run をチェックボックスではなく専用の実行ボタンへ変更した

## [1.0.2] - 2026-04-07
### Fixed
- Plugin Check 警告への対応および多言語化の準備

## [1.0.1] - 2026-04-06
### Fixed
- Plugin Check 対応を整理し、WordPress.org 配布向けのパッケージを調整した


## [1.0.0] - 2026-04-06
### Added
- WordPress管理画面から Markdown ファイルをアップロードして投稿へ取り込めるようにした
- Dry Run、既存投稿更新、Polylang 連携、相対画像解決に対応した

## [0.1.6] - 2026-04-02
### Fixed
- 相対パス画像と `featuredImage` の解決を改善した

## [0.1.5] - 2026-03-30
### Fixed
- 既存投稿更新時の Markdown attachment 再利用を改善した

## [0.1.4] - 2026-03-27
### Fixed
- unquoted な ISO 8601 `date` をインポートできるよう改善した

## [0.1.2] - 2026-03-25
### Changed
- frontmatter 項目を整理し、カテゴリ、タグ、日付の取り込みを改善した

## [0.1.0] - 2026-03-23
### Added
- Initial release
