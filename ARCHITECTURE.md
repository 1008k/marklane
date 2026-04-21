# Architecture

この文書は、実装済みのコード構造を短く把握するための補助文書です。仕様判断は `docs/project-spec.md`、実装ルールは `docs/rules-coding.md`、参照順と優先順位は `docs/policy-index.yaml` を参照してください。

## 1. エントリポイント
- `marklane.php` がプラグインの起点です
- Composer オートロードを読み込み、`includes/` 配下のクラスをロードします
- `plugins_loaded` で `marklane_bootstrap()` を実行し、MIME type 許可、ホワイトリスト、管理画面向けサービス組み立てを行います
- Pro アドオンは `pro/marklane-pro.php` を別エントリポイントに持ち、無料版本体の拡張ポイントへ接続します

## 2. 実行レイヤ
- UI レイヤ: `Marklane_Admin_Page`, `Marklane_Admin_Request`
- アプリケーションレイヤ: `Marklane_Importer`
- 変換/検証レイヤ: `Marklane_Frontmatter_Parser`, `Marklane_Markdown_Converter`, `Marklane_Validator`, `Marklane_Frontmatter_Validator`
- WordPress永続化/解決レイヤ: `Marklane_Post_Mapper`, `Marklane_Media_Resolver`
- 監視/通知レイヤ: `Marklane_Logger`
- Pro拡張レイヤ: `Marklane_Pro_Meta_Validator`, `Marklane_Pro_Meta_Persister`, `Marklane_Pro_Batch_Importer`

## 3. 標準フロー
1. 管理画面で Markdown ファイルまたは既存 attachment を受け付ける
2. `Marklane_Frontmatter_Parser` が frontmatter と本文を抽出する
3. `Marklane_Validator` が基本整合性を、`Marklane_Frontmatter_Validator` が拡張データ（`meta`など）を検証する
4. `Marklane_Markdown_Converter` が Markdown を HTML へ変換する
5. `Marklane_Media_Resolver` が本文画像と `featuredImage` を同じ規則で解決する
6. `Marklane_Post_Mapper` が WordPress 投稿データと taxonomy 反映内容へ写像する
7. `Marklane_Importer` が Dry Run / 本実行、新規作成 / 更新、source hash 判定を制御する
8. 保存後に `do_action('marklane_importer_after_save_post', $post_id, $extra_data, $attachment_id)` を発火し、外部からの拡張を許可する
9. `Marklane_Logger` が結果、警告、失敗理由を管理画面表示向けに蓄積する

## 4. 主要責務
- `Marklane_Importer`: フロー制御の中心。更新判定、保存順序、失敗時処理、Dry Run 判定を扱います
- `Marklane_Post_Mapper`: frontmatter を WordPress 投稿配列と taxonomy 操作へ落とし込みます
- `Marklane_Media_Resolver`: relative image と `featuredImage` の解決を一元化します
- `Marklane_Validator`: 投稿タイプ、taxonomy、frontmatter、翻訳関連の整合を確認します
- `Marklane_Frontmatter_Validator`: frontmatter の拡張データ検証における正規の拡張ポイントです
- `Marklane_Pro_*`: Pro Add-on 側で `extra_data` の検証、保存、およびバッチ処理を Hook 経由で実装します

## 5. 拡張ポイント
- `marklane_frontmatter_validator`: `Marklane_Frontmatter_Validator` を差し替え、frontmatter の拡張データを検証して `extra_data` として返すための filter です
- `marklane_importer_after_save_post`: 投稿保存後に追加処理を差し込むための action です
- `marklane_custom_processor`: 標準の単一ファイル実行を差し替え、バッチ実行など別の処理器へ切り替えるための filter です

## 6. 境界方針
- WordPress 標準 API で進められる処理を優先し、独自実装は Markdown 解析、画像解決、frontmatter 検証の境界に寄せます
- 本文変換、入力検証、WordPress 保存、ログ管理を同じクラスへ混在させない方針です
- 無料版本体は Pro クラスを直接参照せず、Filter/Action ベースの拡張ポイントだけを公開します
- Pro アドオンは無料版本体の共通フローを再利用し、独自ロジックだけを `pro/` 配下に持ちます

## 7. 依存
- Composer 依存は `league/commonmark` と `symfony/yaml` が中心です
- テストは `phpunit/phpunit` を利用します
- 外部サービス通信は基本機能では持たず、WordPress / プラグイン連携は既存環境上で完結します

## 8. 補助文書との関係
- 仕様と受け入れ条件: `docs/project-spec.md`
- 実装判断: `docs/rules-coding.md`
- 文書表記: `docs/rules-writing.md`
- 重要な設計判断: `docs/adr/`

## 9. この文書の境界
- この文書は、現在のコード構造と責務分割を短く説明するためのものです。
- 実装ルール、品質方針、文書ルールはここへ重ねず、それぞれ `docs/rules-coding.md` と `docs/rules-writing.md` に置きます。
- 要件、成功条件、非目的は `docs/project-spec.md` の責務です。
- 判断理由や変更経緯は、必要に応じて `docs/adr/` に残します。
