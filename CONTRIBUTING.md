# Contributing

Issue・Pull Request・レビュー・マージの共通基準は [共通 CONTRIBUTING.md](https://github.com/1008k/.github/blob/main/CONTRIBUTING.md) を参照する。プロジェクト固有のルールを優先する。 ユーザーの明示指示も優先する。

## Project-specific overrides

### Development Setup
- PHP依存は `composer install` でインストールする。
- ローカルの手動QAは WordPress Studio を使う。
- 対応バージョンと動作確認済みのWordPressバージョンは `plugin-meta.json` を参照する。WordPress・PHPのAPI互換性を維持し、ローカルQAで特定の旧バージョンを固定する必要はない。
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
- メタデータ同期: `composer sync-meta`（`plugin-meta.json` を正本に、プラグインヘッダー、WordPress.org readme、ComposerのPHP要件を同期）
- メタデータ検証: `composer check-meta`（Composer lockのPHP要件も確認。要件変更後は `composer update --lock` でlockfileを更新）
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
- `plugin-meta.json` を更新した場合は `composer sync-meta` を実行して配布メタデータを同期する。
- 配布確認が必要な変更では `composer build-dist` で成果物を作り直す。
- WordPress.org の `readme.txt` 先頭タイトルは検索・訴求用の公開名として扱い、プラグインヘッダーの `Plugin Name: Marklane` と意図的に異なる。`mismatched_plugin_name` は release workflow で個別に許容し、警告解消だけを目的に両者を揃えない。
- `CHANGELOG.md` と `CHANGELOG.en.md` は共有ライティングルールに従う。変更を一律1行に制限せず、主要機能には短い見出しと利用者への効果を添えてよい。

### CI policy
- 本番依存のセキュリティ監査はPRごとには実行せず、リリース時の `composer audit:security` または必要な手動確認で実行する。
- Release workflowではPR CIと同じ `composer check:ci` を再実行せず、メタデータ検証、本番依存監査、配布物ビルド、Plugin Checkなどリリース固有の確認に絞る。
- 必要な場合は `CI` workflowを手動実行できる。
- 配布物のPlugin Checkは通常CIではなく、リリース時に最終成果物へ対して実行する。

### Lockfile maintenance
- 同一リポジトリ内のPRに `update-lockfile` ラベルを付けると、変更された `package.json` / `composer.json` に対応するlockfileを同期し、PRブランチへコミットする。Composerのラベル更新では依存全体を再解決するため差分を確認する。
- Composerの特定パッケージだけを更新する場合は **Actions → Update Lockfiles → Run workflow** をmainから実行し、対象ブランチとパッケージ名を指定する。
- 再実行はラベルを外して付け直す。botのpushでは通常のPR CIが起動しないため、最新コミットの確認後にReadyへ変更するか、必要なCIを手動実行する。mainへの直接更新とfork由来のPRは対象外とする。

### Versioning and release workflow
- パッチ、マイナー、メジャーの変更範囲に合わせてセマンティックバージョンを決める。
- 正式リリース後、次の変更を行う際に次期予定バージョンへ `-beta` を付ける（例: `2.0.4-beta`）。開発中は同じバージョンを維持し、正式リリース時に `-beta` を外す。開発中の変更履歴は `Unreleased` にまとめ、正式リリース時に確定バージョンへ変更する。
- beta版は開発・テスト用とし、正式リリースworkflowでは公開しない。
- `CHANGELOG.md` と `CHANGELOG.en.md` を共有ライティングルールに従って更新する。
- `plugin-meta.json` の `version` を更新し、`composer sync-meta` でプラグインヘッダーと `readme.txt` の `Stable tag` を同期する。
- `marklane.php` の `MARKLANE_VERSION` も同じバージョンに揃える。
- `readme.txt` の変更履歴は直近3バージョンまでに保ち、完全な履歴へのリンクを残す。
- `composer check-meta`、`composer check`、`composer build-dist`、`git diff --check` を実行する。
- 変更をコミットして `main` にマージした後、**Actions → Release → Run workflow** でブランチ `main` とバージョン（例: `2.0.0`）を指定して実行する。
- Release workflowはメタデータ検証、本番依存監査、配布物ビルド、Plugin Checkの成功後に同名タグを作成し、GitHub Release作成とWordPress.orgデプロイを続けて実行する。途中の検証が失敗した場合はタグを作成しない。
- タグが既にある場合は、最新 `main` と同一コミットを指している場合のみ手動再実行を許可する。タグの付け替えはしない。実行開始後に `main` が更新された場合は中止する。
- 従来のセマンティックバージョンタグの手動pushでも同じRelease workflowが起動する。手動実行時のタグpushには `GITHUB_TOKEN` を使用するため、2回目のworkflowは起動しない。
- 同じ配布物をGitHub ReleaseとWordPress.orgの両方で使用し、重複ビルドを避ける。

### テストサイトへの手動デプロイ

**Deploy Test Site** workflowは、最新の `main` からMarklaneをビルドし、WordPressテストサイト（https://xs956904.xsrv.jp/wp-admin/）へ手動でデプロイする。push、PR、マージ、リリースでは自動実行しない。

このリポジトリの **Settings → Secrets and variables → Actions** に以下を登録する。

| 設定名 | 種別 | 内容 |
| --- | --- | --- |
| `TEST_SSH_PRIVATE_KEY` | Repository secret | XServerに登録した公開鍵に対応するSSH秘密鍵 |
| `TEST_SSH_KNOWN_HOSTS` | Repository secret | 独立した方法で検証したポート10022のSSHホスト鍵（例: `[hostname]:10022 ...`） |
| `TEST_SSH_TARGET` | Repository variable | `user@host:/absolute/path/wp-content/plugins/marklane` |

XServer側でSSHを有効化し、公開鍵を登録する。`TEST_SSH_KNOWN_HOSTS` の登録前に信頼できる方法でホスト鍵のfingerprintを確認し、未検証の `ssh-keyscan` 結果をそのまま信用しない。`TEST_SSH_TARGET` には、SSHで確認したWordPress設置先の**絶対パス**を指定する。テストサイトのURLだけではSSH接続先や設置パスは確定しない。

マージ後に **Actions → Deploy Test Site → Run workflow** を開き、`main` を選んで実行する。最新の `main` をチェックアウトし、Bunの依存とComposerの本番依存をインストールして `dist/marklane/` のみをビルドし、SSH（ポート10022）と `rsync` で転送する。`--delete` は使用せず、WordPressのデータベース・設定・プラグインの有効化状態は変更しない。デプロイしたGit commit SHAはActionのログで確認できる。タグ作成やバージョン更新は不要だが、テストデプロイ間でWordPress上の表示バージョンが変わらない場合がある。

デプロイ用の鍵はテスト環境だけに権限を限定する。初回実行前に接続先とSSH設定を確認し、転送後はテストサイトの管理画面でプラグインの動作を確認する。workflowの初回実行は、ファイルが `main` にマージされてから可能になる。

### WordPress.org Release
- GitHubリポジトリのシークレットに `SVN_USERNAME` と `SVN_PASSWORD` を登録する。
- `plugin-meta.json` の `version`、`marklane.php` の `Version:` と `MARKLANE_VERSION`、`readme.txt` の `Stable tag:` を同じ値にする。
- `Actions → Release → Run workflow` から `main` とバージョン（例: `2.0.0`）を指定して実行する。検証・タグ作成・GitHub Release・WordPress.org SVNデプロイまで一括で行う。従来のタグpushによる起動も利用可能。
- WordPress.org用のアイコンとスクリーンショットは `.wordpress-org/` で管理し、release workflowがSVNの `assets/` へ同期する。
- `.wordpress-org/` のみを更新する場合は `update-wordpress-org-assets.yml` でassetsだけを同期する。
- Live PreviewのBlueprintは `.wordpress-org/blueprints/blueprint.json` で管理する。アセット反映後にWordPress.orgのAdvanced ViewでTest Previewを確認し、問題がなければ公開設定を `public` に変更する。

## Related Files
- 参照順と優先順位: `docs/policy-index.yaml`
- 実装ルール: `docs/rules-coding.md`
- 現行仕様: `docs/project-spec.md`
- 実装構造: `ARCHITECTURE.md`
- 長期的な判断理由: `docs/project-history.md`
