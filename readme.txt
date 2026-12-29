=== Marklane - Batch Markdown Import for WordPress ===
Contributors: cck23
Tags: markdown, import, importer, frontmatter, posts
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 2.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Import and update Markdown posts in batches with frontmatter, custom fields, Dry Run previews, and Media Library uploads.

== Description ==

Write in Markdown. Publish in WordPress.

Marklane imports Markdown files into WordPress, complete with post settings and supported custom fields. Import individual articles or entire batches, preview changes before saving, and update existing posts from your Markdown sources.

= Import and manage your content =

* **Batch imports:** Import multiple Markdown files at once and review the result for each file.
* **Frontmatter:** Set titles, slugs, post types, post status, publishing dates, categories, tags, featured images, supported custom fields, and existing custom taxonomies directly in your Markdown files.
* **Dry Run:** Review planned changes, image matches, and warnings before importing.
* **Update existing posts:** Re-import revised Markdown to keep your WordPress content in sync with your source files.
* **Markdown uploads:** Upload `.md` files directly to the WordPress Media Library and reuse them for future imports.
* **Image support:** Import related images and resolve relative image paths and featured images using the Media Library.
* **Multilingual publishing:** Set post languages and link translations with Polylang.

= Frontmatter example =

Keep your article and its WordPress post settings together in a single Markdown file:

    ---
    title: My first article
    slug: my-first-article
    status: draft
    category: [Technology]
    tags: [Markdown, WordPress]
    featuredImage: ./cover.jpg
    ---

    # My first article

    Write your article in Markdown.

Select "Follow frontmatter" for the post status to use the status in the file. You can also import plain Markdown without frontmatter.

= Bring your Markdown to life =

Enable optional features to enrich your published articles:

* **Mermaid diagrams:** Display flowcharts, sequence diagrams, and other Mermaid diagrams.
* **Callouts:** Highlight notes, tips, and warnings using familiar Markdown extensions, including GitHub alerts and Zenn-style callouts.
* **Collapsible sections:** Organize additional details into expandable blocks.
* **Link cards:** Optionally turn standalone URLs into cards with page metadata and optional thumbnails.
* **Math formulas:** Render display math written with `$$...$$`.

Additional rendering assets are loaded only on pages that need them.

= Plugin integrations =

Marklane works without these optional plugins:

