# Shared Reference

Marklane固有の仕様・設計・運用はこのリポジトリ内を正本とし、プロジェクト横断の共有ルール、Contribution基準、共有Skillだけを `1008k/shared-reference` から必要なときに参照します。共有ファイルをこのリポジトリへコピーしたり、プロジェクトごとのjunctionや同期処理を追加したりしません。

## 解決順

1. `AGENTS.md` と `docs/policy-index.yaml` を先に読む。
2. 共有ルール、Contribution基準、共有Skillが必要な場合は、利用可能なら `shared-reference-router` を使う。
3. routerを利用できなくても `SHARED_REFERENCE_ROOT` で中央checkoutを解決できる場合は、そのcheckoutから必要な文書やSkillだけを参照する。
4. routerと `SHARED_REFERENCE_ROOT` の両方を利用できず、認証済みrepository readerでprivate repositoryを読める場合は、正規 `1008k/shared-reference` の `main:shared-index.yaml` を入口に必要なファイルだけread-onlyで参照する。
5. いずれも利用できない場合はMarklane固有ルールだけで作業を続け、共有基準を推測・複製しない。

Contribution運用では中央リポジトリのルート `CONTRIBUTING.md` をbaselineとし、repo-local `CONTRIBUTING.md` にはMarklane固有の差分だけを記載します。

remote fallbackのためだけにclone、同期、junction、追加credential、network integrationを導入しません。generic web search、検索結果のコピー、任意fork、feature branchも中央正本の代わりにしません。

## 責務

- `docs/rules-coding.md`、`docs/rules-ux.md`、`docs/rules-writing.md`、`CONTRIBUTING.md` はMarklane固有の入口と上書きを保持する。
- ユーザーの明示指示、Marklane固有の `AGENTS.md`、仕様、ルール、Skillは中央基準より優先する。
- Marklane固有の仕様、互換性、公開仕様、保存形式、UI判断、開発・release条件を共有repoへ移さない。
- 共有ルールの更新確認、同期、Hook、CI、定期実行はこのリポジトリでは行わない。
- 共有側へ一般化できる改善が必要な場合は `1008k/shared-reference` 側で提案・変更する。
