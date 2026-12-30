# Contributing

Issue・Pull Request・レビュー・マージの共通基準は [共通 CONTRIBUTING.md](https://github.com/1008k/.github/blob/main/CONTRIBUTING.md) を参照する。プロジェクト固有のルールを優先する。 ユーザーの明示指示も優先する。

## Project-specific overrides

### Development Setup
- PHP依存は `composer install` でインストールする。
- ローカルの手動QAは任意のWordPress環境で行う。
- 対応バージョンと動作確認済みのWordPressバージョンは `plugin-meta.json` を参照する。WordPress・PHPのAPI互換性を維持し、ローカルQAで特定の旧バージョンを固定する必要はない。
- JavaScriptパッケージ管理は `Bun` を既定とするが、必要なら `npm` / `npx` に切り替えてよい。
- Mermaid・Temmlのローカルruntimeは `bun install --frozen-lockfile` 後に `bun run assets:sync` で各npmパッケージの `dist` から同期する。生成先の `assets/vendor/mermaid/` と `assets/vendor/temml.min.js` はGit管理しない。MermaidのES ModulesはサーバーのMIME設定への依存を減らすため、同期時に `.js` へ統一し、相対モジュール参照も変換・検証する。PHPUnitはフロントエンド依存のインストールなしで実行できる。

#### WordPress Integration

実WordPressでの検証は Actions の **WordPress Integration** を使用する。手動実行、PRの `integration-test` ラベル、Releaseから起動する。再実行はラベルを外して付け直す。通常のPR更新では起動しない。

GitHub標準ランナーの一時MySQL 8.4、WP-CLI、最低対応PHP、最新安定版WordPressを使用し、配布ZIPのインストール、事前確認、新規作成、更新、変更なし、分類・メタ保存、権限拒否、相対画像・アイキャッチ解決、Polylang翻訳連携を検証する。Plugin Checkは公式Actionを使わず、同じWordPress環境にインストールした配布ZIPをWP-CLIで検査する。従来どおり `mismatched_plugin_name` のみ除外し、ERRORは失敗、WARNINGはログに出力する。Plugin Checkの出力形式異常も失敗とする。ブラウザ操作、フロント側の表示、FIFU連携は別途実環境で確認する。

ローカルでも配布ZIPを生成し、使い捨てMySQLサービス（DB・ユーザー名 `wordpress`、パスワード `integration`）に対して `WP_TEST_DB_HOST=127.0.0.1:3306 bash tests/integration/run.sh` を実行できる。実行ごとに新しい空のDBを用意し、既存サイトのDBや前回のテストDBを再利用しない。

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
- WordPress.org の `readme.txt` 先頭タイトルは検索・訴求用の公開名として扱い、プラグインヘッダーの `Plugin Name: Marklane` と意図的に異なる。`mismatched_plugin_name` は WordPress Integrationで個別に許容し、警告解消だけを目的に両者を揃えない。
- `CHANGELOG.md` と `CHANGELOG.en.md` は共有ライティングルールに従う。変更を一律1行に制限せず、主要機能には短い見出しと利用者への効果を添えてよい。

### CI policy
- 本番依存のセキュリティ監査はPRごとには実行せず、リリース時の `composer audit:security` または必要な手動確認で実行する。
- ReleaseはWordPress Integrationを呼び出し、メタデータ検証、本番依存監査、配布物ビルド、Plugin Check、統合テストを実行する。公開ジョブは検証済みZIPをArtifactから取得し、再ビルドしない。
- 必要な場合は `CI` workflowを手動実行できる。
- Plugin CheckはWordPress IntegrationのWP-CLI環境を共有し、別のwp-env環境は構築しない。

### Lockfile maintenance
- 同一リポジトリ内のPRに `update-lockfile` ラベルを付けると、変更された `package.json` / `composer.json` に対応するlockfileを同期し、PRブランチへコミットする。Composerのラベル更新では依存全体を再解決するため差分を確認する。
- Composerの特定パッケージだけを更新する場合は **Actions → Update Lockfiles → Run workflow** をmainから実行し、対象ブランチとパッケージ名を指定する。
- 再実行はラベルを外して付け直す。botのpushでは通常のPR CIが起動しないため、最新コミットの確認後にReadyへ変更するか、必要なCIを手動実行する。mainへの直接更新とfork由来のPRは対象外とする。

### Versioning and release workflow
- パッチ、マイナー、メジャーの変更範囲に合わせてセマンティックバージョンを決める。
- `CHANGELOG.md` と `CHANGELOG.en.md` を共有ライティングルールに従って更新する。
- `plugin-meta.json` の `version` を更新し、`composer sync-meta` でプラグインヘッダーと `readme.txt` の `Stable tag` を同期する。
- `marklane.php` の `MARKLANE_VERSION` も同じバージョンに揃える。
- `readme.txt` の変更履歴は直近3バージョンまでに保ち、完全な履歴へのリンクを残す。
- PRの通常CIとWordPress Integrationで検証する。ローカルでは必要に応じて `composer check`、`composer build-dist`、`git diff --check` を実行する。
- 変更をコミットして `main` にマージした後、**Actions → Release → Run workflow** でブランチ `main` とバージョン（例: `2.0.0`）を指定して実行する。
- Release workflowはメタデータ検証、本番依存監査、配布物ビルド、Plugin Check・WordPress統合テストの成功後に同名タグを作成し、GitHub Release作成とWordPress.orgデプロイを続けて実行する。途中の検証が失敗した場合はタグを作成しない。
- タグが既にある場合は、最新 `main` と同一コミットを指している場合のみ手動再実行を許可する。タグの付け替えはしない。実行開始後に `main` が更新された場合は中止する。
- mainから到達可能なコミットへのセマンティックバージョンタグの手動pushでも同じRelease workflowが起動する。手動実行時のタグpushには `GITHUB_TOKEN` を使用するため、2回目のworkflowは起動しない。
- 同じ配布物をGitHub ReleaseとWordPress.orgの両方で使用し、重複ビルドを避ける。

### テストサイトへの手動デプロイ

**Deploy Test Site** workflowは、指定した同一リポジトリ内のブランチ（既定は `main`）からMarklaneをビルドし、WordPressテストサイト（https://xs956904.xsrv.jp/wp-admin/）へ手動でデプロイする。push、PR、マージ、リリースでは自動実行しない。

このリポジトリの **Settings → Secrets and variables → Actions** に以下を登録する。

| 設定名 | 種別 | 内容 |
| --- | --- | --- |
| `TEST_SSH_PRIVATE_KEY` | Repository secret | XServerに登録した公開鍵に対応するSSH秘密鍵 |
| `TEST_SSH_KNOWN_HOSTS` | Repository secret | 独立した方法で検証したポート10022のSSHホスト鍵（例: `[hostname]:10022 ...`） |
| `TEST_SSH_TARGET` | Repository variable | `user@host:/absolute/path/wp-content/plugins/marklane` |

XServer側でSSHを有効化し、公開鍵を登録する。`TEST_SSH_KNOWN_HOSTS` の登録前に信頼できる方法でホスト鍵のfingerprintを確認し、未検証の `ssh-keyscan` 結果をそのまま信用しない。`TEST_SSH_TARGET` には、SSHで確認したWordPress設置先の**絶対パス**を指定する。テストサイトのURLだけではSSH接続先や設置パスは確定しない。

**Actions → Deploy Test Site → Run workflow** を開き、workflow実行元は `main` のまま、入力欄 `branch` にデプロイ対象のブランチ名を指定する（既定は `main`、例: `feature/example`）。マージ前のブランチも指定できるが、ビルドとデプロイを実行するため、自分で確認した信頼できる同一リポジトリ内のブランチに限定する。指定ブランチが存在しない場合は失敗し、`main` にフォールバックしない。対象ブランチの最新コミットをチェックアウトし、Bunの依存とComposerの本番依存をインストールして `dist/marklane/` のみをビルドし、SSH（ポート10022）と `rsync` で転送する。`--delete` は使用せず、WordPressのデータベース・設定・プラグインの有効化状態は変更しない。デプロイしたGit commit SHAはActionのログで確認できる。タグ作成やバージョン更新は不要だが、テストデプロイ間でWordPress上の表示バージョンが変わらない場合がある。

デプロイ用の鍵はテスト環境だけに権限を限定する。初回実行前に接続先とSSH設定を確認し、転送後はテストサイトの管理画面でプラグインの動作を確認する。workflowの変更は、`main` にマージされてから利用できる。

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
