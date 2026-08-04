# Plugin Check CI Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add WordPress Plugin Check coverage for Marklane's built free distribution and strengthen the existing CI with strict Composer configuration validation.

**Architecture:** Keep Plugin Check in a dedicated workflow triggered by pull requests and pushes to `main`. Prepare the check target with Marklane's existing PHP/Composer toolchain and `tools/build-dist.php --variant=free`, then run `wordpress/plugin-check-action@v1` against `dist/marklane`. Add `composer validate --strict` to the existing CI job before dependency installation.

**Tech Stack:** GitHub Actions, Ubuntu latest, PHP 8.1, Composer v2, `wordpress/plugin-check-action@v1`, Marklane's PHP distribution builder.

## Global Constraints

- Marklane supports WordPress 5.6+ and PHP 8.0+.
- The free distribution must be built with `php tools/build-dist.php --variant=free`.
- The Plugin Check target is `dist/marklane`, not the repository root.
- Do not change release, deployment, metadata, or existing test behavior.
- Keep workflow permissions read-only.

---

### Task 1: Strengthen existing CI configuration validation

**Files:**
- Modify: `.github/workflows/ci.yml`

- [x] Add a `composer validate --strict` step after PHP setup and before dependency installation.
- [x] Preserve the existing PHP matrix, syntax lint, and `composer check` steps.

Expected step:

```yaml
      - name: Validate Composer configuration
        run: composer validate --strict
```

### Task 2: Add the WordPress Plugin Check workflow

**Files:**
- Create: `.github/workflows/plugin-check.yml`

- [x] Trigger on pull requests and pushes to `main`.
- [x] Set `contents: read` permissions and cancel superseded runs for the same ref.
- [x] Set up PHP 8.1 with the extensions used by Marklane's build workflow and Composer v2.
- [x] Install dependencies, build the free distribution, and verify the expected distribution files.
- [x] Run `wordpress/plugin-check-action@v1` with `build-dir: dist/marklane`.

Expected workflow shape:

```yaml
name: Plugin Check

on:
  pull_request:
  push:
    branches:
      - main

permissions:
  contents: read

jobs:
  plugin-check:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v5
      - uses: shivammathur/setup-php@v2
        with:
          php-version: "8.1"
          extensions: mbstring, dom, json, libxml, tokenizer, xml, xmlwriter, zip
          tools: composer:v2
      - run: composer install --prefer-dist --no-progress --no-interaction
      - run: php tools/build-dist.php --variant=free
      - uses: wordpress/plugin-check-action@v1
        with:
          build-dir: dist/marklane
```

### Task 3: Verify the workflow changes

**Files:**
- Test: `.github/workflows/ci.yml`
- Test: `.github/workflows/plugin-check.yml`

- [x] Confirm the diff only contains the requested workflow and plan changes.
- [x] Run `git diff --check`.
- [x] Run the local Composer configuration validation if the installed dependencies permit it.
- [x] Report the unavailable local `actionlint` command as an environment limitation; the GitHub-hosted action itself still requires a remote CI run.

### Task 4: Avoid duplicate CI runs for release tags

**Files:**
- Modify: `.github/workflows/ci.yml`

- [x] Restrict the general CI push trigger to `main`.
- [x] Preserve pull request validation and the independent release/deployment quality gates.

This prevents a semantic-version tag from starting the PHP matrix in addition to the release and WordPress.org workflows. Direct pushes to non-main branches remain covered when a pull request is opened.
