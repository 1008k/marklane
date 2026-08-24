# ADR 0001: 更新判定キーと Markdown の正本

## 状態
採用

## 背景
- このプラグインは、Markdown から WordPress 投稿を新規作成または更新します
- 再インポート時に別投稿を誤更新しないため、更新対象を一意に決める必要があります
- 同時に、どの Markdown が現在の投稿内容の根拠かを追跡できる必要があります

## 判断
- 更新判定キーは、通常は `slug + post_type`、Polylang 連携時は `slug + post_type + lang` とする
- 元 Markdown の正本は、アップロード済みの `.md` attachment とする
- 投稿には `_marklane_markdown_attachment_id`, `_marklane_markdown_source_hash`, `_marklane_markdown_import_fingerprint`, `_marklane_markdown_imported_at` を保存する
- `source_hash` は UTF-8 として読めたファイル全文を `LF` 正規化してから計算する
- import fingerprint は `source_hash` に加え、保存結果へ影響する post status / date mode、frontmatter recovery、Extended Markdown、Math、Polylang利用可否、明示した翻訳先の解決状態、fingerprint schema version を含めて計算する
- fingerprint schema version は、取り込み結果へ互換性のない変更を意図的に導入した場合だけ上げる
- 同一投稿で `source_hash` と import fingerprint の両方が前回値と一致する場合は保存をスキップし、「変更なし」として扱う
- `date_mode = current` は実行時刻自体が保存結果へ影響するため、fingerprint が一致しても保存をスキップしない

## 理由
- `slug` 単独では投稿タイプや言語差分を安全に区別できません
- attachment を正本にすると、管理画面運用と再インポートの追跡先が明確になります
- source hash だけで変更なしを判定すると、同じ Markdown でも管理画面の status / date / Markdown変換設定を変更した再取り込みが無視されます
- source hash と import fingerprint を併用すると、内容差分がない保存を避けつつ、保存結果へ影響する条件変更は再処理できます
- Polylang の利用可否や明示した翻訳先の解決状態が変わった場合も、同じ Markdown を再取り込みして翻訳同期を更新できる必要があります
- 通常のプラグインversionではなく専用のschema versionを使うことで、無関係なパッチ更新による不要な再取り込みを避けます

## 影響
- 同一キーの既存投稿が複数見つかった場合は、対象を特定できないためエラーになります
- `translations` は翻訳候補の補助情報であり、更新対象の主キーには使いません
- import fingerprint を持たない既存投稿は、同じ Markdown でも一度だけ通常の更新処理を行い、その後の取り込みから変更なし判定を利用します
- 取り込み後の追跡は attachment ID、source hash、import fingerprint に依存するため、関連メタの互換性変更は慎重に扱う必要があります
- source `.md` は通常の WordPress uploads attachment として保存し、Marklane 自身は追加のアクセス制御を行いません。機密原稿を扱うサイトでは、uploads / attachment URL の公開範囲をサイト側で管理する必要があります

## 見直し条件
- マルチサイト対応を追加する場合
- バッチインポートで別の主キー戦略が必要になった場合
- attachment 以外を正本とする再インポート経路を正式に導入する場合
- 外部連携により、保存結果へ影響する条件を import fingerprint に追加する必要が生じた場合
