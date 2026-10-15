=== Marklane - Publish Markdown without the post editor. ===
Contributors: cck23
Tags: markdown, import, importer, frontmatter, mermaid
Requires at least: 5.6
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 1.9.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn Markdown drafts into WordPress posts with titles, categories, images, and publish status set in one workflow—without opening the post editor.

== Description ==

Marklane keeps your writing in Markdown and handles the WordPress publishing details for you. Select a Markdown file, preview the planned changes, then create or update the post without opening the post editor.

Use **Dry Run** to check taxonomy assignment, image resolution, warnings, and errors before saving. **Re-import** the same source as your draft evolves; Marklane matches the existing post instead of creating a duplicate.

Use YAML frontmatter when you want control over the post. Marklane can apply the title, slug, post type, status, date, categories, tags, featured image, and Polylang language links in one import. When frontmatter is omitted, it derives the title from the first H1 or filename and the slug from the filename.

For the complete workflow and examples, see the [Marklane guide](https://happas.jp/en/marklane/).

Publish faster:

* **One-workflow post setup:** set the title, slug, status, date, categories, tags, featured image, and language links from Markdown frontmatter
* **Dry Run preview:** review the planned create/update action, taxonomy assignment, image resolution, warnings, and errors before saving
* **Safe re-imports:** update an existing post by slug instead of creating duplicates
* Media Library image resolution: resolve relative Markdown image paths and `featuredImage` against existing attachments
* Polylang support: connect translated posts from `lang` and `translations` frontmatter
* Markdown-first publishing: import prepared Markdown files from the WordPress admin

Optional enhancements:

* Mermaid rendering: turn ` ```mermaid ` code blocks into front-end diagrams when enabled
* Extended Markdown: render common callout syntax such as GitHub alerts and Zenn messages when enabled
* Math rendering: render `$$...$$` display formulas when enabled
* Light front-end loading: Mermaid and math assets load only on pages that contain matching content
* CommonMark + GFM conversion: parse Markdown with `league/commonmark`

Marklane is a good fit when:

* articles are written locally in Markdown
* WordPress is used as the publishing destination
* editors want to keep the source file manageable inside WordPress
* repeated imports and post updates are part of the workflow

Frontmatter quick reference:

Marklane reads YAML frontmatter at the top of the Markdown file. Common keys include:

* `title`
* `slug`
* `postType`
* `excerpt`
* `status`
* `date`
* `category`
* `tags`
* `featuredImage`
* `lang`
* `translations`

You can also import plain Markdown without frontmatter. Marklane creates a draft post, using the first H1 as its title (or the filename if there is no H1) and the filename as its slug.

For more frontmatter keys and examples, see the [frontmatter guide](https://happas.jp/en/marklane/#yaml-frontmatter-example).

== Installation ==

1. In the WordPress admin screen, go to `Plugins > Add New`.
2. Search for `Marklane`.
3. Click `Install Now`, then activate the plugin.
4. Open `Tools > Marklane`.
5. Drop a local Markdown file or click the dropzone to choose it from your device. Local Markdown is imported without being saved to the Media Library. Use "Select from Media Library" to upload and retain a source file in WordPress, or to select an existing one.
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
* `featuredImage`
* `lang`
* `translations`

`postType` defaults to `post`. Public registered post types are allowed by default, except attachments. Site-specific overrides can be applied with the `marklane_whitelist` filter.
If `title` is omitted, Marklane uses the first H1 and then the filename. If `slug` is omitted, Marklane derives it from the filename.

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

For a Markdown file selected from Media Library, relative image paths first look for Media Library images in that attachment's directory. Local Markdown imports have no saved Markdown attachment: image resolution uses the expected WordPress uploads location and falls back to matching basenames across uploads and the Media Library.
When Markdown and supporting images are uploaded together, the supporting images are stored as flat Media Library files, so nested folder paths are not preserved.

The `featuredImage` frontmatter field follows the same rule and sets the post thumbnail when the target image is already registered in the Media Library. If [FIFU](https://wordpress.org/plugins/featured-image-from-url/) is active, `featuredImage` can also point to an external URL.

For more predictable results, use fully unique filenames and, if possible, disable WordPress's year/month based upload folders before uploading the Markdown file and related images. This is recommended, not required; basename fallback can still resolve images when year/month folders are enabled.

= Can I enable Japanese strong-emphasis compatibility behavior? =

Yes. Marklane keeps `league/commonmark` as the Markdown converter and uses strict CommonMark behavior by default. If your Japanese writing workflow needs text such as `**「text」**続き` to render as strong text, enable the CJK compatibility pass:

`add_filter('marklane_enable_markdown_compatibility_preprocessing', '__return_true');`

Advanced sites can replace the matching pattern with the `marklane_markdown_compatibility_strong_boundary_pattern` filter. For example, use a custom pattern for Japanese quoted text followed by a letter or number.

= Can it render Mermaid diagrams? =

Yes, optionally.

Enable Mermaid rendering from `Tools > Marklane`, and Marklane will load the bundled Mermaid renderer only on front-end pages that contain `language-mermaid` code blocks. The renderer uses the locally bundled official Mermaid ESM runtime and loads diagram chunks on demand. The post content is still stored as a normal fenced code block, so disabling the option simply returns the front end to plain code blocks.

= Can it render GitHub alerts or Zenn-style callouts? =

Yes, optionally.

Enable Extended Markdown from `Tools > Marklane`, and Marklane will render common callout syntax such as GitHub / Obsidian / GitLab blockquote alerts. Zenn / Docusaurus / Quarto `:::` callouts are normalized during import, then enhanced on the front end. `:::details` is rendered as a native collapsible details element without JavaScript. External embed syntax such as tweets, cards, or videos is not expanded. Advanced sites can limit enabled normalization profiles with the `marklane_extended_markdown_profiles` filter.

= Can it render math formulas? =

Yes, optionally. Enable Math rendering from `Tools > Marklane`, and Marklane will render display formulas written as `$$...$$` only on front-end pages that contain math blocks. Inline math is not expanded. Under the hood, Marklane converts formulas to browser-native MathML with a bundled local renderer.

= Can my theme override these styles? =

Yes. Your theme can customize callouts, Mermaid diagrams, and math blocks using CSS. Callout colors can also be customized with variables such as `--marklane-callout-color-note`.

For styling examples and more information, see the [Marklane official guide](https://happas.jp/en/marklane/).

= Is Marklane free? =

Yes. Marklane is completely free, and all features are available without payment. If you find it useful, you can optionally [support its development on GitHub Sponsors](https://github.com/sponsors/1008k).

= Does it work with Polylang? =

Yes.

When Polylang is active, you can use `lang` and `translations` in frontmatter to connect translated posts.

== Screenshots ==

1. Import screen with Markdown upload, related image selection, post status options, Dry Run, and import controls.

== Changelog ==

= 2.0.0 =
* Import multiple Markdown files and review the results for each file.
* Import custom fields and custom taxonomies from frontmatter.
* Improve callout presentation with clearer visual and accessible type indicators.

= 1.9.0 =
* Add Japanese translations for the admin interface and import results.
* Add a dedicated Media Library button; Markdown imported through the dropzone is no longer added to the Media Library.
* Simplify admin settings and import result controls.
* Warn about unsupported `meta` fields while importing other content.

= 1.8.0 =
* Add an action to select another Markdown file after an import.
* Move less frequently used options into advanced settings.
* Load Mermaid on demand to reduce initial page loading.

= 1.7.0 =
* Strengthen file format and character encoding validation for Markdown imports.
* Reduce lookup overhead when re-importing posts on sites with large media libraries.
* Update imported posts when changes to import settings affect the result.
* Improve recovery when an import fails during saving.

For the complete release history, see the [Marklane changelog](https://happas.jp/en/marklane/changelog/).
