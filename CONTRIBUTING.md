# Contributing

このリポジトリへの変更提案時の基本方針です。
参照順と優先順位は `docs/policy-index.yaml`、実装判断は `docs/rules-coding.md`、文書表記は `docs/rules-writing.md` を参照してください。README は英語正本が `README.md`、日本語版が `README-ja.md` です。

## Issues
- 問題提起、調査、未決事項、複数手順にまたがる作業の背景はIssueへ残す
- すべての変更でIssueを必須にはせず、軽微な修正はPull Requestだけでもよい
- Issueに現在の仕様や設計の正本を複製しない

## Pull Requests
- 変更理由を明記する
- 関連するIssueがあれば参照する
- 関連する正本文書があれば一緒に更新する
- 実施内容、差分、レビュー履歴はPull Requestを基本の記録先とし、同じ内容の作業trackを別途作らない
- 長期的に残す価値がある判断理由だけ、必要に応じて `docs/project-history.md` へ短く反映する
- ライセンスや公開ポリシーに関わる変更は、意図を明示する
- 例外的に生成物や生成コードを Git 管理する場合は、理由と更新方法を明記する
- コミットメッセージは簡潔にし、変更意図が分かるようにする

## Development Setup
- PHP依存は `composer install` でインストールする
- ローカルの手動QAは WordPress Studio を使う
- WordPress 5.6+ / PHP 8.0+ の対応は、実装で利用するWordPress APIとPHP APIの互換性を維持することで担保する。ローカルQAで特定の旧バージョンを固定する必要はない
- JavaScriptパッケージ管理は `Bun` を既定とするが、必要なら `npm` / `npx` に切り替えてよい

### WordPress Studio
- Studio でローカルサイトを作成する
- このリポジトリを Studio サイトの `wp-content/plugins/marklane` に配置または同期する
- 管理画面の `Plugins` で Marklane を有効化する
- `Tools > Marklane` で Markdown import / Dry Run / Mermaid 表示を確認する

Studio での手動QA項目:

- `Plugins` で Marklane を有効化できる
- `Tools > Marklane` の画面が表示される
- frontmatter 付き Markdown で Dry Run が成功し、作成予定内容が表示される
- 同じ Markdown を本実行でき、新規投稿が作成される
- 同じ `slug` の Markdown を再実行すると既存投稿が更新される
- frontmatter なし Markdown で、ファイル名または最初の H1 から下書き投稿を作成できる
- 相対画像と `featuredImage` が既存 Media Library attachment に解決される
- `Ignore invalid frontmatter` が有効な場合、救済可能な frontmatter エラーを警告として扱える
- Mermaid rendering を有効化すると、`language-mermaid` コードブロックを含む投稿でフロント側に Mermaid 用アセットが読み込まれる
- Polylang がない環境では、`lang` / `translations` に関する警告が出ても通常のインポートを継続できる

Studio CLI が使える場合の確認例:

```powershell
studio site status
studio site start
studio wp plugin list
studio wp plugin activate marklane
```

### Quality Checks
- メタデータ同期: `composer sync-meta`
- メタデータ検証: `composer check-meta`
- 配布物ビルド: `composer build-dist`
- テスト: `composer test`
- 静的解析: `composer phpstan`
- コーディング規約（本番コード）: `composer lint`
- コーディング規約（CLI・開発ツール）: `composer lint:tools`
- 本番依存のセキュリティ監査: `composer audit:security`
- PR向け一括チェック（メタデータ、テスト、全PHPコード、静的解析）: `composer check:ci`
- 完全な一括チェック（PR向けチェック + 依存監査）: `composer check`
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

## CI policy
- 通常の品質チェックは関連ファイルを変更した Pull Request で `composer check:ci` を実行する
- 本番依存のセキュリティ監査はPRごとには実行せず、リリース時の `composer check` または必要な手動確認で実行する
- `main` への merge 後に同じ品質チェックを重複実行しない
- 必要な場合は `CI` workflow を手動実行できる
- 配布物の Plugin Check は通常CIではなく、リリース時に最終成果物へ対して実行する

## Versioning and release workflow
- パッチ、マイナー、メジャーの変更範囲に合わせてセマンティックバージョンを決める
- `CHANGELOG.md` と `CHANGELOG.en.md` に、配布物の動作に関わる利用者向け変更を追加する
- `plugin-meta.json` の `version` を更新し、`composer sync-meta` でプラグインヘッダーと `readme.txt` の `Stable tag` を同期する
- `marklane.php` の `MARKLANE_VERSION` も同じバージョンに揃える
- `readme.txt` の変更履歴は直近3バージョンまでに保ち、完全な履歴へのリンクを残す
- `composer check-meta`、`composer check`、`composer build-dist`、`git diff --check` を実行する
- 変更をコミットして `main` をpushした後、同じセマンティックバージョンのタグを作成してpushする
- セマンティックバージョンタグのpushで `.github/workflows/release.yml` が起動し、品質チェック、メタデータ検証、配布物ビルド、Plugin Check、GitHub Release作成、WordPress.orgデプロイを1回のフローで行う
- 同じ配布物を GitHub Release と WordPress.org の両方で使用し、重複ビルドを避ける

## WordPress.org Release
- GitHubリポジトリのシークレットに `SVN_USERNAME` と `SVN_PASSWORD` を登録する
- `plugin-meta.json` の `version`、`marklane.php` の `Version:` と `MARKLANE_VERSION`、`readme.txt` の `Stable tag:` を同じ値にする
- `1.4.5` のようなセマンティックバージョンタグをpushすると、`.github/workflows/release.yml` が無料版の `dist/marklane` をWordPress.org SVNへデプロイする
- Proコードは無料版配布物に含めない。release workflowは `dist/marklane/pro` が存在しないことを検証する
- WordPress.org用のアイコンとスクリーンショットは `.wordpress-org/` で管理し、release workflowがSVNの `assets/` へ同期する
- `.wordpress-org/` のみを更新する場合は `update-wordpress-org-assets.yml` でassetsだけを同期する

## References
- 参照順と優先順位: `docs/policy-index.yaml`
- 実装ルール: `docs/rules-coding.md`
- 文書表記: `docs/rules-writing.md`
- 無料版仕様: `docs/project-spec.md`
- 実装構造: `ARCHITECTURE.md`
- 長期的な判断理由: `docs/project-history.md`
