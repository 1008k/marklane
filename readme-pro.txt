=== Markdown Upload Importer ===
Contributors: cck23
Tags: markdown, import, importer, yaml, frontmatter
Requires at least: 5.6
Tested up to: 6.9
Requires PHP: 8.0
Stable tag: 1.4.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Upload Markdown files to WordPress and import them as posts with YAML frontmatter, batch execution, and custom field support.

== Description ==

Markdown Upload Importer Pro extends the base importer for editors who manage larger Markdown publishing workflows inside WordPress.

In addition to the single-file import flow, Pro supports batch execution from the admin UI and frontmatter-based custom field import through `meta`.

Plugin page: [English](https://happas.jp/en/markdown-upload-importer/) | [Japanese](https://happas.jp/markdown-upload-importer/)

Development repository: https://github.com/1008k/markdown-upload-importer

Features:

* Import Markdown files into WordPress posts with YAML frontmatter
* Re-import and update existing posts instead of creating duplicates
* Preview the result before saving with Dry Run
* Apply categories, tags, excerpt, status, date, and other post settings from YAML frontmatter
* Save custom fields from frontmatter `meta`
* Run batch imports for multiple Markdown files from the admin UI
* Link multilingual posts with Polylang
* Resolve relative Markdown image paths and `featuredImage` against Media Library attachments
* Reuse Markdown files already stored in the Media Library
* Parse Markdown with `league/commonmark` using a CommonMark + GFM based converter

Custom field notes:

* Use `meta` in frontmatter, for example `meta: { lang: "ja" }`
* Meta keys are normalized with `sanitize_key()`
* Supported value types are `string`, `int`, `float`, `bool`, and `string[]`

== Installation ==

1. Upload the Pro plugin folder to `/wp-content/plugins/`.
2. Activate the plugin from the `Plugins` screen.
3. Open `Tools > Markdown Upload Importer`.
4. Upload Markdown files or select them from the Media Library.
5. Run a dry run to preview the result.
6. Run the import or batch import to create or update posts.

== Frequently Asked Questions ==

= How do I write custom fields in frontmatter? =

Use `meta`:

* `meta: { lang: "ja" }`
* `meta.subtitle: "Short summary"` expressed in YAML mapping form

= Does Pro support batch import? =

Yes.

Pro can process multiple Markdown files from the admin UI and report success, warnings, failures, and unchanged items per file.

= What value types are allowed in meta? =

These value types are supported:

* `string`
* `int`
* `float`
* `bool`
* `string[]`

Nested arrays and object-like structures are not supported in the current release.

== Changelog ==

= 1.4.1 =
* Improve existing-post lookup when Polylang is active.
* Show update lookup debug details in import results.
* Allow selecting Markdown and supporting images together from Media Library.
* Fix drag-and-drop multi-Markdown uploads for batch import.

= 1.4.0 =

* Allow uploading Markdown files together with supporting images.
* Support external `featuredImage` URLs.
* Allow importing Markdown even when YAML frontmatter is invalid.
* Improve admin result display and import stability.

= 1.3.1 =

* Fix Media Library Markdown uploads and improve log display.
* Continue import with a warning when Polylang is inactive.

= 1.3.0 =

* Accept arbitrary sanitizable meta keys in Pro custom field import.
* Show custom fields in Dry Run preview.

= 1.2.0 =

* Allow importing Markdown files without YAML frontmatter by deriving defaults from the filename and first H1.

= 1.1.0 =

* Add batch import foundations and frontmatter-based custom field import for Pro.
