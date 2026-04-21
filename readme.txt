=== Marklane ===
Contributors: cck23
Tags: markdown, import, importer, yaml, frontmatter
Requires at least: 5.6
Tested up to: 6.9
Requires PHP: 8.1
Stable tag: 1.4.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Upload Markdown files to WordPress and import them as posts with or without YAML frontmatter.

== Description ==

Marklane is a Markdown Upload Importer plugin for editors who want to write locally in Markdown but publish through WordPress.

It lets you upload a single `.md` file, import it from the WordPress admin, and map YAML frontmatter into post fields and taxonomies. When frontmatter is omitted, it can derive a draft title and slug from the first H1 and filename.
If you enable `Ignore invalid frontmatter`, the plugin ignores only the invalid frontmatter keys and keeps the valid ones. If the YAML block itself is broken, it falls back to the filename and first H1 while keeping the selected post status and date options.

Plugin page: https://happas.jp/marklane/

Features:

* Upload Markdown files into WordPress and import them as posts
* Re-import and update existing posts instead of creating duplicates
* Preview the result before saving with Dry Run
* Apply categories, tags, excerpt, status, date, and other post settings from YAML frontmatter
* Link multilingual posts with Polylang
* Resolve relative Markdown image paths and `featuredImage` against Media Library attachments
* Reuse Markdown files already stored in the Media Library
* Parse Markdown with `league/commonmark` using a CommonMark + GFM based converter

For the most predictable image resolution behavior, it is recommended to disable WordPress's year/month based upload folders and to use fully unique filenames for Markdown files and image assets.

This plugin is best suited to workflows where:

* articles are written locally in Markdown
* WordPress is used as the publishing destination
* editors want to keep the import source file manageable inside WordPress
* repeated imports and post updates are part of the workflow

Known limitations:

* Imports one Markdown file at a time
* Does not save custom fields
* Does not create custom post types or taxonomy definitions
* Does not import ZIP archives
* Does not import through REST API or WP-CLI
* Does not download external image URLs automatically

== Installation ==

1. In the WordPress admin screen, go to `Plugins > Add New`.
2. Search for `Marklane`.
3. Click `Install Now`, then activate the plugin.
4. Open `Tools > Marklane`.
5. Upload a Markdown file or select one from the Media Library.
6. Run a dry run to preview the result.
7. Run the import to create or update the post.

If you prefer manual installation, upload the plugin folder to `/wp-content/plugins/` and activate it from the `Plugins` screen.

== Frequently Asked Questions ==

= What can I set with frontmatter? =

You can set values such as:

* `title`
* `slug`
* `postType`
* `excerpt`
* `status`
* `date`
* `category`
* `tags`
* `taxonomies`
* `featuredImage`
* `lang`
* `translations`

= Can it update an existing post? =

Yes.

The plugin matches an existing post by `slug + post_type`, or by `slug + post_type + lang` when Polylang is in use.

= What does Dry Run show? =

Dry Run shows the planned action before saving anything, including:

* whether the import will create a new post or update an existing one
* which existing post was matched
* taxonomy assignment results
* relative image and `featuredImage` resolution
* warnings and errors raised during the import

= How are images resolved? =

Relative image paths are resolved against Media Library images in the same directory as the selected Markdown attachment.
When Markdown and supporting images are uploaded together, the supporting images are stored as flat Media Library files, so nested folder paths are not preserved.

The `featuredImage` frontmatter field follows the same rule and sets the post thumbnail when the target image is already registered in the Media Library. If [FIFU](https://wordpress.org/plugins/featured-image-from-url/) is active, `featuredImage` can also point to an external URL.

For more predictable results, use fully unique filenames and, if possible, disable WordPress's year/month based upload folders before uploading the Markdown file and related images.

= Does it work with Polylang? =

Yes.

When Polylang is active, you can use `lang` and `translations` in frontmatter to connect translated posts.

= Does it import multiple files at once? =

No.

This plugin is intentionally focused on importing a single Markdown file at a time.

== For Developers ==

Marklane is designed to be extensible. Developers can use the following hooks to customize the import process:

= Action: marklane_importer_after_save_post =
`do_action( 'marklane_importer_after_save_post', $post_id, $extra_data, $attachment_id );`
Fired after a post has been saved or updated.
- `$post_id` (int): The ID of the saved post.
- `$extra_data` (array): Validated extension data returned by the active frontmatter validator.
- `$attachment_id` (int): The ID of the primary Markdown attachment in the Media Library.
Use this to persist custom fields, update SEO metadata, or trigger notifications.

= Filter: marklane_custom_processor =
`apply_filters( 'marklane_custom_processor', null, $importer );`
Allows replacing the default import controller. Return an object that implements the `process()` method. This can be used for batch processing or other custom execution flows.

= Filter: marklane_frontmatter_validator =
`apply_filters( 'marklane_frontmatter_validator', $validator );`
Allows developers to inject a custom validator for optional frontmatter extension data and return validated values as `extra_data`.

== Screenshots ==

1. Import screen with Markdown upload, Dry Run, and existing post update options.
2. Dry Run preview showing the planned action, taxonomy mapping, image resolution, and execution log.

== Changelog ==

= 1.4.3 =
* Add hooks for post-save processing, frontmatter extension, and custom execution flows.
* Accept `text/markdown` style MIME detection for Markdown uploads.
* Align PHP requirement metadata to 8.1 or later.

= 1.4.2 =
* Optimize admin assets and distribution packaging.

= 1.4.1 =
* Improve existing-post lookup when Polylang is active.
* Show update lookup debug details in import results.
* Allow selecting Markdown and supporting images together from Media Library.

= 1.4.0 =
* Allow uploading Markdown files together with supporting images.
* Support external `featuredImage` URLs.
* Allow importing Markdown even when YAML frontmatter is invalid.
* Improve admin result display and import stability.

= 1.3.1 =
* Fix Media Library Markdown uploads on WordPress 5.6 and improve import log display.

= 1.3.0 =
* Improve package metadata handling for distribution builds.

= 1.2.0 =
* Allow importing Markdown files without YAML frontmatter by deriving defaults from the filename and first H1.
* Reuse matching Markdown attachments by content hash instead of updating existing files in place.

= 1.1.0 =
* Change Dry Run from a checkbox option to a dedicated action button.

= 1.0.2 =
* Improve Plugin Check compatibility and initialize translation support.

= 1.0.1 =
* Improve Plugin Check compatibility for WordPress.org submission.

= 1.0.0 =
* First WordPress.org release with Markdown import, Dry Run, and Polylang support.

= 0.1.6 =
* Improve relative image and `featuredImage` resolution.

= 0.1.5 =
* Improve existing post update handling for Markdown attachments.

= 0.1.4 =
* Improve `date` handling for ISO 8601 values.

= 0.1.2 =
* Simplify frontmatter fields and improve preview behavior.

= 0.1.1 =
* Improve import preview clarity.

= 0.1.0 =
* Initial release
