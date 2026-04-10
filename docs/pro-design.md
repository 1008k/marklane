# Pro 実装設計メモ

この文書は `docs/pro-spec.md` を実装へ落とすための設計メモです。対象は第一期の Pro 機能である `バッチ処理` と `カスタムフィールド入力` です。特にここでは `meta` バリデーションと保存責務の分割を定義します。

## 1. 設計方針
- 無料版の単体インポート処理はそのまま共通コアとして残す
- Pro 版は既存クラスを丸ごと置き換えず、差し替え可能な責務を追加する
- `meta` は taxonomy や post 本体とは別責務として扱う
- Dry Run と本実行で同じ `meta` 検証結果を使う
- 無料版から Pro 実装へ直接依存しない

## 2. 現状の責務整理

### 2.1 既存クラス
- `MUI_Validator`
  - frontmatter 全体の正規化とバリデーションを担当する
  - 現在は `meta` が存在すると例外にする
- `MUI_Post_Mapper`
  - frontmatter から `post` 配列、taxonomy slug、featured image を組み立てる
- `MUI_Importer`
  - 単体インポートの全体オーケストレーションを担当する
  - Markdown 解析、media 解決、taxonomy 解決、保存、Polylang 同期を持つ

### 2.2 問題点
- `meta` を `MUI_Validator` に直接埋め込むと、無料版と Pro 版の境界が曖昧になる
- `MUI_Importer::save_post()` に `meta` 保存ロジックを直接足すと、投稿保存と meta 保存の責務が混ざる
- バッチ処理を `MUI_Importer` に直接足すと、単体処理の責務が膨らむ

## 3. 目標構成

```text
markdown-upload-importer.php
includes/
  class-validator.php
  class-post-mapper.php
  class-importer.php
  class-meta-validator.php         # 新規: 共有拡張ポイント
  class-meta-persister.php         # 新規: 共有拡張ポイント
pro/
  includes/
    class-pro-meta-validator.php   # 新規: Proのmeta検証
    class-pro-meta-persister.php   # 新規: Proのmeta保存
    class-batch-importer.php       # 新規: 複数件オーケストレーター
```

共有側に「拡張ポイントの受け口」を置き、実際の Pro ロジックは `pro/` 配下へ置く構成を第一候補とします。

## 4. `meta` の責務分割

### 4.1 `MUI_Meta_Validator`
役割:
- frontmatter 内の `meta` を検証し、正規化済みデータへ変換する
- 許可された `meta_key` と許可された型だけを通す
- Dry Run と本実行で共通利用する

入出力:
- 入力: `array<string, mixed> $frontmatter`, `array<string, mixed> $whitelist`, `MUI_Logger $logger`
- 出力: `array<string, mixed>` の正規化済み meta 配列

設計:
- 共有側ではインターフェースまたは差し替え可能クラスとして定義する
- 無料版の既定実装は「`meta` が存在したら例外」のままにする
- Pro 版では `meta` を許可・正規化する実装を注入する

### 4.2 `MUI_Meta_Persister`
役割:
- 正規化済み `meta` を WordPress post meta へ保存する
- 保存前に既存の同一 key を上書きする
- 第一期では配列を単一 meta 値として保存する

入出力:
- 入力: `int $post_id`, `array<string, mixed> $meta`
- 出力: なし。失敗時は例外

設計:
- `save_post()` から切り離した専用サービスにする
- 無料版の既定実装は no-op とする
- Pro 版実装のみが `update_post_meta()` を呼ぶ

## 5. クラス設計

### 5.1 `MUI_Validator`
変更方針:
- `assert_meta_is_not_present()` を単独責務として残さず、`MUI_Meta_Validator` へ委譲する
- `validate()` の返却値へ `meta` キーを追加できるようにする

想定シグネチャ:
```php
public function __construct(?MUI_Meta_Validator $meta_validator = null)
```

処理イメージ:
```php
$normalized['meta'] = $this->meta_validator->validate($frontmatter, $whitelist, $logger);
```

無料版の既定:
- `MUI_Rejecting_Meta_Validator` を使い、`meta` があれば例外

Pro 版の既定:
- `MUI_Pro_Meta_Validator` を使い、`meta` を正規化

### 5.2 `MUI_Post_Mapper`
変更方針:
- taxonomy と post 本体の責務は維持する
- `meta` は post 配列に混ぜず、返却値の別キーとしてそのまま渡す

想定返却:
```php
array{
  post: array<string, mixed>,
  taxonomy_slugs: array<string, array<int, string>>,
  featured_image: string,
  meta: array<string, mixed>
}
```

理由:
- `post` 本体と `post_meta` は WordPress 上でも別ストレージであり、責務を分けた方が見通しが良い
- バッチ preview でも `meta` を独立表示しやすい