* **[Polylang](https://wordpress.org/plugins/polylang/):** Set post languages with `lang` and link translated posts with `translations`. Existing-post matching includes the language for post types managed by Polylang.
* **[Featured Image from URL (FIFU)](https://wordpress.org/plugins/featured-image-from-url/):** Set external featured images using `featuredImage` when FIFU is active.

Custom fields and existing custom taxonomies use standard WordPress APIs. They are not dedicated ACF or Pods integrations; supported values depend on field storage formats and permissions.

Marklane is free, with all features available. See the [official guide](https://happas.jp/en/marklane/) for more examples and advanced configuration.

== Installation ==

1. In the WordPress admin screen, go to `Plugins > Add New`.
2. Search for `Marklane`.
3. Click `Install Now`, then activate the plugin.
4. Open `Tools > Marklane`.
5. Drop one or more local Markdown files into the dropzone or click "Choose files". To store source files in WordPress, open "Select from Media Library" and drag Markdown files into the Media Library to upload them, or select existing files. Locally selected Markdown files are not retained in the Media Library.
6. Select the post status and post date. To update existing posts, enable "Allow updating existing posts" in Advanced settings.
7. Run "Dry Run" to preview the result.
8. Click "Import" to create or update posts, then review the result for each file.

If you prefer manual installation, upload the plugin folder to `/wp-content/plugins/` and activate it from the `Plugins` screen.

== Frequently Asked Questions ==

= Can I import several Markdown files at once? =

Yes. Select multiple `.md` files and run Dry Run or Import. Marklane reports the result for each file. By default, each request can contain up to 50 Markdown files, each up to 5 MiB. A failed import normally does not stop the remaining files.

= Do I need frontmatter? =

No. Plain Markdown can be imported as a draft by default. Marklane uses the first H1 or filename as the title and derives the slug from the filename.

= What can I set with frontmatter? =

You can set values such as:

* `title` — Post title
* `slug` — Post slug
* `postType` — Post type
* `excerpt` — Post excerpt
* `status` — Draft or published status
* `date` — Publication date
* `category` — Categories
* `tags` — Tags
* `meta` — Supported custom fields
* `taxonomies` — Terms in existing custom taxonomies
* `featuredImage` — Featured image
* `lang` — Polylang language code
* `translations` — Polylang translation links

`postType` defaults to `post`. Public registered post types are allowed by default, except attachments. Site-specific overrides can be applied with the `marklane_whitelist` filter.
If `title` is omitted, Marklane uses the first H1 and then the filename. If `slug` is omitted, Marklane derives it from the filename.

The `meta` field accepts permitted keys with strings, numbers, booleans, or one-dimensional string arrays. The `taxonomies` field assigns terms in existing eligible taxonomies. Marklane does not create custom field definitions or new custom taxonomies.

For example, add the following entries inside your YAML frontmatter to set a custom field and assign custom taxonomy terms:

    meta:
      subtitle: "An introduction to Markdown"
    taxonomies:
      topic: [Writing, Publishing]

Use a permitted meta key and an existing custom taxonomy and terms registered on your site.

= Can it update an existing post? =

Yes. Enable "Allow updating existing posts" in Advanced settings. The plugin matches an existing post by `slug + post_type`, or by `slug + post_type + lang` for post types managed by Polylang.

= Can I keep the original post date when re-importing? =

Yes. Select "Current time (keep on update)" to use the import time for new posts and preserve existing post dates on updates. "Current time" replaces the date on both new posts and updates. "Follow frontmatter" uses the frontmatter `date` when specified; otherwise, WordPress handles the date.

= What does Dry Run show? =

Dry Run shows the planned action before saving anything, including:

* whether the import will create a new post or update an existing one
* which existing post was matched
* taxonomy assignment results
* relative image and `featuredImage` resolution
* warnings and errors raised during the import

= Can I upload Markdown files to the WordPress Media Library? =

Yes. Marklane adds support for `.md` uploads to the standard WordPress Media Library. You can upload Markdown from the Media Library itself or open it using "Select from Media Library" in Marklane and drag files into it. Saved Markdown files can be selected again for future imports. Selecting or dropping Markdown files directly into Marklane's import screen imports them without storing the source files in the Media Library. Uploaded source files may be publicly accessible depending on your site's media access settings, independently of the post's publication status.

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

Yes, optionally. Enable Mermaid rendering from `Tools > Marklane`, and Marklane will load the bundled Mermaid renderer only on front-end pages that contain `language-mermaid` code blocks. The renderer uses the locally bundled official Mermaid ESM runtime and loads diagram chunks on demand. The post content is still stored as a normal fenced code block, so disabling the option simply returns the front end to plain code blocks.

= Can it render GitHub alerts or Zenn-style callouts? =

Yes, optionally. Enable Extended Markdown from `Tools > Marklane`, and Marklane will render common callout syntax such as GitHub / Obsidian / GitLab blockquote alerts. Zenn / Docusaurus / Quarto `:::` callouts are normalized during import, then enhanced on the front end. `:::details` is rendered as a native collapsible details element without JavaScript. External embed syntax such as tweets or videos is not expanded; standalone URL link cards are a separate setting. Advanced sites can limit enabled normalization profiles with the `marklane_extended_markdown_profiles` filter.

= Can it render link cards? =

Enable Link cards in `Tools > Marklane` (site administrator only; disabled by default). Write a bare HTTP(S) URL on its own line, separated from other text by blank lines. Ordinary inline Markdown links remain unchanged. During Dry Run and import, Marklane requests the linked website to retrieve its title and description, with a maximum of five uncached URLs per request. Metadata is cached for up to 24 hours. If metadata is unavailable, new URLs stay as ordinary links and existing cards for unchanged URLs are kept. New metadata requires a cURL connection that can be pinned to a validated public IPv4 address. Public HTTPS thumbnails are loaded directly from external image providers by visitors' browsers, using lazy loading and a no-referrer policy on the standard front end. The image provider can see the visitor's IP address, and controls image size and availability. No images are downloaded to the WordPress server or stored in its Media Library. Disable and reimport to restore normal links.

= Can it render math formulas? =

Yes, optionally. Enable Math rendering from `Tools > Marklane`, and Marklane will render display formulas written as `$$...$$` only on front-end pages that contain math blocks. Inline math is not expanded. Under the hood, Marklane converts formulas to browser-native MathML with a bundled local renderer.

= Can my theme override these styles? =

Yes. Your theme can customize callouts, Mermaid diagrams, math blocks, and link cards using CSS. Callout colors can also be customized with variables such as `--marklane-callout-color-note`.

For styling examples and more information, see the [Marklane official guide](https://happas.jp/en/marklane/).

= Is Marklane free? =

Yes. Marklane is completely free, and all features are available without payment. If you find it useful, you can optionally [support its development on GitHub Sponsors](https://github.com/sponsors/1008k).

== Screenshots ==

1. Import screen with Markdown file selection, related image selection, post status options, Dry Run, and import controls.

== Changelog ==

= 2.1.0 =
* Add an optional setting to turn standalone URLs into cards with the linked page's title, description, and an optional thumbnail (disabled by default).
* Show the local upload file limit before selection and clarify errors when the limit is exceeded.
* Update the Markdown parser and related dependencies to address security advisories.
* Fix relative image resolution warning on external image URLs in mixed articles and matching image syntax inside code blocks or inline code.
* Fix empty frontmatter blocks swallowing horizontal rules in the body, and tighten validation for invalid frontmatter field types and deprecated subCategory.

= 2.0.4 =
* Fix Mermaid diagrams failing to render on servers without a MIME mapping for .mjs files.
* Fix Mermaid label colors being overridden by theme styles.
* Reduce layout shifts when default callout titles appear.
* Add a link to open Marklane from the Plugins screen.
* Update dependencies.

= 2.0.3 =
* Avoid unnecessary translation warnings in batch Dry Run and import results.
* Clarify documentation for optional plugin integrations.
* Test with WordPress 7.2.
* Update the Markdown parser to address a security vulnerability.
* Update Mermaid to 12.4.1.

For the complete release history, see the [Marklane changelog](https://happas.jp/en/marklane/changelog/).
