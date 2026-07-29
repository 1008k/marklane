# Authorization Review Fixes Implementation Plan

**Goal:** 通常POSTで権限例外を安全な結果へ変換し、既存投稿を返す全経路で対象投稿権限を検証する。

**Architecture:** 管理画面では添付ファイル解決を既存の例外処理範囲へ含める。インポーターでは既存投稿の確定直後に投稿保存権限を検証し、`update_blocked` と `no_change` を含むすべての結果経路で同じ認可境界を通す。

**Tech Stack:** PHP 8.0+、WordPress 5.6+、PHPUnit。

## Global Constraints

- capability と nonce は副作用より前に検証する。
- WordPress標準APIを優先する。
- 対象外機能や依存は追加しない。

### Task 1: 回帰テスト

**Files:**
- Modify: `tests/AdminPageAuthorizationTest.php`
- Modify: `tests/AuthorizationIntegrationTest.php`

- [ ] 通常POST相当の処理で、読取権限のない添付ファイルが未捕捉例外にならず失敗結果へ変換されるテストを追加する。
- [ ] `update_blocked` と `no_change` の各経路で、対象投稿の `edit_post` 権限がなければ失敗するテストを追加する。
- [ ] 対象テストを実行し、現行実装で失敗することを確認する。

### Task 2: 最小修正

**Files:**
- Modify: `includes/class-admin-page.php`
- Modify: `includes/class-importer.php`

- [ ] 添付ファイル解決を `process_import_request()` の既存 `try` 範囲へ移す。
- [ ] `prepare_import_context_with_recovery()` の直後に `assert_can_save_post()` を実行する。
- [ ] リカバリー後に投稿マッピングが変わる経路を再検証するため、後段の投稿権限検証も維持する。
- [ ] 対象テストを再実行し、追加ケースが通ることを確認する。

### Task 3: 全体検証

**Files:**
- Verify only: repository-wide quality gates

- [ ] `composer check` を実行する。
- [ ] `composer build-dist` を実行する。
- [ ] `git diff --check` を実行する。
