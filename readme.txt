=== Marklane - Batch Markdown Import for WordPress ===
Contributors: cck23
Tags: markdown, import, importer, frontmatter, posts
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 2.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Import and update Markdown posts in batches with frontmatter, custom fields, and Dry Run previews.

== Description ==

Write in Markdown. Publish in WordPress.

Marklane lets you import and update Markdown articles along with their post settings. Spend less time copying content and configuring posts, and more time writing.

= Import and manage your content =

* **Batch imports:** Import multiple Markdown files at once and review the result for each file.
* **Frontmatter:** Set titles, slugs, post types, publishing dates, categories, tags, featured images, supported custom fields, and existing custom taxonomies directly in your Markdown files.
* **Dry Run:** Preview planned changes before creating or updating posts.
* **Update existing posts:** Re-import revised Markdown to keep your WordPress content in sync with your source files.
* **Image support:** Import related images and resolve relative image paths and featured images using the Media Library.
* **Multilingual publishing:** Connect translated posts with Polylang.

= Bring your Markdown to life =

Enable optional features to enrich your published articles:

* **Mermaid diagrams:** Display flowcharts, sequence diagrams, and other Mermaid diagrams.
* **Callouts:** Highlight notes, tips, and warnings using familiar Markdown extensions, including GitHub alerts and Zenn-style callouts.
* **Collapsible sections:** Organize additional details into expandable blocks.
* **Math formulas:** Render display math written with `$$...$$`.

Additional rendering assets are loaded only on pages that need them.

Marklane is free, with all features available. Explore the [official guide](https://happas.jp/en/marklane/) for setup instructions and frontmatter examples.

== Installation ==

1. Search for Marklane in `Plugins > Add New`, install it, and activate it.
2. Open `Tools > Marklane`.
3. Drop one or more Markdown files into the import area, or select files.
4. Choose your post status and date. To update existing posts, enable "Allow updating existing posts" in Advanced settings.
5. Run Dry Run to preview the changes, then click Import.

== Frequently Asked Questions ==

= Do I need frontmatter? =

No. Marklane can import plain Markdown as a draft, using the first H1 or filename as the title. Add YAML frontmatter to manage post settings directly in your source files.

= Can I import several Markdown files at once? =

Yes. Select up to 50 Markdown files per request by default, with a maximum of 5 MiB per file. Review each file's result after Dry Run or Import.

= Can I update existing posts? =

Yes. Enable "Allow updating existing posts" in Advanced settings and re-import your Markdown. Marklane matches posts by slug and post type, and also by language when Polylang is active. You can preserve the original publication date when updating.

= Can I keep my original Markdown files in WordPress? =

Yes. Use "Select from Media Library" to upload or reuse source files. Local file selection and drag-and-drop import Markdown without storing the source file in the Media Library. Uploaded source files may be publicly accessible depending on your site's media access settings.

= Can I use images and featured images? =

Yes. Marklane resolves relative image paths using your WordPress uploads and Media Library. You can also set a featured image through frontmatter. External featured image URLs are supported when [FIFU](https://wordpress.org/plugins/featured-image-from-url/) is active. Uploading related images does not preserve their original folder structure.

= Can I customize the appearance of diagrams, callouts, and formulas? =

Yes. Your theme can customize their appearance with CSS. See the [official guide](https://happas.jp/en/marklane/) for styling examples and detailed configuration.

= Is Marklane free? =

Yes. All features are available for free. You can optionally [support development on GitHub Sponsors](https://github.com/sponsors/1008k).

== Screenshots ==

1. Import screen with Markdown upload, related image selection, post status options, Dry Run, and import controls.

== Changelog ==

= 2.0.1 =
* Update the YAML parser to address a security vulnerability.
* Compare the planned import with the current post so re-importing restores changes made in WordPress.
* Show the Import button after a batch dry run with both unchanged and new or updated posts.
* Clarify Japanese import labels and messages, including renaming Dry Run to 事前確認.
* Remove redundant text from the import completion actions.
* Load frontend rendering scripts without blocking HTML parsing.
* Remove duplicate post-lookup diagnostics from import results.
* Update the WordPress.org plugin icons.

= 2.0.0 =
* Import multiple Markdown files at once and review results for each file.
* Import supported custom fields and existing custom taxonomies from frontmatter.
* Improve callout presentation with GitHub Alerts-style callouts and English type labels.
* Update Mermaid to version 12 with revised rendering.
* Reduce distribution size by including only the necessary Mermaid files.
* Update the YAML parser to Symfony 7.4 LTS.
* Minimum requirements changed to WordPress 6.4+ and PHP 8.2+.

= 1.9.0 =
* Add Japanese translations for the admin interface and import results.
* Stop storing Markdown files selected through the dropzone in the Media Library. To retain the original file, open the Media Library with the dedicated button and upload it.
* Simplify admin settings and import result controls.
* Warn about unsupported `meta` fields while importing other content.

For the complete release history, see the [Marklane changelog](https://happas.jp/en/marklane/changelog/).
