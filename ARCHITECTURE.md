# Architecture

この文書は、実装済みのコード構造を短く把握するための補助文書です。仕様判断は `docs/project-spec.md`、実装ルールは `docs/rules-coding.md`、参照順と優先順位は `docs/policy-index.yaml` を参照してください。

## 1. エントリポイント
- `marklane.php` がプラグインの起点です
- Composer オートロードを読み込み、`includes/` 配下のクラスをロードします
- `plugins_loaded` で `marklane_bootstrap()` を実行し、MIME type 許可、ホワイトリスト、管理画面向けサービス組み立てを行います
- Pro アドオンは `pro/marklane-pro.php` を別エントリポイントに持ち、無料版本体の公開クラスと注入ポイントへ接続します

## 2. 実行レイヤ
- UI / 入力レイヤ: `Marklane_Admin_Page`, `Marklane_Admin_Request`, `Marklane_Markdown_Input`, `Marklane_External_Markdown_Input`
- アプリケーションレイヤ: `Marklane_Importer`
- 変換/検証レイヤ: `Marklane_Frontmatter_Parser`, `Marklane_Markdown_Converter`, `Marklane_Validator`, `Marklane_Frontmatter_Validator`
- WordPress永続化/解決レイヤ: `Marklane_Post_Mapper`, `Marklane_Media_Resolver`
- 監視/通知レイヤ: `Marklane_Logger`
- Pro拡張レイヤ: `Marklane_Pro_Meta_Validator`, `Marklane_Pro_Meta_Persister`, `Marklane_Pro_Batch_Importer`, `Marklane_Pro_Admin_Page`

## 3. 標準フロー
1. 管理画面で Markdown ファイルまたは既存 attachment を受け付ける
2. `Marklane_Admin_Request` がアップロード入力を `Marklane_Markdown_Input` へ正規化し、現行 importer 向けには互換用の uploaded-file 配列へ戻して渡す
3. `Marklane_Frontmatter_Parser` が frontmatter と本文を抽出する
4. `Marklane_Validator` が基本整合性を、注入された `Marklane_Frontmatter_Validator` が拡張データ（`meta`など）を検証する
5. `Marklane_Markdown_Converter` が Markdown を HTML へ変換する
6. `Marklane_Media_Resolver` が本文画像と `featuredImage` を同じ規則で解決する
7. `Marklane_Post_Mapper` が WordPress 投稿データと taxonomy 反映内容へ写像する
8. `Marklane_Importer` が Dry Run / 本実行、新規作成 / 更新、source hash 判定を制御する
9. 本実行では投稿・taxonomy・画像を保存し、必要に応じて importer へ注入された extra data persister を呼び出す
10. Markdown attachment ID、source hash、imported at を投稿メタへ保存する
11. `Marklane_Logger` が結果、警告、失敗理由を管理画面表示向けに蓄積する

## 4. 主要責務
- `Marklane_Admin_Request`: WordPress管理画面のrequest値を正規化し、アップロードされたMarkdownを `Marklane_Markdown_Input` として扱う
- `Marklane_Markdown_Input`: Markdown入力のファイル名・ローカルパス・付随メタデータを保持し、現行 importer の uploaded-file 配列契約との互換ブリッジを提供する
- `Marklane_External_Markdown_Input`: 外部から取得済みのMarkdown本文を一時ファイルへmaterializeし、`Marklane_Markdown_Input` を経由して現行 importer 互換payloadへ変換する
- `Marklane_Importer`: フロー制御の中心。更新判定、保存順序、失敗時処理、Dry Run 判定を扱います
- `Marklane_Post_Mapper`: frontmatter を WordPress 投稿配列と taxonomy 操作へ落とし込みます
- `Marklane_Media_Resolver`: relative image と `featuredImage` の解決を一元化します
- `Marklane_Validator`: 投稿タイプ、taxonomy、frontmatter、翻訳関連の整合を確認します
- `Marklane_Frontmatter_Validator`: frontmatter の拡張データ検証における注入ポイントです。無料版既定実装は Pro 専用キーを拒否します
- `Marklane_Pro_Meta_Validator`: Pro の `meta` / `taxonomies` を検証して `extra_data` へ変換します
- `Marklane_Pro_Meta_Persister`: importer へ callback として注入され、Pro の custom field を保存します
- `Marklane_Pro_Batch_Importer`: 共通 importer を複数入力に対して順番に呼び出します
- `Marklane_Pro_Admin_Page`: `Marklane_Admin_Page` を継承し、共通UIを維持したままバッチ実行へ差し替えます

