# Pro 実装設計メモ

この文書は `docs/pro-spec.md` を実装へ落とすための設計メモです。対象は第一期の Pro 機能である `バッチ処理` と `カスタムフィールド入力` です。

## 1. 設計方針
- 無料版のインポート処理を共通コアとし、Pro 独自のクラスを `pro/` 配下に隔離する
- 無料版本体から Pro 実装への直接参照（`class_exists` を除く）や注入は行わない
- 拡張は WordPress 標準の Hook（Filter/Action）ベースで実現する
- `meta`（カスタムフィールド）の検証と保存を、本体の投稿保存フローから分離する
- WordPress.org 向け無料版配布物に Pro コードを一切含めない

## 2. 現状の責務と拡張ポイント

### 2.1 拡張ポイント
- `marklane_frontmatter_validator` (Filter)
  - `extra_data`（frontmatter 内の `meta`）の検証サービスを差し替えるポイント
- `marklane_importer_after_save_post` (Action)
  - 投稿保存完了後に発火するポイント。ここで `extra_data` を永続化する
- `marklane_custom_processor` (Filter)
  - 管理画面のアップロード処理自体をフックするポイント。バッチインポーターの差し込みに利用する

## 3. クラス構成

```text
marklane.php       # 無料版本体（共通コア）
includes/
  class-validator.php
  class-post-mapper.php
  class-importer.php
  class-frontmatter-validator.php  # 無料版既定：meta を拒否する
pro/
  marklane-pro.php # Proアドオンの起点。Hook への登録を担当
  includes/
    class-pro-meta-validator.php   # 基底を継承：meta を許可・正規化する
    class-pro-meta-persister.php   # 保存サービス：update_post_meta を実行
    class-pro-batch-importer.php   # バッチ制御：Importer をループ実行
```

## 4. `meta`（カスタムフィールド）の処理フロー

### 4.1 検証：`Marklane_Pro_Meta_Validator`
- `Marklane_Frontmatter_Validator` を継承して実装
- `validate()` 内で `meta` キーを許可し、以下のルールで正規化する：
  - 各キーを `sanitize_key()` する
  - 値の型を `string | int | float | bool | string[]` に制限する
  - 配列は一次元の文字列リストとして扱う
- `marklane-pro.php` が `marklane_frontmatter_validator` フィルターでこのクラスを返却する

### 4.2 保存：`Marklane_Pro_Meta_Persister`
- アクションフック `marklane_importer_after_save_post` に接続されたクロージャから呼び出される
- `update_post_meta()` を使って正規化済みデータを保存する
- このクラス自体は無料版に依存せず、Pro 側で完結する

## 5. バッチインポートの設計

### 5.1 `Marklane_Pro_Batch_Importer`
- `Marklane_Importer` をコンストラクタで受け取る
- 管理画面から渡された複数ファイルをループし、1件ずつ `Importer::process()` を呼び出す
- 結果を集計し、成功/失敗/警告のカウントを含む配列を返す
- `marklane_custom_processor` フィルター経由で管理画面コントローラへ注入される

## 6. 実装の境界判断（まとめ）

- **無料版**: 共通のインポートフロー、解析、画像解決、デフォルト検証、保存後のフック発火までを担当
- **Pro版**: 渡された `extra_data` の実際の中身の検証、具体的な保存処理（meta）、複数ファイルのバッチ回しを担当

この構成により、無料版は「何かが追加データとして渡される可能性」をフックとして公開するだけで、Pro 版の具体的な機能（カスタムフィールド保存やバッチ処理）については一切知る必要がなくなる。
