# Contributing

Issue、Pull Request、review、mergeの共通運用は、`AGENTS.md` の解決順で参照する中央 `1008k/shared-reference` のルート `CONTRIBUTING.md` を基準にします。このファイルにはMarklane固有の差分だけを記載します。

ユーザーの明示指示とMarklane固有のより厳密な条件は、中央基準より優先します。

## Project-specific overrides

### Development Setup
- PHP依存は `composer install` でインストールする。
- ローカルの手動QAは WordPress Studio を使う。
- WordPress 5.6+ / PHP 8.0+ の対応は、実装で利用するWordPress APIとPHP APIの互換性を維持することで担保する。ローカルQAで特定の旧バージョンを固定する必要はない。
- JavaScriptパッケージ管理は `Bun` を既定とするが、必要なら `npm` / `npx` に切り替えてよい。
- Mermaidのローカルruntimeは `bun install --frozen-lockfile` 後に `bun run assets:sync` で `node_modules/mermaid/dist` から同期する。生成先の `assets/vendor/mermaid/` はGit管理しない。

#### WordPress Studio
- Studioでローカルサイトを作成する。
- このリポジトリをStudioサイトの `wp-content/plugins/marklane` に配置または同期する。
- 管理画面の `Plugins` で Marklane を有効化する。
- `Tools > Marklane` で Markdown import / Dry Run / Mermaid 表示を確認する。

Studioでの手動QA項目:
- `Plugins` でMarklaneを有効化できる。
- `Tools > Marklane` の画面が表示される。
- frontmatter付きMarkdownでDry Runが成功し、作成予定内容が表示される。
- 同じMarkdownを本実行でき、新規投稿が作成される。
- 同じ `slug` のMarkdownを再実行すると既存投稿が更新される。
- frontmatterなしMarkdownで、ファイル名または最初のH1から下書き投稿を作成できる。
- 相対画像と `featuredImage` が既存Media Library attachmentに解決される。
- `Ignore invalid frontmatter` が有効な場合、救済可能なfrontmatterエラーを警告として扱える。
- Mermaid renderingを有効化すると、`language-mermaid` コードブロックを含む投稿でフロント側にMermaid用アセットが読み込まれる。
- Polylangがない環境では、`lang` / `translations` に関する警告が出ても通常のインポートを継続できる。

Studio CLIが使える場合の確認例:

```powershell
studio site status
studio site start
studio wp plugin list
studio wp plugin activate marklane
```

### Quality Checks
- フロントエンドruntime同期: `bun run assets:sync`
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

### Before Merging
- `plugin-meta.json` または `pro/plugin-meta.json` を更新した場合は `composer sync-meta` を実行して配布メタデータを同期する。
- 配布確認が必要な変更では `composer build-dist` で成果物を作り直す。
- WordPress.org の `readme.txt` 先頭タイトルは検索・訴求用の公開名として扱い、プラグインヘッダーの `Plugin Name: Marklane` と意図的に異なる。`mismatched_plugin_name` は release workflow で個別に許容し、警告解消だけを目的に両者を揃えない。
- `CHANGELOG.md` は配布物の動作に関わる利用者向け変更だけを1行で簡潔に記録し、理由や実装詳細はcommitやPRに寄せる。
- Pro専用機能の公開変更は `CHANGELOG-pro.md` に記録する。

### CI policy
- 本番依存のセキュリティ監査はPRごとには実行せず、リリース時の `composer audit:security` または必要な手動確認で実行する。
- Release workflowではPR CIと同じ `composer check:ci` を再実行せず、メタデータ検証、本番依存監査、配布物ビルド、Plugin Checkなどリリース固有の確認に絞る。
- 必要な場合は `CI` workflowを手動実行できる。
- 配布物のPlugin Checkは通常CIではなく、リリース時に最終成果物へ対して実行する。

