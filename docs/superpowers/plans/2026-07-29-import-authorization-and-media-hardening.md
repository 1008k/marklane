# Import Authorization and Media Hardening Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Enforce WordPress object-specific capabilities for every import operation, constrain relative media paths to the Markdown source directory, and eliminate repeated repository-wide media scans.

**Architecture:** Add one stateless capability guard used by the admin request adapter, importer, and post mapper. Keep media lookup request-local by caching one attachment snapshot and one uploads basename index inside `Marklane_Media_Resolver`; reject unsafe paths before either fallback runs.

**Tech Stack:** WordPress 5.6+, PHP 8.0+, PHPUnit 9, PHPStan, WordPress Coding Standards 3.4.1.

## Global Constraints

- WordPress 5.6以上、PHP 8.0以上を維持する。
- 管理画面の入口条件である `edit_others_posts` と `upload_files` は維持する。
- WordPress標準APIと投稿タイプ・taxonomy固有のcapabilityを使用する。
- Dry Runと本実行で同じ権限判定を行う。
- basenameフォールバックと最適化後拡張子フォールバックは維持する。
- `.shared/` は変更しない。
- ユーザーから明示されていないためコミットは作成せず、各タスクをテストゲートで区切る。

---

## File Structure

- Create `includes/class-capability-guard.php`: object-specific WordPress capability assertions and safe public error messages.
- Modify `marklane.php`: load the guard before its consumers.
- Modify `includes/class-admin-page.php`: authorize requested attachments before reading their paths.
- Modify `includes/class-importer.php`: authorize the resolved post operation before term creation, attachment creation, or post persistence.
- Modify `includes/class-post-mapper.php`: authorize assignment for every requested taxonomy and management only when creating a missing term.
- Modify `includes/class-media-resolver.php`: validate relative paths and cache attachment/uploads indexes per resolver instance.
- Modify `tests/bootstrap.php`: deterministic capability, post-type, taxonomy, and query-count stubs.
- Create `tests/CapabilityGuardTest.php`: focused guard unit tests.
- Modify `tests/ImporterTest.php`, `tests/PostMapperTest.php`, `tests/AdminPageTest.php`, and `tests/MediaResolutionTest.php`: integration-level regressions.

### Task 1: Capability guard

**Files:**
- Create: `includes/class-capability-guard.php`
- Modify: `marklane.php`
- Modify: `tests/bootstrap.php`
- Create: `tests/CapabilityGuardTest.php`

**Interfaces:**
- Produces: `assert_can_save_post(array $post_data, ?WP_Post $existing_post): void`
- Produces: `assert_can_assign_terms(string $taxonomy): void`
- Produces: `assert_can_manage_terms(string $taxonomy): void`
- Produces: `assert_can_read_attachment(int $attachment_id): void`

- [ ] **Step 1: Add failing capability tests**

Cover these exact cases in `CapabilityGuardTest`: allowed draft creation, denied post-type `edit_posts`, denied existing `edit_post`, denied `publish_posts`, denied taxonomy `assign_terms`, denied taxonomy `manage_terms`, and denied attachment `read_post`. Configure `$GLOBALS['Marklane_test_capabilities']` as a map whose missing entries default to `true` so existing tests retain their current assumptions.

```php
$GLOBALS['Marklane_test_capabilities']['publish_posts'] = false;

$this->expectException(RuntimeException::class);
(new Marklane_Capability_Guard())->assert_can_save_post(
    array('post_type' => 'post', 'post_status' => 'publish'),
    null
);
```

- [ ] **Step 2: Run the focused test and confirm failure**

Run: `vendor/bin/phpunit tests/CapabilityGuardTest.php`

Expected: failure because `Marklane_Capability_Guard` does not exist.

- [ ] **Step 3: Implement the guard and test stubs**

Use `get_post_type_object()` and its `cap->edit_posts` / `cap->publish_posts`; use the `edit_post` meta capability with an existing post ID. Use `get_taxonomy()` and its `cap->assign_terms` / `cap->manage_terms`. Attachment access uses `current_user_can('read_post', $attachment_id)`. Missing objects or capability names fail closed with sanitized, non-path-bearing `RuntimeException` messages.

