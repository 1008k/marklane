---
name: update-project-policy
description: Review or update a consumer repository's AGENTS.md and docs/policy-index.yaml against the shared agent operating model. Use only when the user explicitly asks to review, adopt, or update the shared project policy.
---

<!-- managed-by: shared-reference -->
<!-- source-repo: https://github.com/1008k/shared-reference -->
<!-- source-path: .agents/skills/update-project-policy/SKILL.md -->

# Update Project Policy

共有の読み順と文書責務を、各プロジェクトのローカル入口へ必要なときだけ反映するskillです。通常作業では実行せず、自動の鮮度確認や同期も行いません。

## 起動条件

利用者が共有ポリシーのレビュー、導入、更新を明示的に依頼した場合だけ使います。単に実装、レビュー、文書更新を依頼された場合は起動しません。

## モード

- 最初の呼び出しは、依頼文が `更新して`、`修正して`、`適用して` を含む場合も必ずreport-onlyです。ファイルを変更せず、更新候補を提示して停止します。
- applyモードへ進めるのは、利用者が提示済みの更新候補を確認した後、後続メッセージでその内容の適用を明示した場合だけです。最初の依頼に含まれる変更指示を事前承認として扱いません。
- report-onlyからapplyへ移る際は、利用者が確認した対象範囲を維持し、未提示の変更を追加しません。

## 確認するもの

1. `git status --short` と対象リポジトリのルート。
2. `AGENTS.md`、`docs/policy-index.yaml`、`docs/project-spec.md`、`README.md` の有無と役割。
3. `.shared/shared-reference.lock.yaml` と `.shared/shared-index.yaml` の有無。
4. `.shared/docs/agent-operating-model.md` の共有基準。
5. 関連ファイルの未コミット変更と、プロジェクト固有のルールや例外。

共有vendorが未導入なら通常更新は行わず、共有repoの `docs/install-in-project.md` にある初回導入が必要な対象として報告します。vendor導入済みのconsumerでは `.shared/docs/install-in-project.md` を参照できます。

## report-only

1. ローカル文書が担っている責務を特定する。
2. 共有基準と文章を完全一致させず、責務、読み順、参照切れ、優先順位を比較する。
   - `required_read_path` に、入口の `AGENTS.md` や参照ハブの `docs/policy-index.yaml` 自身が含まれていないことを確認する。
3. 維持するプロジェクト固有記述を明示する。
4. 追加、変更、削除の候補をファイル単位で示す。
5. 更新候補がなければ変更不要と報告して終了する。

report-onlyではファイル編集、共有repoのfetch、vendor同期、commit、pushを行いません。
更新候補を提示したらそこで停止し、利用者から後続の適用指示が来るまでapplyへ進みません。

## apply

1. report-onlyで確認した範囲だけを対象にする。
2. 関連ファイルに安全に統合できない未コミット変更があれば停止する。無関係な変更は巻き戻さない。
3. `AGENTS.md` は短い入口に保ち、詳細な読み順と優先順位は `docs/policy-index.yaml` に置く。
4. 存在しない文書への参照を追加しない。
5. プロジェクト固有の仕様、ルール、例外を共有基準で削除または上書きしない。
6. `.shared/` を直接編集しない。共有基準を変える必要があれば正本側の変更として切り分ける。
7. 参照先の存在と `git diff --check` を確認する。
8. 同じreport-only確認を再実行し、追加の更新候補がないことを確認する。

## 報告

- report-only: 更新候補、維持するローカル記述、変更不要、または初回導入が必要な状態を報告する。
- apply: 変更したローカルファイル、実施した確認、未実施の確認、残件を報告する。
- 自動同期や定期検知は提案しない。利用者が別途求めた場合だけ、既存の共有同期手順を案内する。
