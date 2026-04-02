=== Markdown Upload Importer ===
Contributors: cck23
Tags: markdown, import, importer, yaml, frontmatter
Requires at least: 5.6
Tested up to: 6.9
Requires PHP: 8.0
Stable tag: 0.1.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Import Markdown files into WordPress posts using YAML frontmatter.

== Description ==

Markdown Upload Importer lets editors import a single Markdown file into WordPress and map YAML frontmatter into post fields, taxonomies, and selected meta keys.

Relative Markdown image paths can be resolved against the selected Markdown attachment directory when the image files are already registered in the Media Library. The `featuredImage` frontmatter field uses the same rule to set the post thumbnail.

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/markdown-upload-importer` directory, or install the plugin through the WordPress plugins screen.
2. Activate the plugin through the WordPress plugins screen.
3. Open `Tools > Markdown Upload Importer`.

== Changelog ==

= 0.1.6 =
* Improved relative image and `featuredImage` resolution for cached imports, month-based uploads, and optimized image variants such as `avif` and `webp`.
* Aligned release packaging so GitHub Releases generate the canonical distributable zip.

= 0.1.5 =
* Fixed duplicate Markdown attachments when updating an existing post from a renamed `.md` file.
* Documented relative image resolution and `featuredImage` behavior.

= 0.1.4 =
* Fixed unquoted ISO 8601 `date` values such as `2026-03-27T18:45:00` so they import correctly.
* Clarified the accepted `date` formats in the documentation.

= 0.1.2 =
* Simplified frontmatter: `title` and `slug` are required; `excerpt`, `category`, and `date` are optional.
* Unified category and tag assignment to `category` and `tags`, with `date` now saved to the post timestamp.
* Added Polylang-aware language and translation preview plus frontmatter documentation updates.

= 0.1.1 =
* English source strings with Japanese translation files for localized admin UI and messages.
* Preview now clearly shows whether the import will create a new post or update an existing one.

= 0.1.0 =
* Initial release.
