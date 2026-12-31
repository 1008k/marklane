=== Marklane - Batch Markdown Import for WordPress ===
Contributors: cck23
Tags: markdown, import, importer, frontmatter, posts
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 2.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Import and update multiple Markdown posts with frontmatter, custom fields, taxonomies, and Dry Run previews before saving.

== Description ==

Write in Markdown. Publish in WordPress.

Marklane imports Markdown files into WordPress with post settings, supported custom fields, and existing custom taxonomies. Preview changes with Dry Run before saving, skip unchanged posts on re-import, and store standard HTML without proprietary shortcodes. Content remains available if optional features or the plugin are disabled, although enhanced rendering may change.

= Import and manage your content =

* **Batch imports:** Import multiple Markdown files at once and review the result for each file.
* **Frontmatter:** Set titles, slugs, post types, status, dates, categories, tags, featured images, supported custom fields, and existing custom taxonomies.
* **Dry Run & safe updates:** Review planned changes, image matches, and warnings before saving. Unchanged posts are skipped when re-importing.
* **Markdown uploads:** Optionally store `.md` files in the Media Library and reuse them for future imports.
* **Image matching:** Resolve relative image paths and featured images against the Media Library.
* **Multilingual publishing:** Set post languages and link translations with Polylang.

= Frontmatter example =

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

Choose "Follow frontmatter" for post status to use the file's status. Plain Markdown without frontmatter is also supported.

= Optional enhancements =

* **Mermaid diagrams:** Display Mermaid diagrams on pages that contain them.
* **Callouts & details:** Render GitHub alerts, Zenn-style callouts, and collapsible `:::details` sections.
* **Link cards:** Turn standalone URLs and Markdown links into cards with page metadata and optional thumbnails (disabled by default).
* **Math formulas:** Render `$$...$$` display math as browser-native MathML.

Additional assets load only on pages that need them.

= Plugin integrations =

Marklane works without these optional plugins:

* **[Polylang](https://wordpress.org/plugins/polylang/):** Set languages with `lang`, link translations with `translations`, and match existing posts by language.
* **[Featured Image from URL (FIFU)](https://wordpress.org/plugins/featured-image-from-url/):** Use external URLs for `featuredImage` when FIFU is active.

Custom fields (`meta`) and custom taxonomies (`taxonomies`) use standard WordPress APIs rather than dedicated ACF or Pods integrations; support depends on storage formats and permissions. See the [official site](https://happas.jp/en/marklane/) for a product overview.

== Installation ==

1. Go to `Plugins > Add New` in WordPress admin and search for `Marklane`.
2. Click `Install Now`, then activate the plugin.
3. Open `Tools > Marklane`.
4. Drop Markdown files and related images into the dropzone, or click "Choose files". Use "Select from Media Library" to store and reuse source `.md` files in WordPress.
5. Choose post status and post date. Enable "Allow updating existing posts" in Advanced settings to update matching posts.
6. Run "Dry Run" to preview changes, then click "Import" and check the result for each file.

For manual installation, upload the plugin folder to `/wp-content/plugins/` and activate it from `Plugins`.

== Frequently Asked Questions ==

= Can I import several Markdown files at once? =

Yes. By default, each request accepts up to 50 `.md` files (5 MiB each) and reports per-file results. A failed item normally does not stop the rest. Local uploads also follow the PHP `max_file_uploads` limit (Markdown and images combined), shown in the file selection area.

= Do I need frontmatter? =

No. Plain Markdown imports as a draft using the first H1 or filename for the title and the filename for the slug.

= What fields does frontmatter support? =

`title`, `slug`, `postType`, `excerpt`, `status`, `date`, `category`, `tags`, `meta`, `taxonomies`, `featuredImage`, `lang`, and `translations`. `postType` defaults to `post` (public registered post types except attachments). `meta` supports permitted keys with scalar values or string arrays; `taxonomies` assigns terms in existing eligible taxonomies. See the [frontmatter reference](https://github.com/1008k/marklane#frontmatter-specifications) for details and the whitelist filter.

= Can it update existing posts and keep post dates? =

Yes. Enable "Allow updating existing posts" in Advanced settings. Matching uses `slug + post_type` (plus `lang` for Polylang-managed post types). Select "Current time (keep on update)" to preserve existing post dates on updates.

= What does Dry Run show? =

It previews the planned create/update action, matched post, taxonomy assignments, image resolution, warnings, and errors without creating or updating posts.

= Are uploaded Markdown files saved to the Media Library? =

Only when selected or uploaded through "Select from Media Library". Files picked or dropped locally are not stored in the Media Library. Uploaded `.md` file URLs follow your site's media access controls independently of post status.

= How are relative images resolved? =

Media Library Markdown checks its attachment directory first; local Markdown uses the expected uploads location, falling back to unique basename matches across uploads and the Media Library. Nested folder paths are not preserved on upload, so unique filenames and flat uploads are recommended.

= How do Mermaid, callouts, and math work? =

Enable each option in `Tools > Marklane`. Mermaid and math use bundled local renderers loaded only on pages containing matching blocks. Extended Markdown supports GitHub/Obsidian/GitLab alerts, Zenn-style `:::` callouts (normalized to blockquotes on import), and JS-free `:::details` blocks. Disabling Mermaid or math leaves standard code/text blocks intact.

= How do link cards work? =

Site administrators can enable Link cards in `Tools > Marklane` (off by default). A standalone HTTP(S) URL or plain-text Markdown link becomes a card with a title, description, domain and optional thumbnail. The visible label takes precedence unless it is the destination URL itself. Inline links, links in lists or blockquotes, image links and formatted labels remain unchanged. Existing public, unprotected posts are supported automatically.

Pages with eligible links make one asynchronous request to the same site's REST API. Only uncached metadata is fetched from linked sites, cached by URL for 30 days (one hour on failure), and shared across posts. Metadata is not embedded in page HTML, so expiry and disabling work with page caching; enabling may require refreshing the page cache. At most five uncached URLs are fetched per request; remaining links can be resolved on later visits.

No import-time requests, scheduled jobs, bulk operations or post metadata are involved. Saved content remains ordinary links; disabling the option or JavaScript restores ordinary links. Failed requests leave ordinary links.

New metadata requires cURL that pins the connection to a validated public IPv4 address. Public HTTPS thumbnails load directly in visitors' browsers with lazy loading and no-referrer; image hosts see visitors' IP addresses and control size and availability. Images are not stored in WordPress, and failed thumbnails are removed.

= Can I customize styles or enable CJK strong-emphasis compatibility? =

Yes. Override classes such as `.marklane-callout`, `.marklane-mermaid`, `.marklane-math`, and `.marklane-link-card` in your theme CSS. Advanced filters for CJK emphasis and extended Markdown profiles are documented in the [README](https://github.com/1008k/marklane#advanced-customization).

= Is Marklane free? =

Yes. All features are free. Optional support is welcome on [GitHub Sponsors](https://github.com/sponsors/1008k).

== Screenshots ==

1. Import screen with Markdown file selection, related image selection, post status options, Dry Run, and import controls.

== Changelog ==

= 2.1.0 =
* Add an optional setting to turn standalone URLs into cards with the linked page's title, description, and an optional thumbnail (disabled by default).
* Show the local upload file limit before selection and clarify errors when the limit is exceeded.
* Update the Markdown parser and related dependencies to address security advisories.
* Fix Markdown image resolution matching external image URLs or code examples.
* Improve frontmatter parsing and field validation.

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