### Versioning and release workflow
- パッチ、マイナー、メジャーの変更範囲に合わせてセマンティックバージョンを決める。
- `CHANGELOG.md` と `CHANGELOG.en.md` に、配布物の動作に関わる利用者向け変更を追加する。
- `plugin-meta.json` の `version` を更新し、`composer sync-meta` でプラグインヘッダーと `readme.txt` の `Stable tag` を同期する。
- `marklane.php` の `MARKLANE_VERSION` も同じバージョンに揃える。
- `readme.txt` の変更履歴は直近3バージョンまでに保ち、完全な履歴へのリンクを残す。
- `composer check-meta`、`composer check`、`composer build-dist`、`git diff --check` を実行する。
- 変更をコミットして `main` をpushした後、同じセマンティックバージョンのタグを作成してpushする。
- セマンティックバージョンタグのpushで `.github/workflows/release.yml` が起動し、メタデータ検証、本番依存監査、配布物ビルド、Plugin Check、GitHub Release作成、WordPress.orgデプロイを1回のフローで行う。
- 同じ配布物をGitHub ReleaseとWordPress.orgの両方で使用し、重複ビルドを避ける。

### Manual test-site deployment

The **Deploy Test Site** workflow manually builds the latest `main` and deploys the free Marklane plugin to the WordPress test site at https://xs956904.xsrv.jp/wp-admin/. Pushes, PRs, merges, and releases do not trigger it.

Configure **Settings → Secrets and variables → Actions** in this repository:

| Setting | Kind | Value |
| --- | --- | --- |
| `TEST_SSH_PRIVATE_KEY` | Repository secret | SSH private key corresponding to the public key registered with XServer |
| `TEST_SSH_KNOWN_HOSTS` | Repository secret | Independently verified SSH host key entry for port 10022 (e.g. `[hostname]:10022 ...`) |
| `TEST_SSH_TARGET` | Repository variable | `user@host:/absolute/path/wp-content/plugins/marklane` |

Enable SSH access in XServer and register the matching public key. Confirm the host key fingerprint through a trusted channel before creating `TEST_SSH_KNOWN_HOSTS`; do not trust an unverified `ssh-keyscan` result. Confirm the WordPress installation's **absolute filesystem path** over SSH before setting `TEST_SSH_TARGET`. The test-site URL is not an SSH hostname/path specification.

After merging, open **Actions → Deploy Test Site → Run workflow**, select `main`, and execute it. The workflow checks out the latest `main`, installs frozen frontend and production PHP dependencies, builds only `dist/marklane/`, then uses SSH port 10022 and `rsync` to copy files. It does not use `--delete`, modify WordPress database/settings, or change plugin activation. The deployed Git commit SHA appears in the Action log. No release tag/version increment is required; the WordPress plugin's displayed version may remain unchanged between test deployments.

Only grant the deploy key access to the test environment. Verify the destination and SSH credentials before first execution, and check the plugin in the test WordPress admin after deployment. The first run becomes available after the workflow file is merged into `main`.

### WordPress.org Release
- GitHubリポジトリのシークレットに `SVN_USERNAME` と `SVN_PASSWORD` を登録する。
- `plugin-meta.json` の `version`、`marklane.php` の `Version:` と `MARKLANE_VERSION`、`readme.txt` の `Stable tag:` を同じ値にする。
- `1.4.5` のようなセマンティックバージョンタグをpushすると、`.github/workflows/release.yml` が無料版の `dist/marklane` をWordPress.org SVNへデプロイする。
- Proコードは無料版配布物に含めない。release workflowは `dist/marklane/pro` が存在しないことを検証する。
- WordPress.org用のアイコンとスクリーンショットは `.wordpress-org/` で管理し、release workflowがSVNの `assets/` へ同期する。
- `.wordpress-org/` のみを更新する場合は `update-wordpress-org-assets.yml` でassetsだけを同期する。

## Related Files
- 参照順と優先順位: `docs/policy-index.yaml`
- 実装ルール: `docs/rules-coding.md`
- 無料版仕様: `docs/project-spec.md`
- 実装構造: `ARCHITECTURE.md`
- 長期的な判断理由: `docs/project-history.md`