```php
public function assert_can_save_post(array $post_data, ?WP_Post $existing_post): void
{
    $post_type = isset($post_data['post_type']) ? sanitize_key((string) $post_data['post_type']) : 'post';
    $post_type_object = get_post_type_object($post_type);
    if (!is_object($post_type_object) || !isset($post_type_object->cap)) {
        throw new RuntimeException(__('You do not have permission to import this post type.', 'marklane'));
    }

    $can_edit = $existing_post instanceof WP_Post
        ? current_user_can('edit_post', (int) $existing_post->ID)
        : current_user_can((string) $post_type_object->cap->edit_posts);
    if (!$can_edit) {
        throw new RuntimeException(__('You do not have permission to save this post.', 'marklane'));
    }

    if (($post_data['post_status'] ?? 'draft') === 'publish'
        && !current_user_can((string) $post_type_object->cap->publish_posts)) {
        throw new RuntimeException(__('You do not have permission to publish this post.', 'marklane'));
    }
}
```

Load the new class in `marklane.php` before `class-post-mapper.php`. Add test stubs for `current_user_can`, `get_post_type_object`, and `get_taxonomy` only where absent.

- [ ] **Step 4: Run focused tests**

Run: `vendor/bin/phpunit tests/CapabilityGuardTest.php`

Expected: all guard tests pass.

### Task 2: Enforce post, taxonomy, and attachment authorization

**Files:**
- Modify: `includes/class-admin-page.php`
- Modify: `includes/class-importer.php`
- Modify: `includes/class-post-mapper.php`
- Modify: `tests/AdminPageTest.php`
- Modify: `tests/ImporterTest.php`
- Modify: `tests/PostMapperTest.php`

**Interfaces:**
- Consumes: all `Marklane_Capability_Guard` assertions from Task 1.
- Produces: identical permission behavior for Dry Run and real import.

- [ ] **Step 1: Add failing integration tests**

Add tests proving:

```php
// Existing post update is denied before wp_insert_post().
$GLOBALS['Marklane_test_capabilities']['edit_post:21'] = false;

// Dry Run cannot preview a publish operation the user cannot perform.
$GLOBALS['Marklane_test_capabilities']['publish_posts'] = false;

// Existing-term assignment needs assign_terms, while missing-term creation alone needs manage_terms.
$GLOBALS['Marklane_test_capabilities']['assign_categories'] = false;
$GLOBALS['Marklane_test_capabilities']['manage_categories'] = false;

// A forged attachment ID is rejected before get_attached_file() is used.
$GLOBALS['Marklane_test_capabilities']['read_post:55'] = false;
```

Assert failed results or `RuntimeException` as appropriate, and assert that post, term, attachment, and meta globals remain unchanged.

- [ ] **Step 2: Run focused tests and confirm failures**

Run: `vendor/bin/phpunit tests/AdminPageTest.php tests/ImporterTest.php tests/PostMapperTest.php`

Expected: the new denial cases fail because consumers do not call the guard.

- [ ] **Step 3: Wire authorization into consumers**

Give each consumer an optional guard constructor dependency that defaults to `new Marklane_Capability_Guard()` to preserve existing construction sites.

```php
$this->capability_guard->assert_can_save_post($mapping['post'], $context['existing_post']);
```

Call the post assertion immediately after mapping is available and before `resolve_terms()`. In `resolve_terms()`, call `assert_can_assign_terms()` once per requested taxonomy; call `assert_can_manage_terms()` only inside the missing-term creation branch, before the Dry Run warning or `wp_insert_term()`. In `get_requested_attachment()`, call `assert_can_read_attachment()` before `get_attached_file()`.

- [ ] **Step 4: Run focused tests**

Run: `vendor/bin/phpunit tests/CapabilityGuardTest.php tests/AdminPageTest.php tests/ImporterTest.php tests/PostMapperTest.php`

Expected: all authorization tests pass and existing importer behavior remains green.

### Task 3: Constrain relative media paths

**Files:**
- Modify: `includes/class-media-resolver.php`
- Modify: `tests/MediaResolutionTest.php`

**Interfaces:**
- Produces: `is_safe_relative_media_path(string $reference): bool`
- Produces: `is_path_within_directory(string $path, string $directory): bool`

