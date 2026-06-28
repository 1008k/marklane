# AGENTS.md

このファイルはエージェント向けの入口です。最初に `docs/policy-index.yaml` を読み、参照順と優先順位を解決してください。固定的な基本情報は `docs/project-metadata.yaml`、実装判断は `docs/rules-coding.md`、UX判断は `docs/rules-ux.md`、無料版仕様は `docs/project-spec.md`、文書表記は `docs/rules-writing.md`、セットアップと運用は `README.md` を参照してください。README の日本語版が必要な場合は `README-ja.md` を参照してください。

## 読み順
- 1. `docs/policy-index.yaml`
- 2. `docs/project-metadata.yaml`
- 3. `docs/project-spec.md`
- 4. `docs/rules-coding.md`
- 5. `docs/rules-ux.md`
- 6. `docs/rules-writing.md`
- 7. `README.md`
- 8. `ARCHITECTURE.md`（実装構造が必要な場合）
- 9. `docs/adr/`（判断理由が必要な場合）
- 10. `README-ja.md`（必要な場合）

## プロジェクト要約
- このリポジトリは `Marklane` という WordPress プラグインの実装と文書を管理します。
- 無料版の仕様判断は `docs/project-spec.md` を正本とし、Pro 版の検討事項は `docs/pro-spec.md` を参照します。実装判断は `docs/rules-coding.md`、UX判断は `docs/rules-ux.md`、文書表記は `docs/rules-writing.md` を参照します。
- 対象ユーザー/対象範囲とセットアップは `README.md` を正本とします。日本語参照が必要な場合は `README-ja.md` を見ます。

## 既定案
- 想定対象は WordPress 管理画面から使うインポータープラグイン
- 実装スタックは `PHP 8.0+`, `WordPress 5.6+`, `Composer`
- パーサー依存は `league/commonmark` と `symfony/yaml`
- ホワイトリスト値はコード上の設定配列を既定とし、必要ならフィルターフックで上書きする
- 実行コマンドと開発用チェックは `CONTRIBUTING.md` の Development Setup / Quality Checks を参照する

## 補足
- `docs/policy-index.yaml` は参照ハブ、優先順位、機械可読な最小ポリシーの置き場です。
- `docs/project-metadata.yaml` はプロジェクト名、互換性、依存、既定値のような固定寄り情報を置きます。
- Markdown 文書は、理由、例外、具体例、長文説明の置き場です。
- ルールを追加する場合は、まず既存文書へ統合できないか確認し、重複を増やさないでください。

## 共有ルール運用
- `docs/integrations/`, `.agents/skills/`, `.agents/shared-rules/` は `https://github.com/1008k/agent-rules.git` 由来の共有管理対象です。
- 共有管理ファイルは直接編集せず、変更提案は `scripts/propose-shared-rule-change.ps1` で共有repo側の正本へ送ってください。
- 共有ルールを更新する場合は `scripts/sync-agent-rules.ps1` を使い、`.agents/shared-rules.lock.yaml` の参照commitと同期状態を保ってください。

## 外部ガイダンスの扱い
- `WordPress/agent-skills` を参照する場合は、`wp-plugin-development` のようなプラグイン実装に直接関係する内容だけを選択的に使う。
- 外部ガイダンスの互換性要件より、このプロジェクトの `WordPress 5.6+` と `PHP 8.0+` を優先する。
- `blocks`, `block themes`, `interactivity api`, `wp-playground` など本プロジェクトの対象外領域は、明示指示がない限り既定で採用しない。
- capability / nonce の早期検証、WordPress 標準 API 優先、入力の sanitize と出力の escape の徹底は、外部ガイダンスを参照しても維持する。

## エージェント向け最小ルール
- 詳細は `policy.agent_minimum_rules` と `policy.communication_defaults` を参照してください。
- 大きい変更では探索を先に行い、結論と短い計画を先に示します。
- WordPress 標準 API を優先し、境界が必要な処理だけ専用実装に分けます。

## 進め方の既定
- 詳細は `policy.decision_defaults` を参照してください。
- 仕様化前や不明点が多い段階では、`docs/initial-brief.md` を起点に不足要件を洗い出します。
- 正本として参照される文書や、他文書から参照されている項目を削除または変更する場合は、参照先と整合を取ります。

## 任意の拡張運用
- 詳細は `policy.extension_policy` を参照してください。
- MCP、サブエージェント、自動化などの拡張機能は、必要性がある場合に活用を検討してよいです。

## トークン効率（品質優先）
- 詳細は `policy.token_efficiency` を参照してください。
- 品質を落とさず、正本や関連度の高いファイルから読み始めます。

## 維持対象（プロジェクト固有）
- 主要ファイル: `README.md`, `README-ja.md`, `CONTRIBUTING.md`, `ARCHITECTURE.md`, `CHANGELOG.md`, `CHANGELOG-pro.md`, `docs/initial-brief.md`, `docs/project-spec.md`, `docs/pro-spec.md`, `docs/rules-coding.md`, `docs/rules-ux.md`, `docs/rules-writing.md`, `docs/policy-index.yaml`, `docs/project-metadata.yaml`, `docs/adr/`
- 重要な命名規則: `file_case は kebab-case`, `識別子の命名規則は採用言語に合わせて明記する`
- 互換性要件: `WordPress 5.6+`, `PHP 8.0+`, 単一サイト前提
