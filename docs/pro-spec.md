# Pro 版仕様メモ

この文書は `Marklane` の Pro 版を検討・設計するための仕様メモです。現行の無料版仕様は `docs/project-spec.md` を正本とし、この文書はその拡張方針だけを定義します。

実装済みの構造と拡張境界は `ARCHITECTURE.md` を参照します。

## この文書の位置づけ
- この文書は無料版の正本仕様を置き換えない
- 無料版と共通の挙動は `docs/project-spec.md` を参照する
- Pro 版で追加する対象範囲、制約、実装境界の候補を定義する
- 実装着手前に、ここで定義した項目を無料版仕様や README に反映するかを判断する

## 1. Pro 版の目的
- 運用者が複数の Markdown 記事をまとめて取り込み、投入作業の手間を減らせるようにする
- 標準投稿項目に加えて、許可されたカスタムフィールドへ frontmatter から値を保存できるようにする
- 無料版では扱わないカスタムタクソノミー割り当てを frontmatter から扱えるようにする
- 無料版の単一ファイル取り込みフローを壊さず、共通コアを保ったまま機能拡張する

## 2. Pro 版の対象機能

### 2.1 バッチ処理
- 複数の Markdown attachment を 1 回の実行で順番に処理できる
- 入力は WordPress 管理画面から行う
- 各記事は無料版と同じ単体インポートサービスを経由して処理する
- Dry Run と本実行の両方をサポートする
- 実行結果は記事ごとに成功 / 警告 / 失敗 / 変更なしを判別できる
- 一部の記事が失敗しても、既定では残りの処理を継続する
- 実行後に失敗記事だけを再実行できる余地を残す

### 2.2 カスタムフィールド入力
- frontmatter から WordPress の post meta へ値を保存できる
- Pro 版では `sanitize_key()` で正規化できる任意の非 protected meta key を保存できる
- WordPress の protected meta、`_marklane_*`、`_thumbnail_id` など内部管理用 meta は既定で拒否する
- protected meta を必要とする特殊な環境では `marklane_pro_allow_protected_meta_key` filter で key 単位に明示許可できる
- 実保存時は対象投稿・meta key に対する `edit_post_meta` capability を検証する
- 無料版の taxonomy / 標準投稿項目の保存ルールはそのまま維持する
- ACF 専用 UI やフィールド定義作成機能は提供しない
- Pro 版ではまず WordPress 標準の post meta 保存を対象とする
- Pro 機能は無料版本体へ同梱せず、別プラグインの add-on として提供する

### 2.3 カスタムタクソノミー入力
- frontmatter から `category` と `post_tag` 以外の既存カスタムタクソノミーへタームを割り当てできる
- Pro 版では `taxonomies` を `taxonomy => string[]` の連想配列として受け付ける
- 無料版では `taxonomies` をエラーとし、Pro 版のみがこの入力を受け付ける
- public かつ `show_ui` が有効な既存タクソノミーを既定の対象候補とする
- ターム解決は無料版の `category` / `tags` と同じく slug 優先、見つからない場合のみ名前の完全一致を試す

## 3. 非目的
- 無料版とは別の独立したインポート実装を持つこと
- ZIP 一括取り込み、REST API 取り込み、WP-CLI 取り込み
- ACF / SCF / Pods などのフィールド定義や管理画面を置き換えること
- カスタムフィールドの複雑な入れ子構造やリピーターを最初から全面対応すること

## 4. 配布とコードベース方針
- 単一リポジトリで無料版本体と Pro アドオンを管理する
- 無料版の共通ロジックは `includes/` 配下に集約し、Pro 固有コードは `pro/` 配下へ分離する
- Pro 版は無料版プラグインの拡張ポイントへフックする別プラグインとして実装する
- 無料版から Pro 版の実装へ直接依存しない依存方向を維持する
- WordPress.org 向け無料版配布物には Pro コードを同梱しない

## 5. バッチ処理仕様メモ

### 5.1 入力と実行単位
- 取り込み単位は Markdown attachment 1 件ごととする
- 1 回のバッチ実行では複数 attachment を順番に処理する
- 1 リクエストあたりの既定上限は 50 件とする
- 上限を超える入力は処理開始前に全体をエラーとし、一部だけを処理しない
- 上限は `marklane_pro_batch_max_files` filter でサイト要件に応じて変更できる
- 各 attachment の更新判定キーは無料版と同じく `slug + post_type`、Polylang 連携時は `slug + post_type + lang` とする

### 5.2 実行モード
- Dry Run では各記事の保存予定内容、警告、エラー、画像解決結果を一覧できる
- 本実行では各記事を独立して保存する
- 既定では「一部失敗で全体停止」は行わず、記事単位で結果を返す

### 5.3 失敗時の扱い
- frontmatter エラー、権限不足、meta key 不許可、保存失敗はその記事のみ失敗として記録する
- 他の記事処理は継続する
- 実行結果には、記事識別子、attachment ID、slug、post type、結果区分、メッセージを含める

## 6. カスタムフィールド仕様メモ

### 6.1 frontmatter 形式
- Pro 版では `meta` キーを追加候補とする
- `meta` は `meta_key => value` の連想配列とする
- `meta` が配列でない場合はエラーとする

### 6.2 許可する値型
- 第一期では `string`, `int`, `float`, `bool`, `string[]` を許可候補とする
- 配列は一次元の文字列配列のみを受け付ける
- オブジェクト相当の入れ子配列、多次元配列は未対応とする
- `string[]` は同一 key の複数 meta 行ではなく、単一の meta 値として保存する前提とする

### 6.3 保存ルール
- meta key は `sanitize_key()` で正規化できるものだけを保存する
- 正規化後に空になる meta key はエラーとする
- 任意の非 protected meta key は事前 allowlist なしで保存できる
- `is_protected_meta()` が protected と判定する key、`_marklane_*`、`_thumbnail_id` は既定でエラーとする
- `marklane_pro_allow_protected_meta_key` filter が明示的に許可した key は protected meta でも検証を通過できる
- filter で許可した場合を含め、本実行では `current_user_can('edit_post_meta', $post_id, $meta_key)` を満たす必要がある
- 値の型が許可範囲外の場合はエラーとする
- Dry Run と本実行で frontmatter の key / value 検証ロジックを共通利用する
- 投稿 ID が確定してから必要になる meta capability の検証は本実行時に行う
- 同一 `meta_key` を複数行で保存する形式は第一期では未対応とする

### 6.4 frontmatter 例
```yaml
---
title: "Sample Article"
slug: "sample-article"
postType: "post"
taxonomies:
  location:
    - "tokyo"
meta:
  subtitle: "Short summary"
  reading_time: 5
  is_featured: true
  related_codes:
    - "A-1"
    - "B-2"
---
```

## 7. 実装境界の指針
- 単体インポートの中心ロジックは無料版と共有する
- Pro 版のバッチ処理は、単体インポートサービスを複数件に対して実行するオーケストレーターとして実装する
- Pro 版の meta key / value 検証は Pro validator が担当し、実保存時の meta capability 検証と保存は Pro persister が担当する
- Pro 版の `taxonomies` も frontmatter 検証拡張として受け付け、共有 mapper へ受け渡す
- 無料版と Pro 版で判定差異が出ないよう、既存の Dry Run / 本実行サービス層を共通利用する

## 8. 未決事項
- バッチ UI をアップロード型にするか、メディアライブラリ複数選択型にするか
- バッチ結果の保持期間と再実行 UI の要否
- ACF など外部プラグイン連携を第何段階で扱うか
