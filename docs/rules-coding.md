# コーディングルール

この文書には中央 `shared-reference` のコーディング基準に対するMarklane固有の上書きだけを置きます。仕様判断は `docs/project-spec.md` が正本です。

## Marklane固有の実装判断
- WordPress管理画面内のインポーターとして実装し、既存の管理画面UI、権限、保存APIから外れない。
- WordPress標準APIを優先し、入力をsanitizeして出力をescapeする。capabilityとnonceは保存処理より前に検証する。
- 例外的なデータ型や環境への対応が複雑化する場合は、実利用上の必要性を見直し、既存データを壊さない範囲で対応対象を限定する。復元できない状態は変更前に検出して中断する。
- frontmatterの未定義値や曖昧な入力は黙って補完せず、エラーまたは警告として扱う。
- ホワイトリスト定義は保存時とDry Runで同じ判定ロジックを使う。
- バリデーション、Markdown変換、WordPress保存処理は責務を分け、Dry Runと本実行で同じサービス層を経由させる。

## Markdown / 保存仕様
- Extended Markdownは最小限、グループ化、オプトインを基本にする。
- `.marklane-callout`、種類別の `.marklane-callout-*`、`.marklane-callout__title` などのDOM/CSS hookを維持する。既存記事の旧形式も考慮する。
- テーマで対応できる見た目の調整は、プラグイン側の追加DOMや分岐を増やす前にCSS上書きで解決できるか確認する。
- `post_content` に独自wrapper HTMLを永続化しない。保存内容はできるだけ読みやすいMarkdown/HTMLに保ち、必要な表示拡張はフロントエンド側で補助する。

## 品質確認
- frontmatter解析、バリデーション、投稿マッピング、更新判定は自動テスト対象にする。
- 配布用バージョンは `plugin-meta.json` を正本とし、必要に応じて `tools/sync-plugin-meta.php` で同期してから配布物を作る。
