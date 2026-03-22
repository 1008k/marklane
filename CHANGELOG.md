# Changelog

このリポジトリの重要な変更を記録します。
形式は Keep a Changelog、バージョニングは Semantic Versioning を前提にします。

## [Unreleased]
### Changed
- テンプレートの位置づけを docs-first な開発プロジェクト向けに整理
- `README.template.md` を削除し、導線を `README.md` と `docs/initial-brief.md` と `SETUP_PROMPT.md` に集約
- `Web` 固定の説明を外し、複数のプロジェクト種別に対応できる文面へ調整
- `Markdown Importer&Uploader` 向けに `README.md`、`docs/initial-brief.md`、`docs/project-spec.md`、`docs/coding-rules.md` を具体化

### Added
- `docs/initial-brief.md` を追加
- `.gitignore` を追加
- `CONTRIBUTING.md` を追加
- WordPress プラグインのエントリーポイント `plugin.php` を追加
- Markdown 解析、変換、検証、保存を担う `includes/` 配下のクラス群を追加
- `composer.json`、`phpunit.xml.dist`、`tests/` を追加

### Changed
- `category` と `post_tag` の不足タームをインポート時に新規作成できるよう仕様と実装を更新
- `category` / `subCategory` と `taxonomies.category` を同時指定した場合に、エラーではなくマージして処理するよう更新
