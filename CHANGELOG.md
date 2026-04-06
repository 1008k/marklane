# Changelog

このリポジトリの重要な変更を記録します。
形式は Keep a Changelog、バージョニングは Semantic Versioning を前提にします。GitHub Release や配布向けの changelog は、利用者から見える振る舞い、互換性、修正内容、連携への影響を中心に、各項目を短く「何がよくなったか」が分かる形で記録します。内部保守、ローカル運用、内部リファクタ、コード構造の詳細は、利用者への影響を理解するために必要な場合を除き、commit や PR に記録します。

## [Unreleased]

## [1.0.0] - 2026-04-06
### Added
- WordPress管理画面から `.md` ファイルをアップロードし、そのまま投稿インポートに使える運用を整理

### Changed
- README を公開向けの内容へ見直し、英語版 `README.md` と日本語版 `README-ja.md` を分けて整備
- frontmatter例を、必須 / 任意と WordPress への反映先が分かる形に改善
- カスタムフィールド対応を外し、frontmatterの対象を投稿項目とタクソノミー中心に整理

### Fixed
- 画像解決系テストの前提を多言語 fixture に合わせて補正

## [0.1.6] - 2026-04-02
### Fixed
- 相対パス画像と `featuredImage` の解決を改善し、Dry Run 再利用、新規アップロード、年月フォルダ運用、画像最適化後の `avif` / `webp` などの代替拡張子でも Media Library 画像を解決しやすくした
- 画像解決まわりのログ文言を、実際の uploads / Media Library ベースの挙動に合わせて調整

### Changed
- 配布用 zip は GitHub Release workflow を正本とし、ローカルの `build-dist` は展開版作成を優先する運用へ整理

## [0.1.5] - 2026-03-30
### Fixed
- 既存投稿に紐づく Markdown attachment を更新時に優先再利用し、アップロードした `.md` のファイル名が変わっていても attachment が重複しないよう修正

### Tests
- 更新時にファイル名違いの `.md` を再アップロードしても同じ attachment を再利用するテストを追加

### Added
- `languages/markdown-upload-importer-ja.po` と `languages/markdown-upload-importer-ja.mo` を追加し、日本語環境での翻訳表示に対応

### Changed
- プラグイン実行時の文言を英語ソースへ統一し、textdomain ロードと配布物への翻訳ファイル同梱を追加
- Dry Run / プレビューで、新規作成か既存投稿更新か、更新対象の投稿情報が分かるよう改善

## [0.1.4] - 2026-03-27
### Fixed
- unquoted な ISO 8601 `date` を frontmatter で受け付け、`2026-03-27T18:45:00` のような値でもインポートできるよう修正

### Documentation
- `date` フィールドの受け付け形式を `README.md` と `docs/project-spec.md` に追記

## [0.1.1] - 2026-03-23
### Changed
- テンプレートの位置づけを docs-first な開発プロジェクト向けに整理
- `README.template.md` を削除し、導線を `README.md` と `docs/initial-brief.md` に集約
- `Web` 固定の説明を外し、複数のプロジェクト種別に対応できる文面へ調整
- `Markdown Upload Importer` 向けに `README.md`、`docs/initial-brief.md`、`docs/project-spec.md`、`docs/coding-rules.md` を具体化

### Added
- `docs/initial-brief.md` を追加
- `.gitignore` を追加
- `CONTRIBUTING.md` を追加
- WordPress プラグインのエントリーポイント `markdown-upload-importer.php` を追加
- Markdown 解析、変換、検証、保存を担う `includes/` 配下のクラス群を追加
- `composer.json`、`phpunit.xml.dist`、`tests/` を追加

### Changed
- `category` と `post_tag` の不足タームをインポート時に新規作成できるよう仕様と実装を更新
- `category` / `subCategory` と `taxonomies.category` を同時指定した場合に、エラーではなくマージして処理するよう更新
