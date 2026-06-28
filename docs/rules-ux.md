# UI/UXルール

この文書はMarklane固有のUI/UX判断と上書きだけを置く入口です。共通のUI/UXルールは `.agents/shared-rules/rules-ux.md` を先に参照してください。優先順位や静的に扱える項目は `docs/policy-index.yaml`、実装判断は `docs/rules-coding.md`、文書表記は `docs/rules-writing.md`、仕様は `docs/project-spec.md`、セットアップと運用は `README.md` を参照してください。

## 共有ルールとの関係
- `.agents/shared-rules/rules-ux.md` を基本方針として扱う。
- この文書は、MarklaneのWordPress管理画面UIとインポート体験に固有の上書きだけを置く。
- 共有管理ファイルは直接編集しない。変更が必要な場合は `scripts/propose-shared-rule-change.ps1` で共有repo側の正本編集へ進める。

## Marklane固有のUX方針
- 対象UIはWordPress管理画面内のインポーターとして扱い、WordPress管理画面の既存UI、文言、操作感から大きく外さない。
- 主要導線は、Markdownファイルの選択、Dry Run、結果確認、本実行の流れを迷わず進められることを優先する。
- Dry Runでは、本実行との差異が分かる情報を近くに表示し、ユーザーが保存前に判断できる状態にする。
- エラーや警告は、原因、対象ファイルまたはfrontmatter項目、次に取れる行動が分かる形で示す。
- 見た目の装飾より、既存記事を誤って変更しない安心感、結果の予測可能性、やり直しやすさを優先する。

## 表示拡張の扱い
- Extended Markdownやcalloutの見た目は、既存のDOM/CSS hookでテーマ側が調整できる余地を優先する。
- プラグイン側で新しいUI表現やHTML構造を増やす場合は、保存内容、既存テーマ、フロントエンド表示への影響を先に確認する。
