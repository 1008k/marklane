# AGENTS.md

このファイルはエージェント向けの入口です。最初に `docs/policy-index.yaml` を読み、そこに定義された読み順、文書責務、優先順位に従ってください。

共有ルールや共有Skillが必要な場合は、利用可能なら `shared-reference-router` を使います。routerを利用できなくても `SHARED_REFERENCE_ROOT` で中央checkoutを解決できる場合は、そこから必要な中央文書だけを参照します。どちらも利用できず、認証済みrepository readerで `1008k/shared-reference` を読める場合は、`main` の `shared-index.yaml` から必要な中央文書だけをread-onlyで参照します。いずれも利用できない場合はMarklane固有ルールだけで続行し、共有基準を推測・複製しません。

ユーザーの明示指示とMarklane固有の指示は、中央基準より優先します。

## Marklane固有の例外

- 対応環境は `WordPress 5.6+` / `PHP 8.0+` の単一サイトです。マルチサイトは対象外です。
- `blocks`、`block themes`、`interactivity api`、`wp-playground` などは、明示的な依頼がない限り対象外です。
- capability / nonce は早期検証し、WordPress標準APIを優先し、入力をsanitizeして出力をescapeします。
