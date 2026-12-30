# Marklane

![Marklane: Batch Markdown import for WordPress](assets/banner.png)

<div align="center">

[English](README.md) | [日本語](README-ja.md)

[![WordPress 6.4+](https://img.shields.io/badge/WordPress-6.4%2B-blue.svg)](https://wordpress.org/)
[![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-purple.svg)](https://www.php.net/)
[![License: GPL-2.0-or-later](https://img.shields.io/badge/License-GPL--2.0--or--later-green.svg)](https://www.gnu.org/licenses/gpl-2.0.html)

</div>

**Import multiple Markdown articles into WordPress—with their post settings.**

`Marklane` turns Markdown files into WordPress posts, complete with publishing settings. Preview changes with Dry Run before saving, skip unchanged posts on re-import, and store standard HTML without proprietary shortcodes. Your content remains available if you disable optional features or the plugin, although enhanced rendering such as diagrams and formulas may change.

YAML frontmatter can set titles, post status, categories, images, **supported custom fields and existing custom taxonomies**. Use Markdown from your preferred editor or workflow without re-entering the same settings in WordPress.

Official site: <https://happas.jp/en/marklane/>

---

## Core Features

- **Batch import**: Process several Markdown files together and review individual outcomes. Single-file imports are supported too.
- **Frontmatter post settings**: Apply titles, slugs, post types, status, dates, categories, tags, featured images, supported custom fields, and existing custom taxonomies.
- **Dry Run preview**: Review planned post changes, taxonomy assignment, image resolution, warnings, and errors before saving.
- **Re-import updates**: Match existing posts by slug and relevant post context to update them.
- **Image matching**: Resolve relative image paths and featured images against the Media Library.
- **Multilingual publishing**: Set post languages and link translations with Polylang.

### Optional Enhancements

- **Mermaid Rendering**: Turn ` ```mermaid ` code blocks into diagrams on pages that contain them when enabled.
- **Extended Markdown**: Render common callout syntax such as GitHub alerts and Zenn messages when enabled.
- **Link cards**: Turn standalone URLs and Markdown links into cards with a title, description, and optional thumbnail when enabled (off by default).
- **Math Rendering**: Render `$$...$$` display formulas on pages that contain them when enabled.
- **Light Front-End Loading**: Extended Markdown, Mermaid, math, and link card assets are loaded only on pages that contain matching content.

## Plugin Integrations

These integrations are optional. Marklane works without either plugin.

- **[Polylang](https://wordpress.org/plugins/polylang/)**: Set the post language with `lang`, link translated posts with `translations`, and include the language in existing-post matching for post types managed by Polylang.
- **[Featured Image from URL (FIFU)](https://wordpress.org/plugins/featured-image-from-url/)**: Set an external featured image URL using `featuredImage` when FIFU is active.

Custom fields (`meta`) and existing custom taxonomies (`taxonomies`) use WordPress's standard APIs. This is not dedicated integration with ACF or Pods; support depends on the stored field format and permissions.

---

## Preview

![Marklane WordPress admin import screen with dropzone, post settings, Dry Run, and Import buttons](assets/admin-mockup.png)

---

## Installation

- **WordPress admin**: Go to `Plugins > Add New`, search for `Marklane`, click **Install Now**, and activate the plugin.
- **Manual ZIP install**: Download the latest release ZIP from [GitHub Releases](https://github.com/1008k/marklane/releases), upload it under `Plugins > Add New > Upload Plugin`, and activate it.

---

## Getting Started

1.  **Draft Your Content**: Create a Markdown file with YAML frontmatter, or write plain Markdown and let the plugin use the first H1 or, if absent, the filename without its extension as the title, and derive the slug from the filename.
2.  **Choose files**: Open `Tools > Marklane` and drop Markdown files and related images into the dropzone, or click **Choose files**. Use **Select from Media Library** to retain or reuse source Markdown in WordPress.
3.  **Choose post settings**: Select the post status and post date. To update an existing post, enable **Allow updating existing posts** in **Advanced settings**.
4.  **Dry Run**: Check the planned changes, image resolution, warnings, and errors before saving.
5.  **Import**: Create or update the posts with the selected settings.

By default, each request accepts up to 50 Markdown files (5 MiB each). Local uploads are also limited by PHP's `max_file_uploads`, counting Markdown files and related images together. The file selection area shows this upload limit.

Post date options:

| Option | New post | Existing post |
| --- | --- | --- |
| Follow frontmatter | `date` from frontmatter, if specified | `date` from frontmatter, if specified |
| Current time | Import time | Import time |
| Current time (keep on update) | Import time | Existing post date |

If **Follow frontmatter** is selected and `date` is omitted, Marklane leaves the date to WordPress. Post modification time is managed separately by WordPress.

If you enable `Ignore invalid frontmatter`, the plugin ignores only the invalid frontmatter keys and keeps the valid ones. If the YAML block itself is broken, it uses the first H1 or, if absent, the filename without its extension as the title, and derives the slug from the filename while keeping the selected post status and date options.

> **Source Markdown storage:** Markdown selected through the local file picker or dropped into Marklane is imported without creating a Media Library attachment. Keep your original `.md` file if you need to re-import it. To retain source Markdown in WordPress, explicitly upload or select it through **Select from Media Library**. Media Library files are subject to your site's uploads/CDN access controls; a draft post does not automatically restrict access to the `.md` URL.

### Frontmatter Example

```yaml
---
title: "Moonlit Garden Notes"     # Post Title
slug: "moonlit-garden-notes"      # Post Slug (Update Key)
postType: "post"                  # Post Type (post/page/custom)
excerpt: "Daily notes from garden." # Excerpt
status: "publish"                 # Post Status (publish/draft)
date: "2026-04-06T23:00:00+09:00" # Post Date (ISO 8601 etc)
category: ["Garden", "Journal"]   # Categories (Created if missing)
tags: ["Weekend", "Hobby"]        # Tags (Created if missing)
featuredImage: "./hero.jpg"       # Featured Image (Relative path or URL)
lang: "en"                        # Polylang Language Code
translations:
  ja: "moonlit-garden-notes-ja"   # Polylang Translation Links (Language: Slug)
---
```

## Frontmatter Specifications

| Key | Description | When omitted | Notes |
| :--- | :--- | :--- | :--- |
| `title` | Post title | First H1, then filename | Maps to `post_title`. |
| `slug` | Post slug | Derived from filename | Used as the primary key for updates. |
| `postType` | Post type | `post` | Public registered post types are allowed by default, except attachments. |
| `status` | Post status | `draft` | `draft` or `publish`. |
| `category` | Categories | Unchanged on updates | Array format. Created if missing. |
| `tags` | Tags | Not specified | Array format. Created if missing. |
| `featuredImage` | Featured Image | Not specified | Relative path, a Media Library URL, or an external URL when FIFU is active. |
| `excerpt` | Excerpt | Empty | Maps to `post_excerpt`. |
| `date` | Post Date | Not specified | ISO 8601 etc. Maps to `post_date`. |
| `lang` | Polylang Language | Not specified | Example: `en` |
| `translations` | Polylang Translations | Not specified | Mapping format: `Language: Slug`. |
| `meta` | Custom fields | Not specified | Associative array of scalar values or string lists. Protected keys are rejected by default. |
| `taxonomies` | Custom taxonomies | Not specified | Mapping format: `taxonomy: [term, ...]`. Existing public `show_ui` taxonomies only; use `category` and `tags` for built-in terms. |

Site-specific post type, taxonomy, and meta key allowances can be configured with the `marklane_whitelist` filter.

---

## Frequently Asked Questions

**Q: Can I repeatedly update a post while keeping it as a draft?**  
A: Yes. Enable **Allow updating existing posts** and select **Draft**, or set `status: draft` in frontmatter and select **Follow frontmatter**. You can re-import the same post before publishing.

**Q: Can I still import a file when the YAML frontmatter is broken?**  
A: Yes. Enable `Ignore invalid frontmatter` and the plugin will ignore only the failing frontmatter keys when possible. If the YAML block itself is broken, it uses the first H1 or, if absent, the filename without its extension as the title, and derives the slug from the filename while keeping the selected post status and date options.

**Q: What happens to existing images when I update a post?**  
A: Relative body image paths are resolved against existing Media Library attachments when a match is found. Some images may remain unresolved.

**Q: Can `featuredImage` use an external URL?**  
A: Yes, if [FIFU](https://wordpress.org/plugins/featured-image-from-url/) is active. Without FIFU, `featuredImage` must resolve to an existing Media Library attachment.

**Q: Image path resolution (replacement) is failing.**  
A: For Markdown selected from the Media Library, Marklane first checks the attachment's directory. For local Markdown, it uses the expected location under WordPress uploads. If no match is found, it falls back to matching filenames across uploads and the Media Library.

**Q: Can I upload `markdown.md` together with an `images/` subfolder and keep paths like `images/foo.jpg`?**  
A: Not through the drag-and-drop uploader. Supporting images uploaded together are flattened into Media Library files, so folder structures are not preserved. For local Markdown imports, the source `.md` is not stored: image resolution uses existing files under WordPress uploads. For Media Library imports, keeping the saved Markdown attachment and images together is most predictable.

**Q: Can it render Mermaid diagrams?**  
A: Yes, optionally. Enable Mermaid rendering from `Tools > Marklane`, and Marklane will load the diagram renderer only on front-end pages that contain `language-mermaid` code blocks. The post content is still stored as an ordinary fenced code block, so disabling the option simply returns the front end to plain code blocks.

**Q: Can it render GitHub alerts or Zenn-style callouts?**
A: Yes, optionally. Enable Extended Markdown from `Tools > Marklane`, and Marklane will render common callout syntax such as GitHub / Obsidian / GitLab blockquote alerts on front-end pages that contain callouts. Zenn / Docusaurus / Quarto `:::` callouts are normalized to GitHub-style blockquotes during import, then enhanced on the front end. External embed syntax such as tweets or videos is not expanded; link cards are a separate setting.

**Q: Can it render link cards?**
A: Enable Link cards in `Tools > Marklane` (site administrator only, off by default). Write a bare HTTP(S) URL or a Markdown link with a plain-text label on its own line, separated from other text by blank lines, to display a card with a title, description, domain and optional thumbnail. The visible link label takes precedence over the page title unless the label is the destination URL itself. Inline links, links in lists or blockquotes, image links and formatted labels remain unchanged. Dry Run and import request the linked website. To apply cards to existing posts, site administrators can select posts in the WordPress post list and run the Fetch link card metadata bulk action. It reuses already saved metadata; repeat the action to retrieve remaining links within the request limit. Metadata is cached and stored separately in post meta, with no changes to the saved ordinary anchors. JavaScript builds cards on the front end without further metadata requests. Turning off Link cards immediately restores ordinary links without reimporting; enabling it again restores cards where metadata is available. JavaScript or the plugin being disabled also leaves ordinary links. If metadata is unavailable, new URLs stay as ordinary links and existing cards for unchanged URLs are kept. New metadata requires a cURL connection that can be pinned to a validated public IPv4 address. Public HTTPS thumbnails from page metadata are loaded directly by visitors' browsers with lazy loading and a no-referrer policy on the standard front end. If a thumbnail fails to load, the image is removed while the card remains. No image is downloaded to the server or stored in the Media Library. The image host can see the visitor's IP address; the image size and availability depend on that host. Reimporting while Link cards is disabled removes the metadata for that post. Requests are limited to five uncached URLs per request, including batches and the post-list bulk action.

**Q: Can it render math formulas?**
A: Yes, optionally. Enable Math rendering from `Tools > Marklane`, and Marklane will render display formulas written as `$$...$$` only on front-end pages that contain math blocks. Inline math is not expanded. Under the hood, Marklane converts the formulas to browser-native MathML with a bundled local renderer.

**Q: Can my theme override these styles?**
A: Yes. Extended Markdown callouts, Mermaid rendering, math rendering, and link cards use ordinary HTML and CSS classes, so themes can override them with their own CSS. Marklane outputs classes such as `marklane-callout`, `marklane-mermaid`, `marklane-math`, and `marklane-link-card`. If your theme stylesheet loads after Marklane's stylesheet, the same selectors can override the defaults. Otherwise, use a more specific selector such as `.entry-content .marklane-callout`.

---

## Image Handling Notes

To ensure the most reliable operation, we recommend the following:

*   **Unique Filenames**: Use unique filenames (basenames) for your images and Markdown files to prevent ambiguity during resolution.
*   **Media Library Settings**: We recommend **disabling** the "Organize my uploads into month- and year-based folders" option in WordPress **Settings > Media** for the most predictable relative image resolution. If it remains enabled, Marklane can still fall back to unique basename matches across uploads and the Media Library.
*   **No Folder Preservation on Upload**: Dragging Markdown and supporting images together is supported for convenience, but uploaded images are stored as flat Media Library files. Nested folder paths such as `images/foo.jpg` are not recreated automatically.

## Advanced Customization

The sections below are optional. Use them only when you need compatibility tuning or theme-level styling.

### Markdown Compatibility Filters

Marklane keeps `league/commonmark` as the Markdown converter and uses strict CommonMark behavior by default. If your Japanese writing workflow needs text such as `**「text」**続き` to render as `<strong>`, enable the CJK strong-emphasis compatibility pass:

```php
add_filter('marklane_enable_markdown_compatibility_preprocessing', '__return_true');
```

Advanced sites can replace the matching pattern with `marklane_markdown_compatibility_strong_boundary_pattern`. For example, this narrows the compatibility behavior to Japanese quoted text followed by a letter or number:

```php
add_filter('marklane_enable_markdown_compatibility_preprocessing', '__return_true');
add_filter(
    'marklane_markdown_compatibility_strong_boundary_pattern',
    static function (): string {
        return '/(?<!\*)\*\*((?=\S)(?:(?!\*\*)[^\n])*?[」』])\*\*(?=[\p{L}\p{N}])/u';
    }
);
```

### Mermaid Rendering

If you enable Mermaid rendering from `Tools > Marklane`, Marklane will load Mermaid.js on front-end pages that contain Mermaid code blocks such as:

````md
```mermaid
graph TD
  A[Draft Markdown] --> B[Marklane Import]
  B --> C[Published Post]
```
````

Marklane loads the bundled Mermaid renderer only on front-end pages that contain Mermaid code blocks. The renderer uses the locally bundled official Mermaid ESM runtime and loads diagram chunks on demand.

### Extended Markdown

If you enable Extended Markdown from `Tools > Marklane`, common callout syntax is rendered on front-end pages that contain callouts. Zenn-style `:::` blocks are normalized to GitHub-style blockquotes during import, so the saved post content remains readable even when the option is disabled later:

```md
> [!NOTE]
> A GitHub-style note.

:::message alert
A Zenn-style warning message.
:::

:::details More information
Hidden details content.
:::

```

`:::details` is rendered as a native collapsible `<details>` element. It works without JavaScript and remains closed until the reader opens it.

Advanced sites can limit the enabled compatibility profiles:

```php
add_filter(
    'marklane_extended_markdown_profiles',
    static function (): array {
        return array('colon_callouts');
    }
);
```

Themes can override these styles because Marklane outputs ordinary HTML classes. Each callout type also exposes one color custom property. Marklane uses that color for the title and leading border and mixes it with transparency for a subtle background. Callouts use a smaller font size, compact spacing, and slightly rounded corners:

| Class | Purpose |
| --- | --- |
| `marklane-callout` | Callout container |
| `marklane-callout__title` | Explicit callout title |
| `marklane-callout-note` | Note callout |
| `marklane-callout-tip` | Tip callout |
| `marklane-callout-info` | Info callout |
| `marklane-callout-important` | Important callout |
| `marklane-callout-warning` | Warning callout |
| `marklane-callout-caution` | Caution callout |
| `marklane-callout-danger` | Danger callout |
| `marklane-details` | Collapsible details block |
| `marklane-details__summary` | Details toggle label |
| `marklane-details__content` | Details body |
| `marklane-mermaid` | Mermaid diagram container |
| `marklane-math` | Block math container |
| `marklane-link-card` | Link card container |

If your theme stylesheet loads after Marklane's stylesheet, the same selectors can override the defaults. Otherwise, use a more specific selector:

```css
:root {
  --marklane-callout-color-note: #3157b7;
  --marklane-callout-color-warning: #9a6700;
}

.entry-content .marklane-math {
  margin-block: 1.5em;
}

.entry-content .marklane-callout {
  border-radius: 0;
}
```

Replace `note` or `warning` in these variable names with `tip`, `info`, `important`, `caution`, or `danger` to customize another type.

### Math Rendering

If you enable Math rendering from `Tools > Marklane`, display formula blocks are rendered only on front-end pages that contain math blocks:

```md
$$
\text{JPY payment} = \text{foreign amount} \times \text{exchange rate}
$$
```

Inline math is not expanded, which avoids conflicts with currency notation in ordinary prose.

Under the hood, Marklane uses a bundled local renderer to convert formulas to browser-native MathML.

### Link Cards

When a site administrator enables **Link cards** in `Tools > Marklane`, place a bare HTTP(S) URL or a Markdown link with a plain-text label on its own line (separated by blank lines) to render a link card:

```md
https://example.com/article

[Article title](https://example.com/article)
```

Explicit labels are used as card titles unless they are the destination URL itself. Reference-style Markdown links with plain-text labels are also supported.

To revert link cards back to ordinary links, disable the option. No reimport is needed. For existing posts, use the Fetch link card metadata bulk action in the post list while the option is enabled. You can customize the appearance with the `.marklane-link-card` CSS class.

---

## For Developers

### Post lookup diagnostics

To send post lookup diagnostics to the PHP error log without showing them in import results, enable WordPress debugging and opt in to Marklane diagnostics:

```php
// wp-config.php (before WordPress loads).
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
define('WP_DEBUG_DISPLAY', false);
```

```php
// In a site-specific plugin or mu-plugin.
add_filter('marklane_debug_logging', '__return_true');
```

When configured with the default WordPress debug log path, check `wp-content/debug.log`. Diagnostics are emitted once per import attempt and include slug, post type, language, matched ID, and candidate IDs (not article bodies or titles). Keep debug logs inaccessible from the public web, and disable debugging when finished.

For repository rules and implementation guidance, start with `docs/policy-index.yaml`.
Implementation decisions live in `docs/rules-coding.md`, development commands live in `CONTRIBUTING.md`, and shared writing conventions are resolved through `AGENTS.md`.

---

## Requirements

*   **WordPress**: 6.4 or later
*   **PHP**: 8.2 or later

---

## Support development

Marklane is free to use. If you'd like to support its continued development, you can [sponsor the project on GitHub](https://github.com/sponsors/1008k). Support is optional and does not affect available features.

---

## License

[GPL-2.0-or-later](LICENSE). See [LICENSE](LICENSE) for more details.