### 5.3 `MUI_Importer`
変更方針:
- constructor で `MUI_Meta_Persister` を受け取れるようにする
- `save_post()` の中で post 保存後に `meta_persister->persist()` を呼ぶ
- preview に `meta` を含める

想定シグネチャ:
```php
public function __construct(
    MUI_Frontmatter_Parser $parser,
    MUI_Markdown_Converter $converter,
    MUI_Validator $validator,
    MUI_Post_Mapper $mapper,
    array $whitelist,
    ?MUI_Media_Resolver $media_resolver = null,
    ?MUI_Meta_Persister $meta_persister = null
)
```

保存順:
1. `wp_insert_post()`
2. taxonomy 保存
3. featured image 保存
4. Pro の場合のみ meta 保存
5. `_mui_*` 管理 meta 保存

この順にする理由:
- post ID が必要
- taxonomy / featured image と同じトランザクション境界で扱いやすい
- `meta` 保存失敗時は import 全体を失敗として扱える

### 5.4 `MUI_Pro_Meta_Validator`
役割:
- `meta` が配列か確認する
- key を `sanitize_key()` で正規化する
- ホワイトリスト外 key を例外にする
- 値型を `string | int | float | bool | string[]` に制限する
- `string[]` は一次元・空文字なし・各要素文字列に正規化する

返却データ例:
```php
array(
    'subtitle' => 'Short summary',
    'reading_time' => 5,
    'is_featured' => true,
    'related_codes' => array('A-1', 'B-2'),
)
```

### 5.5 `MUI_Pro_Meta_Persister`
役割:
- 許可・正規化済み `meta` を実保存する
- `update_post_meta()` を使って key ごとに 1 件保存する
- 配列はそのまま単一値として保存する

保存ルール:
- 未指定 key は変更しない
- 指定済み key は毎回上書きする
- 同一 key の複数行保存は第一期では行わない

## 6. ホワイトリスト設計

現状:
```php
array(
  'post_types' => array(...),
  'taxonomies' => array(...),
)
```

拡張後:
```php
array(
  'post_types' => array(...),
  'taxonomies' => array(...),
  'meta_keys' => array(
    'post' => array('subtitle', 'reading_time', 'is_featured', 'related_codes'),
  ),
)
```

方針:
- `meta_keys` は post type ごとのホワイトリストにする
- 同じ key でも post type により許可可否を変えられるようにする
- フィルターフックは既存の `mui_whitelist` を拡張して使う

理由:
- `meta` は taxonomy より投稿タイプ依存が強い
- 将来 UI を持たせる場合もこの形の方が移行しやすい

## 7. バッチ処理との接続

### 7.1 `MUI_Pro_Batch_Importer`
役割:
- 複数 attachment または複数アップロードファイルを順番に `MUI_Importer::process()` へ渡す
- 各記事結果を集約する
- 既定では 1 件失敗しても継続する

設計方針:
- 単体処理は再利用し、batch 用に別の保存ロジックを持たない
- 戻り値は単体結果の配列をまとめた構造にする

想定返却:
```php
array(
    'success_count' => 3,
    'warning_count' => 1,
    'error_count' => 1,
    'results' => array(...),
)
```

## 8. Preview 設計
- Dry Run preview に `meta` を追加する
- 表示形式は `meta_key => value` の連想配列そのままを基本とする
- 配列値は JSON 表示で十分とし、第一期では専用 UI を作り込まない

preview 追加例:
```php
'meta' => $mapping['meta'],
```

## 9. 実装順
1. `whitelist` 構造を `meta_keys` 対応に拡張する
2. `MUI_Meta_Validator` と無料版既定実装を追加する
3. `MUI_Validator` を `meta` 委譲型へ変更する
4. `MUI_Post_Mapper` の返却へ `meta` を追加する
5. `MUI_Meta_Persister` と無料版 no-op 実装を追加する
6. `MUI_Importer` へ `meta_persister` 注入と preview 反映を追加する
7. `pro/` 側に `MUI_Pro_Meta_Validator` と `MUI_Pro_Meta_Persister` を追加する
8. その後に `MUI_Pro_Batch_Importer` を追加する

`meta` を先に入れてから batch を載せる理由は、単体 import のデータ契約を先に固定した方が batch 側の集約設計がぶれないためです。

## 10. テスト方針

追加対象:
- `meta` 未許可 key を弾くテスト
- `meta` の許可型だけ通るテスト
- `string[]` が単一 meta 値として渡るテスト
- Dry Run で `meta` preview が出るテスト
- 本実行で `update_post_meta()` が呼ばれるテスト
- batch 時に 1 件失敗しても継続するテスト

既存修正対象:
- `tests/ValidatorTest.php` の「`meta` は常に拒否」前提を、無料版既定実装のテストへ置き換える
- `tests/ImporterTest.php` に Pro 用の `meta` 保存ケースを追加する
