# Architecture

この文書は、実装済みのコード構造を短く把握するための補助文書です。仕様判断は `docs/project-spec.md`、実装ルールは `docs/rules-coding.md`、参照順と優先順位は `docs/policy-index.yaml` を参照してください。

## 1. エントリポイント
- `markdown-upload-importer.php` がプラグインの起点です
- Composer オートロードを読み込み、`includes/` 配下のクラスをロードします
- `plugins_loaded` で `mui_bootstrap()` を実行し、MIME type 許可、ホワイトリスト、管理画面向けサービス組み立てを行います
- `MUI_BUILD_VARIANT` が `pro` の場合だけ Pro 向けクラスを追加ロードします

## 2. 実行レイヤ
- UI レイヤ: `MUI_Admin_Page`, `MUI_Admin_Request`
- アプリケーションレイヤ: `MUI_Importer`, `MUI_Pro_Batch_Importer`
- 変換/検証レイヤ: `MUI_Frontmatter_Parser`, `MUI_Markdown_Converter`, `MUI_Validator`, `MUI_Meta_Validator`
- WordPress 永続化/解決レイヤ: `MUI_Post_Mapper`, `MUI_Meta_Persister`, `MUI_Media_Resolver`
- 監視/通知レイヤ: `MUI_Logger`

## 3. 標準フロー
1. 管理画面で Markdown ファイルまたは既存 attachment を受け付ける
2. `MUI_Frontmatter_Parser` が frontmatter と本文を抽出する
3. `MUI_Validator` と `MUI_Meta_Validator` が入力と保存可能範囲を検証する
4. `MUI_Markdown_Converter` が Markdown を HTML へ変換する
5. `MUI_Media_Resolver` が本文画像と `featuredImage` を同じ規則で解決する
6. `MUI_Post_Mapper` が WordPress 投稿データと taxonomy 反映内容へ写像する
7. `MUI_Importer` が Dry Run / 本実行、新規作成 / 更新、source hash 判定を制御する
8. `MUI_Meta_Persister` が attachment ID と import メタデータを保存する
9. `MUI_Logger` が結果、警告、失敗理由を管理画面表示向けに蓄積する

## 4. 主要責務
- `MUI_Importer`: フロー制御の中心。更新判定、保存順序、失敗時処理、Dry Run 判定を扱います
- `MUI_Post_Mapper`: frontmatter を WordPress 投稿配列と taxonomy 操作へ落とし込みます
- `MUI_Media_Resolver`: relative image と `featuredImage` の解決を一元化します
- `MUI_Validator`: 投稿タイプ、taxonomy、frontmatter、翻訳関連の整合を確認します
- `MUI_Meta_*`: frontmatter の `meta` に関する無料版 / Pro 版の制約差分と保存差分を吸収します

## 5. 境界方針
- WordPress 標準 API で進められる処理を優先し、独自実装は Markdown 解析、画像解決、frontmatter 検証の境界に寄せます
- 本文変換、入力検証、WordPress 保存、ログ管理を同じクラスへ混在させない方針です
- 無料版と Pro 版の差分は build variant と専用クラスで吸収し、共通フローは `MUI_Importer` 周辺に残します

## 6. 依存
- Composer 依存は `league/commonmark` と `symfony/yaml` が中心です
- テストは `phpunit/phpunit` を利用します
- 外部サービス通信は基本機能では持たず、WordPress / プラグイン連携は既存環境上で完結します

## 7. 補助文書との関係
- 仕様と受け入れ条件: `docs/project-spec.md`
- 実装判断: `docs/rules-coding.md`
- 文書表記: `docs/rules-writing.md`
- 重要な設計判断: `docs/adr/`

## 8. この文書の境界
- この文書は、現在のコード構造と責務分割を短く説明するためのものです。
- 実装ルール、品質方針、文書ルールはここへ重ねず、それぞれ `docs/rules-coding.md` と `docs/rules-writing.md` に置きます。
- 要件、成功条件、非目的は `docs/project-spec.md` の責務です。
- 判断理由や変更経緯は、必要に応じて `docs/adr/` に残します。
