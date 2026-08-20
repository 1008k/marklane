# Pro 実装設計メモ

この文書は `docs/pro-spec.md` を実装へ落とすための設計メモです。対象は第一期の Pro 機能である `バッチ処理` と `カスタムフィールド入力` です。

## 1. 設計方針
- 無料版のインポート処理を共通コアとし、Pro 独自のクラスを `pro/` 配下に隔離する
- 無料版本体から Pro 実装への直接参照は避け、管理画面の差し替えと importer 生成で分離する
- `meta`（カスタムフィールド）の検証と保存を、本体の投稿保存フローから分離する
- 任意の非 protected meta は事前 allowlist なしで扱い、WordPress / Marklane の内部 meta だけを既定で保護する
- WordPress.org 向け無料版配布物に Pro コードを一切含めない

## 2. 現状の責務と分離ポイント

### 2.1 構成の分け方
- 無料版の `Marklane_Importer`
  - frontmatter 検証、投稿保存、画像解決などの共通コア
- Pro 版の importer 生成
  - `Marklane_Pro_Meta_Validator` と persister を直接注入する
- Pro 版の管理画面差し替え
  - 同じ `Tools > Marklane` を Pro 画面に置き換える

## 3. クラス構成

```text
marklane.php       # 無料版本体（共通コア）
includes/
  class-validator.php
  class-post-mapper.php
  class-importer.php
  class-frontmatter-validator.php  # 無料版既定：meta を拒否する
  class-admin-page.php             # 無料版の単一ファイル画面
pro/
  marklane-pro.php # Proアドオンの起点。管理画面差し替えと importer 生成を担当
  includes/
    class-pro-admin-page.php       # Pro の管理画面。無料版と同じ slug を使う
    class-pro-meta-validator.php   # meta の型・key・protected meta 境界を検証する
    class-pro-meta-persister.php   # edit_post_meta 権限を確認して update_post_meta を実行する
    class-pro-batch-importer.php   # バッチ制御：Importer をループ実行
```

## 4. `meta`（カスタムフィールド）の処理フロー

### 4.1 検証：`Marklane_Pro_Meta_Validator`
- `Marklane_Frontmatter_Validator` を継承して実装
- `validate()` 内で `meta` キーを許可し、以下のルールで正規化する：
  - 各キーを `sanitize_key()` する
  - 任意の非 protected key は allowlist なしで許可する
  - `is_protected_meta()` が protected とする key、`_marklane_*`、`_thumbnail_id` は既定で拒否する
  - 特殊な環境で protected meta が必要な場合だけ `marklane_pro_allow_protected_meta_key` filter で key 単位に許可する
  - 値の型を `string | int | float | bool | string[]` に制限する
  - 配列は一次元の文字列リストとして扱う
- `marklane-pro.php` が Pro 用 importer の validator としてこのクラスを渡す

### 4.2 保存：`Marklane_Pro_Meta_Persister`
- Pro 用 importer に注入された persister から呼び出される
- 投稿 ID と meta key が確定した時点で `current_user_can('edit_post_meta', $post_id, $meta_key)` を検証する
- capability を満たした key だけ `update_post_meta()` で保存する
- protected meta を filter で明示許可していても、meta capability の検証は省略しない
- このクラス自体は無料版に依存せず、Pro 側で完結する

## 5. バッチインポートの設計

### 5.1 `Marklane_Pro_Batch_Importer`
- `Marklane_Importer` をコンストラクタで受け取る
- 管理画面から渡された複数ファイルをループし、1件ずつ `Importer::process()` を呼び出す
- 結果を集計し、成功/失敗/警告のカウントを含む配列を返す
- Pro 専用管理画面から直接呼び出される

## 6. 実装の境界判断（まとめ）

- **無料版**: 共通のインポートフロー、解析、画像解決、デフォルト検証、単一ファイル管理画面を担当
- **Pro版**: `extra_data` の検証、具体的な保存処理（meta）、複数ファイルのバッチ回し、同一 slug の管理画面差し替えを担当
- **meta 境界**: validator が key / value の妥当性と protected 判定、persister が投稿 ID に依存する capability 判定を担当する

この構成により、無料版は WordPress.org 向けに単一ファイル機能へ閉じたままにしつつ、Pro 版だけが追加の validator / persister / batch 画面を持てる。
