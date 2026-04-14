# Changelog Pro

この文書は `Markdown Upload Importer Pro` 向けの公開変更を記録します。
無料版向けの変更は `CHANGELOG.md` を参照してください。
形式は Keep a Changelog、バージョニングは Semantic Versioning を前提にします。

## [Unreleased]

## [1.3.1-pro] - 2026-04-14
### Fixed
- Markdown の Media Library アップロードを修正し、Polylang 未導入時は warning を出してインポートを継続するようにした

## [1.3.0-pro] - 2026-04-13
### Changed
- Pro 版の custom field 取り込みで、`meta` の任意 key 保存と Dry Run preview 表示に対応した

## [1.2.0-pro] - 2026-04-12
### Added
- frontmatter がない Markdown でも、ファイル名と最初の H1 から下書き投稿を作成できるようにした

### Fixed
- 同名の Markdown を再アップロードした際に、既存 attachment を再利用して重複ファイルが増えにくいよう改善した

## [1.1.0-pro] - 2026-04-10
### Added
- 管理画面から複数の Markdown を順番に処理できるバッチ実行の基盤を追加した
- Pro 版向けの `meta` 検証・保存拡張ポイントと、許可制の custom field 取り込み基盤を追加した
