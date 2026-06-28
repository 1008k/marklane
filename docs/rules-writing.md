# 文書表記ルール

この文書はMarklane固有の文書表記と公開物の上書きだけを置く入口です。共通の文書表記ルールは `.agents/shared-rules/rules-writing.md` を先に参照してください。優先順位や静的に扱える項目は `docs/policy-index.yaml`、実装判断は `docs/rules-coding.md`、UX判断は `docs/rules-ux.md`、仕様は `docs/project-spec.md`、セットアップと運用は `README.md` を参照してください。

## 共有ルールとの関係
- `.agents/shared-rules/rules-writing.md` を基本方針として扱う。
- この文書は、Marklaneの用語、公開文書、changelog / release noteの扱いだけを上書きする。
- 共有管理ファイルは直接編集しない。変更が必要な場合は `scripts/propose-shared-rule-change.ps1` で共有repo側の正本編集へ進める。

## Marklane固有の表記
- 和文中の英単語、英数字、記号の前後には、原則として半角スペースを入れない。
- 例: `AIエージェント`, `WordPressプラグイン`, `README.mdを参照する`, `frontmatterの値`
- コマンド、パス、設定キー、識別子、コード断片、複合英語の原表記は、必要に応じてバッククォートで囲んで保持する。
- 例: `composer install`, `docs/policy-index.yaml`, `post_type`, `feature flag`
- 同じ対象を指す語は、同一文書内と関連文書間で表記をそろえる。既存文書に正本となる表記がある場合は、それに合わせる。

## 文書更新
- 参照される文書を更新する場合は、参照元との整合も確認する。
- ルール追加時は、まず `docs/policy-index.yaml` や既存文書へ統合できないか確認し、説明が必要な部分だけを個別文書へ残す。
- 文書ルールは増やしすぎず、重複や矛盾があれば統合または削除する。

## Changelog / release note
- `CHANGELOG.md` やrelease noteは、配布物の動作に関わる利用者向け変更だけを記録する。
- 各項目は1行ずつ簡潔に書き、何が変わったかがすぐ分かる表現にする。
- 内部実装詳細、文書調整、理由説明、実装方針、内部事情は、利用者への影響を理解するために必要な場合を除き含めない。
