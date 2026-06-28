# コーディングルール

この文書はMarklane固有の実装判断と上書きだけを置く入口です。共通の実装ルールは `.agents/shared-rules/rules-coding.md` を先に参照してください。優先順位や静的に扱える項目は `docs/policy-index.yaml`、仕様は `docs/project-spec.md`、文書表記は `docs/rules-writing.md`、UX判断は `docs/rules-ux.md`、セットアップと運用は `README.md` を参照してください。

## 共有ルールとの関係
- `.agents/shared-rules/rules-coding.md` を基本方針として扱う。
- この文書は、MarklaneのWordPressプラグイン実装に固有の互換性、セキュリティ、保存仕様、品質確認だけを上書きする。
- 共有管理ファイルは直接編集しない。変更が必要な場合は `scripts/propose-shared-rule-change.ps1` で共有repo側の正本編集へ進める。

## Marklane固有の前提
- 実装スタックは `PHP 8.0+`, `WordPress 5.6+`, `Composer` を前提にする。
- パーサー依存は `league/commonmark` と `symfony/yaml` を基本とする。
- 単一サイト前提で実装し、Multisite固有対応は明示要件がある場合だけ扱う。
- 仕様判断は `docs/project-spec.md` を優先し、日常運用は `README.md` に合わせる。

## WordPress / PHP実装ルール
- 管理画面入力は早い段階でcapabilityとnonceを検証する。
- バリデーション、Markdown変換、WordPress保存処理を同じクラスに詰め込まない。
- WordPressの既存APIで置き換えられる処理は独自実装しない。
- frontmatterの未定義値や曖昧な入力は黙って補完せず、エラーまたは警告として扱う。
- ホワイトリスト定義は1か所に集約し、保存時とDry Runで同じ判定ロジックを使う。
- HTML保存時はWordPress標準のサニタイズ関数を利用する。
- 失敗時のログは原因特定に必要な情報だけを残し、本文全文や秘密情報は出さない。

## Markdown / 保存仕様
- Extended Markdownは最小限、グループ化、オプトインを基本にする。
- `.marklane-callout`, `.marklane-callout__title`, `.marklane-callout-note`, `.marklane-callout-warning` など既存のDOM/CSS hookを互換性対象として扱う。
- テーマで対応できる見た目の調整は、プラグイン側の追加DOMや分岐を増やす前にCSS上書きで解決できるか確認する。
- `post_content` に独自wrapper HTMLを永続化しない。保存内容はできるだけ読みやすいMarkdown/HTMLに保ち、必要な表示拡張はフロントエンド側で補助する。

## テスト / 品質
- frontmatter解析、バリデーション、投稿マッピング、更新判定は自動テスト対象にする。
- Dry Runと本実行で判定差異が出ないよう、同じサービス層を経由させる。
- 配布用バージョンは `plugin-meta.json` を正本とし、必要に応じて `tools/sync-plugin-meta.php` で同期してから配布物を作る。
- changelog / release noteは、配布物の動作に関わる利用者向け変更だけを1行ずつ簡潔に記録する。
