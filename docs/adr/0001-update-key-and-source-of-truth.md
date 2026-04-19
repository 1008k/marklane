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
- 投稿には `_marklane_markdown_attachment_id`, `_marklane_markdown_source_hash`, `_marklane_markdown_imported_at` を保存する
- `source_hash` は UTF-8 として読めたファイル全文を `LF` 正規化してから計算する
- 同一投稿で `source_hash` が前回値と一致する場合は保存をスキップし、「変更なし」として扱う

## 理由
- `slug` 単独では投稿タイプや言語差分を安全に区別できません
- attachment を正本にすると、管理画面運用と再インポートの追跡先が明確になります
- source hash を併用すると、内容差分がない保存を避けられます

## 影響
- 同一キーの既存投稿が複数見つかった場合は、対象を特定できないためエラーになります
- `translations` は翻訳候補の補助情報であり、更新対象の主キーには使いません
- 取り込み後の追跡は attachment ID と hash に依存するため、関連メタの互換性変更は慎重に扱う必要があります

## 見直し条件
- マルチサイト対応を追加する場合
- バッチインポートで別の主キー戦略が必要になった場合
- attachment 以外を正本とする再インポート経路を正式に導入する場合
