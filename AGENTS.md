# AGENTS.md

このファイルはエージェント向けの入口です。最初に `docs/policy-index.yaml` を読み、そこに定義された読み順、文書責務、優先順位に従ってください。

## Marklane固有の例外

- 対応環境は `WordPress 5.6+` / `PHP 8.0+` の単一サイトです。マルチサイトは対象外です。
- `blocks`、`block themes`、`interactivity api`、`wp-playground` などは、明示的な依頼がない限り対象外です。
- capability / nonce は早期検証し、WordPress標準APIを優先し、入力をsanitizeして出力をescapeします。
