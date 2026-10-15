# Project History

この文書には、将来の設計理解に必要な判断理由だけを短く残します。

日々の作業計画、調査経緯、レビュー履歴、完了報告はGitHub Issue / Pull Requestを正本とし、ここへ複製しません。現在有効な仕様・設計・運用は `docs/project-spec.md`、`ARCHITECTURE.md`、各ルール文書を正本とします。

独立したADRファイルは標準では作成しません。仕様や設計の正本文書だけでは「なぜこの判断になったか」が将来分かりにくくなる場合に限り追記します。

## 2026-10-15 未公開アドオンを本体に統合
- 判断: 開発中だったProアドオンの機能はMarklane本体に統合し、エディション分けや別配布を設けない。
- 理由: Proは一般公開しておらず、既存利用者向けの互換層を維持する必要がない一方、機能の二重実装や配布経路の分離が保守負担になるため。
- 経緯: [Issue #80](https://github.com/1008k/marklane/issues/80)、[PR #87](https://github.com/1008k/marklane/pull/87)。

## 2026-08-28 作業履歴をIssue / Pull Request中心へ整理
- 判断: 調査・未決事項はIssue、実施内容・差分・レビュー履歴はPull Requestを基本の記録先とし、作業trackと独立ADRを標準運用から外す。
- 理由: GitHub上の履歴とrepo内の作業記録を二重管理せず、現在有効な仕様と長期的な判断理由だけを文書として残すため。

## 2026-08-28 shared-referenceを中央参照へ移行
- 判断: 共有ルールとSkillはrepo内へvendorコピーせず、`shared-reference-router` を優先し、利用できない場合は認証済みrepository readerから `1008k/shared-reference` の `main` をread-only参照する。
- 理由: 各プロジェクトで共有ファイルの同期、lock、skill linkを保守せず、中央の正本を必要なときだけ参照するため。

## 2026-08-21 更新判定キーとMarkdownの正本
- 判断: 更新判定キーは通常 `slug + post_type`、Polylang連携時は `slug + post_type + lang` とする。元Markdownの正本はアップロード済み `.md` attachment とする。
- 判断: 投稿には `_marklane_markdown_attachment_id`、`_marklane_markdown_source_hash`、`_marklane_markdown_import_fingerprint`、`_marklane_markdown_imported_at` を保存する。source hashとimport fingerprintの両方が一致する場合は、`date_mode = current` を除き保存をスキップする。
- 理由: `slug` 単独の衝突を避けつつ、同じMarkdownでも保存結果へ影響する設定変更は再処理し、無関係な再保存は避けるため。
- 見直し条件: マルチサイト対応、別の主キー戦略、attachment以外を正本とする経路、fingerprint対象条件の追加が必要になった場合。
