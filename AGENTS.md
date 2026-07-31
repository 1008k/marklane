# AGENTS.md

このファイルはエージェント向けの入口です。最初に `docs/policy-index.yaml` を読み、参照順と優先順位を解決してください。固定的な基本情報は `docs/project-metadata.yaml`、仕様は `docs/project-spec.md`、実装判断は `docs/rules-coding.md`、UX判断は `docs/rules-ux.md`、文書表記は `docs/rules-writing.md` を参照してください。

## プロジェクト要約
- このリポジトリは `Marklane` という WordPressプラグインの実装と文書を管理します。
- 対象は、単一サイトのWordPress管理画面から使うMarkdownインポーターです。
- 互換性、依存、既定値は `docs/project-metadata.yaml` を正本とします。

## 共有ルール運用
- `.shared/` は `https://github.com/1008k/shared-reference.git` 由来の共有管理対象です。
- 共有管理ファイルは直接編集せず、変更提案は `scripts/propose-shared-reference-change.ps1` で共有repo側の正本へ送ってください。
- 共有参照を更新する場合は `scripts/sync-shared-reference.ps1` を使い、`.shared/shared-reference.lock.yaml` の参照commitと同期状態を保ってください。
- 共有skillや補助ツールの導入判断は `.shared/skills/skills-index.md` を入口にし、任意ツールがインストール済みとは仮定しません。必要な場合だけ `scripts/setup-agent-skill-links.ps1` でローカル探索先へのリンクを作ります。

## プロジェクト固有の注意
- 外部ガイダンスを参照する場合も、このプロジェクトの `WordPress 5.6+` と `PHP 8.0+` を優先します。
- `blocks`, `block themes`, `interactivity api`, `wp-playground` など対象外領域は、明示指示がない限り既定で採用しません。
- capability / nonceの早期検証、WordPress標準API優先、入力のsanitizeと出力のescapeは維持します。