## 5. 拡張ポイント
- `marklane_create_importer($frontmatter_validator, $extra_data_persister)`: frontmatter の追加検証と extra data 保存処理を依存注入するための組み立て関数です
- `marklane_disable_default_admin_page`: Pro など別実装が標準管理画面登録を抑止するための filter です
- `marklane_whitelist`: 保存対象 post type、taxonomy などの既定 whitelist を環境側で調整するための filter です
- `Marklane_Admin_Page` の protected extension methods: Pro は `get_ajax_action()`, `get_nonce_action()`, `is_custom_processor_active()`, `process_markdown_files()` などを override して共通UIを拡張します
- Markdown / 表示拡張ごとの filter は各 integration クラスに局所化し、必要な設定だけ差し替えられる構成です

## 6. 境界方針
- WordPress 標準 API で進められる処理を優先し、独自実装は Markdown 解析、画像解決、frontmatter 検証の境界に寄せます
- 管理画面以外の入力元を追加する場合も、Markdownをローカルファイルへmaterializeした段階で `Marklane_Markdown_Input` にそろえ、frontmatter解析や投稿更新ロジックを入力元ごとに複製しません
- 外部本文の一時ファイル化は `Marklane_External_Markdown_Input` に寄せ、uploaded-file互換payloadの組み立て規則は `Marklane_Markdown_Input` と共有します
- `Marklane_Importer::process()` の公開契約はuploaded-file配列のまま維持し、Importer内部では入口で `Marklane_Markdown_Input` へ正規化します。`to_uploaded_file()` へ戻すのは既存の入力検証、Media Resolver、attachment保存との互換境界に限定します。Importer自体の公開入力型変更は、外部入力機能を採用する段階で別変更として扱います
- 本文変換、入力検証、WordPress 保存、ログ管理を同じクラスへ混在させない方針です
- 無料版本体は Pro クラスを直接参照しません。Pro 側から無料版の公開クラス、依存注入ポイント、filter、protected extension methods を利用する一方向の依存を維持します
- Pro アドオンは無料版本体の共通フローを再利用し、独自ロジックだけを `pro/` 配下に持ちます
- 実装に存在しない hook を公開 API として文書化しません。新しい extension point を追加する場合は実装・テスト・文書を同時に更新します

## 7. 依存
- Composer 依存は `league/commonmark` と `symfony/yaml` が中心です
- テストは `phpunit/phpunit` を利用します
- 外部サービス通信は基本機能では持たず、WordPress / プラグイン連携は既存環境上で完結します

## 8. 補助文書との関係
- 仕様と受け入れ条件: `docs/project-spec.md`
- 実装判断: `docs/rules-coding.md`
- 文書表記: `docs/rules-writing.md`
- 長期的に必要な判断理由: `docs/project-history.md`
- 調査・未決事項・実施差分・レビュー履歴: GitHub Issue / Pull Request

## 9. この文書の境界
- この文書は、現在のコード構造と責務分割を短く説明するためのものです。
- 実装ルール、品質方針、文書ルールはここへ重ねず、それぞれ `docs/rules-coding.md` と `docs/rules-writing.md` に置きます。
- 要件、成功条件、非目的は `docs/project-spec.md` の責務です。
- 判断理由は、現在の正本文書だけでは将来理解しにくいものに限り `docs/project-history.md` に残します。日々の経緯やレビュー履歴はGitHub Issue / Pull Requestを正本とします。
