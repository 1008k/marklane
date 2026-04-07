# Changelog

このリポジトリの公開向け変更を記録します。
形式は Keep a Changelog、バージョニングは Semantic Versioning を前提にします。公開向けの changelog は、配布物の動作に関わる機能追加、挙動変更、不具合修正、互換性更新だけを短く記録します。内部保守、文書調整、実装詳細、ローカル運用の変更は、利用者向け挙動に直接関わらない限り commit や PR に記録します。

## [Unreleased]

## [1.0.2] - 2026-04-07
### Fixed
- Plugin Check で警告されていた `Domain Path` を WordPress 推奨形式に修正し、ディレクトリ不足を解消した。

### Added
- `languages/markdown-upload-importer.pot` を追加し、プラグイン本体で `load_plugin_textdomain` を実行するようにした。

## [1.0.1] - 2026-04-06
### Fixed
- Plugin Check 対応を整理し、WordPress.org 配布向けのパッケージを調整した

### Changed
- WordPress.org 向け readme と changelog を公開向けに整理した
- 同梱の日本語翻訳ファイルを外し、翻訳配布は translate.wordpress.org 前提に整理した

## [1.0.0] - 2026-04-06
### Added
- WordPress管理画面から Markdown ファイルをアップロードして投稿へ取り込めるようにした
- Dry Run、既存投稿更新、Polylang 連携、相対画像解決に対応した

### Changed
- カスタムフィールド対応を外し、frontmatter の対象を投稿項目とタクソノミー中心に整理した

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
