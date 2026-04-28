# Contributing

このリポジトリへの変更提案時の基本方針です。
参照順と優先順位は `docs/policy-index.yaml`、実装判断は `docs/rules-coding.md`、文書表記は `docs/rules-writing.md` を参照してください。README は英語正本が `README.md`、日本語版が `README-ja.md` です。

## Pull Requests
- 変更理由を明記する
- 関連する文書があれば一緒に更新する
- ライセンスや公開ポリシーに関わる変更は、意図を明示する
- 例外的に生成物や生成コードを Git 管理する場合は、理由と更新方法を明記する
- コミットメッセージは簡潔にし、変更意図が分かるようにする

## Development Setup
- PHP依存は `composer install` でインストールする
- `wp-env` の依存は `bun install` でインストールする
- このリポジトリでは `.wp-env.json` で `WordPress 5.6.14` と `PHP 8.1` を固定している
- JavaScriptパッケージ管理は `Bun` を既定とするが、必要なら `npm` / `npx` に切り替えてよい

### `wp-env`
- 起動: `bun run wp-env:start`
- 停止: `bun run wp-env:stop`
- 破棄: `bun run wp-env:destroy`
- Dockerキャッシュの掃除: `bun run wp-env:clean`

### Quality Checks
- メタデータ同期: `composer sync-meta`
- メタデータ検証: `composer check-meta`
- 配布物ビルド: `composer build-dist`
- テスト: `vendor\\bin\\phpunit --configuration phpunit.xml.dist`
- 本番向け依存に絞る場合: `composer install --no-dev`

## Before Merging
- 文書間の矛盾がないことを確認する
- `plugin-meta.json` または `pro/plugin-meta.json` を更新した場合は `composer sync-meta` を実行して配布メタデータを同期する
- 配布確認が必要な変更では `composer build-dist` で成果物を作り直す
- 不要な生成物や機密情報が含まれていないことを確認する
- Git 管理対象が、プロジェクトの再現性や共有運用に必要なものに収まっていることを確認する
- 必要なら `CHANGELOG.md` を更新する
- `CHANGELOG.md` は配布物の動作に関わる利用者向け変更だけを 1 行で簡潔に記録し、理由や実装詳細は commit や PR に寄せる
- Pro 専用機能の公開変更は `CHANGELOG-pro.md` に記録する

## WordPress.org Release
- GitHubリポジトリのシークレットに `SVN_USERNAME` と `SVN_PASSWORD` を登録する
- `plugin-meta.json` の `version`、`marklane.php` の `Version:`、`readme.txt` の `Stable tag:` を同じ値にする
- `composer check-meta` と `composer build-dist` でメタデータ同期と配布物を確認する
- `1.4.5` のようなセマンティックバージョンタグをpushすると、`.github/workflows/deploy-wordpress-org.yml` が無料版の `dist/marklane` をWordPress.org SVNへデプロイする
- Proコードは無料版配布物に含めない。workflowは `dist/marklane/pro` が存在しないことを検証する
- WordPress.org用のアイコンとスクリーンショットは `.wordpress-org/` で管理し、deploy workflowがSVNの `assets/` へ同期する

## References
- 参照順と優先順位: `docs/policy-index.yaml`
- 実装ルール: `docs/rules-coding.md`
- 文書表記: `docs/rules-writing.md`
- 無料版仕様: `docs/project-spec.md`
- 実装構造: `ARCHITECTURE.md`
- 設計判断記録: `docs/adr/`
