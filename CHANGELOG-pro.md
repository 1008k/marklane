# Changelog Pro

## [Unreleased]

## [1.4.0-pro]
### Added
- FIFUが有効な場合、frontmatterの`featuredImage`に外部URLを指定できるようにした
- `Ignore invalid frontmatter`オプションで、YAML frontmatterが壊れていても本文を新規draftとして取り込めるようにした
- Markdownと補助画像を管理画面から一緒にアップロードできるようにした

## [1.3.1-pro]
### Fixed
- MarkdownのMedia Libraryアップロードを修正し、Polylang未導入時はwarningを出してインポートを継続するようにした

## [1.3.0-pro]
### Changed
- Pro版のcustom field取り込みで、`meta`の任意key保存とDry Run preview表示に対応した

## [1.2.0-pro]
### Added
- frontmatterがないMarkdownでも、ファイル名と最初のH1から下書き投稿を作成できるようにした

### Fixed
- 同名のMarkdownを再アップロードした際に、既存attachmentを再利用して重複ファイルが増えにくいよう改善した

## [1.1.0-pro]
### Added
- 管理画面から複数のMarkdownを順番に処理できるバッチ実行の基盤を追加した
- Pro版向けの`meta`検証・保存拡張ポイントと、許可制のcustom field取り込み基盤を追加した