- [ ] **Step 1: Add failing traversal tests**

Add cases for `../private/hero.jpg`, `..\\private\\hero.jpg`, `/absolute/hero.jpg`, `C:\\private\\hero.jpg`, and a symlink inside the source directory whose target is outside it. Assert none resolves to an attachment or invokes basename fallback. Retain a passing nested reference such as `images/hero.jpg`.

- [ ] **Step 2: Run the focused media tests and confirm failure**

Run: `vendor/bin/phpunit tests/MediaResolutionTest.php`

Expected: at least the parent-directory reference currently resolves outside the source directory.

- [ ] **Step 3: Implement lexical and realpath containment checks**

Before constructing `$candidate_path`, reject absolute, drive, UNC, and `..`-segment references. Resolve both base and candidate paths, normalize with `wp_normalize_path()`, apply Windows case folding when `DIRECTORY_SEPARATOR === '\\'`, and require the candidate to begin with `trailingslashit($real_base_dir)`. Return the existing unresolved shape and do not call either basename fallback for invalid paths.

```php
$segments = explode('/', str_replace('\\', '/', $reference));
if (in_array('..', $segments, true)) {
    return false;
}
```

- [ ] **Step 4: Run media tests**

Run: `vendor/bin/phpunit tests/MediaResolutionTest.php`

Expected: traversal cases are rejected; nested and basename fallback cases pass. Skip the symlink assertion only when the platform cannot create a symlink, while still running all lexical cases.

### Task 4: Cache media indexes per request

**Files:**
- Modify: `includes/class-media-resolver.php`
- Modify: `tests/bootstrap.php`
- Modify: `tests/MediaResolutionTest.php`

**Interfaces:**
- Produces: `get_attachment_index(): array`
- Produces: `get_upload_file_index(): array<string, array<int, string>>`
- Consumes: existing filename candidate ranking and directory match scoring.

- [ ] **Step 1: Add failing cache tests**

Count test `get_posts()` invocations through `$GLOBALS['Marklane_test_get_posts_call_count']`. Resolve multiple relative images with one resolver and assert the attachment index is built once. Verify the uploads basename index is initialized once and reused across missing-path lookups.

- [ ] **Step 2: Run the focused tests and confirm failure**

Run: `vendor/bin/phpunit tests/MediaResolutionTest.php`

Expected: `get_posts()` is called repeatedly and no uploads index property exists.

- [ ] **Step 3: Implement request-local indexes**

Replace the three attachment `get_posts(... posts_per_page => -1)` blocks with a nullable cached snapshot. Build the uploads index lazily with a single `RecursiveDirectoryIterator` traversal, keyed by lowercase basename. Preserve candidate filename rank, directory score, and lexical path tiebreaking when selecting among indexed candidates.

```php
private ?array $attachment_snapshot = null;
private ?array $upload_file_index = null;
```

Do not add persistent transients or object-cache entries.

- [ ] **Step 4: Run media and importer tests**

Run: `vendor/bin/phpunit tests/MediaResolutionTest.php tests/ImporterTest.php`

Expected: cache-count assertions and all existing resolution behavior pass.

### Task 5: Full validation and documentation reconciliation

**Files:**
- Modify only if required by behavior truth: `docs/project-spec.md`, `CONTRIBUTING.md`

**Interfaces:**
- Consumes: all preceding changes.
- Produces: release-ready working tree without commits.

- [ ] **Step 1: Reconcile canonical documentation**

Confirm the security section states both the importer entry capabilities and target-specific WordPress capabilities. Confirm relative media text says explicit paths stay inside the Markdown attachment directory while basename fallback may search uploads.

- [ ] **Step 2: Run the complete quality gate**

Run: `composer check`

Expected: PHPUnit passes, production and tools PHPCS pass, and PHPStan reports no errors.

- [ ] **Step 3: Build both distributables**

Run: `composer build-dist`

Expected: free and Pro distribution validation succeeds with the new guard included.

- [ ] **Step 4: Run final repository checks**

Run: `composer validate --strict`, `composer audit`, and `git diff --check`.

Expected: every command exits 0. Review `git status --short` and confirm only the pre-existing WPCS work, the approved design/plan documents, and this hardening implementation are modified.
