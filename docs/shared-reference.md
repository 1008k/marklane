# Shared Reference

Marklane固有の仕様・設計・運用はこのリポジトリ内を正本とし、プロジェクト横断の共有ルール、Contribution基準、共有Skillだけを `1008k/shared-reference` から必要なときに参照します。共有ファイルはこのリポジトリへvendorコピーしません。

## 解決順

1. 利用可能なら `shared-reference-router` を使い、必要な共有文書またはSkillだけを参照する。
2. routerを利用できず、認証済みrepository readerでGitHubを読める場合は、正規 `1008k/shared-reference` の `main:shared-index.yaml` を入口に必要なファイルだけread-onlyで参照する。
3. どちらも利用できない場合はMarklane固有ルールだけで作業を続け、共有基準を推測・複製しない。

Contribution運用では中央リポジトリのルート `CONTRIBUTING.md` をbaselineとし、repo-local `CONTRIBUTING.md` にはMarklane固有の差分だけを記載します。

ローカルcheckoutを使う環境では `SHARED_REFERENCE_ROOT` を中央 `shared-reference` の参照先として利用して構いません。

## 責務

- `docs/rules-coding.md`、`docs/rules-ux.md`、`docs/rules-writing.md`、`CONTRIBUTING.md` はMarklane固有の入口と上書きを保持する。
- 共有ルールとMarklane固有ルールが競合する場合は、`docs/policy-index.yaml` の優先順位とMarklane固有文書を優先する。
- Marklane固有の仕様、互換性、公開仕様、保存形式、UI判断、開発・release条件を共有repoへ移さない。
- 共有ルールの更新確認、同期、Hook、CI、定期実行はこのリポジトリでは行わない。
- 共有側へ一般化できる改善が必要な場合は `1008k/shared-reference` 側で提案・変更する。
