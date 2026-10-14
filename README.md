# Marklane

![Banner](assets/banner.png)

<div align="center">

[English](README.md) | [日本語](README-ja.md)

[![WordPress 5.6+](https://img.shields.io/badge/WordPress-5.6%2B-blue.svg)](https://wordpress.org/)
[![PHP 8.0+](https://img.shields.io/badge/PHP-8.0%2B-purple.svg)](https://www.php.net/)
[![License: GPL-2.0-or-later](https://img.shields.io/badge/License-GPL--2.0--or--later-green.svg)](https://www.gnu.org/licenses/gpl-2.0.html)

</div>

**Fast Publishing from Markdown.**

Writing articles in Markdown is a joy, but opening the WordPress post editor just to copy content, set taxonomy terms, configure images, and publish can be a chore. Marklane turns a prepared Markdown file into a structured WordPress post without that manual editing pass.

Write locally in Markdown, add YAML frontmatter for post settings, then import the file from `Tools > Marklane`. Marklane can create a new post or update an existing one by slug, apply categories, tags, dates, featured images, post status, and Polylang language links in one import. If frontmatter is omitted, it can still create a draft post using the filename and the first H1 heading.

Official site: <https://happas.jp/marklane/>

---

## Core Features

- **Single or Batch Import**: Import one or multiple Markdown files from the WordPress admin.
- **YAML-Controlled Post Settings**: Set title, slug, status, date, categories, tags, custom taxonomies, custom fields, featured image, and language links from frontmatter.
- **Safe Re-Imports**: Update existing posts by slug instead of creating duplicates.
- **Dry Run Preview**: Review the planned create/update action, taxonomy mapping, image resolution, warnings, and errors before saving.
- **Media Library Image Resolution**: Resolve relative Markdown image paths and `featuredImage` against existing attachments.
- **Polylang Support**: Connect translated posts from `lang` and `translations` frontmatter.

### Optional Enhancements

- **Mermaid Rendering**: Turn ` ```mermaid ` code blocks into diagrams on pages that contain them when enabled.
- **Extended Markdown**: Render common callout syntax such as GitHub alerts and Zenn messages when enabled.
- **Math Rendering**: Render `$$...$$` display formulas on pages that contain them when enabled.
- **Light Front-End Loading**: Extended Markdown, Mermaid, and math assets are loaded only on pages that contain matching content.

---

## Preview

![Admin Mockup](assets/admin-mockup.png)

---

## Getting Started

1.  **Draft Your Content**: Create a Markdown file with YAML frontmatter, or write plain Markdown and let the plugin derive defaults from the filename and first H1.
2.  **Choose files**: Navigate to `Tools > Marklane`, drop local Markdown files or click the dropzone to open the file picker. Use **Select from Media Library** to retain or reuse source Markdown in WordPress.
3.  **Dry Run**: Run `Dry Run` to review the transformation results, warnings, and image resolution status.
4.  **Publish or Update**: If everything looks correct, run `Import` to create or update the post with those settings applied.

If you enable `Ignore invalid frontmatter`, the plugin ignores only the invalid frontmatter keys and keeps the valid ones. If the YAML block itself is broken, it falls back to the filename and first H1 while keeping the selected post status and date options.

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

---

## Frequently Asked Questions

**Q: Can I repeatedly update a post while keeping it as a draft?**  
A: Yes. Keep the `status` as `draft` in your YAML frontmatter, and you can re-import and update the content as many times as you like before publishing.

**Q: Can I still import a file when the YAML frontmatter is broken?**  
A: Yes. Enable `Ignore invalid frontmatter` and the plugin will ignore only the failing frontmatter keys when possible. If the YAML block itself is broken, it falls back to the filename and first H1 while keeping the selected post status and date options.

**Q: What happens to existing images when I update a post?**  
A: Body image paths are resolved and linked to existing Media Library attachments. New duplicates won't be created for images already in the library.

**Q: Can `featuredImage` use an external URL?**  
A: Yes, if [FIFU](https://wordpress.org/plugins/featured-image-from-url/) is active. Without FIFU, `featuredImage` must resolve to an existing Media Library attachment.

**Q: Image path resolution (replacement) is failing.**  
A: Marklane first checks the uploaded Markdown file's directory. If no match is found, it falls back to matching unique basenames across uploads and the Media Library. Keeping related files together is the most predictable setup, but it is not a strict requirement.

**Q: Can I upload `markdown.md` together with an `images/` subfolder and keep paths like `images/foo.jpg`?**  
A: Not through the drag-and-drop uploader. Supporting images uploaded together are flattened into Media Library files, so folder structures are not preserved. For local Markdown imports, the source `.md` is not stored: image resolution uses existing files under WordPress uploads. For Media Library imports, keeping the saved Markdown attachment and images together is most predictable.

**Q: Can it render Mermaid diagrams?**  
A: Yes, optionally. Enable Mermaid rendering from `Tools > Marklane`, and Marklane will load the diagram renderer only on front-end pages that contain `language-mermaid` code blocks. The post content is still stored as an ordinary fenced code block, so disabling the option simply returns the front end to plain code blocks.

**Q: Can it render GitHub alerts or Zenn-style callouts?**
A: Yes, optionally. Enable Extended Markdown from `Tools > Marklane`, and Marklane will render common callout syntax such as GitHub / Obsidian / GitLab blockquote alerts on front-end pages that contain callouts. Zenn / Docusaurus / Quarto `:::` callouts are normalized to GitHub-style blockquotes during import, then enhanced on the front end. External embed syntax such as tweets, cards, or videos is not expanded.

**Q: Can it render math formulas?**
A: Yes, optionally. Enable Math rendering from `Tools > Marklane`, and Marklane will render display formulas written as `$$...$$` only on front-end pages that contain math blocks. Inline math is not expanded. Under the hood, Marklane converts the formulas to browser-native MathML with a bundled local renderer.

**Q: Can my theme override these styles?**
A: Yes. Extended Markdown callouts, Mermaid rendering, and Math rendering use ordinary HTML and CSS classes, so themes can override them with their own CSS. Marklane outputs classes such as `marklane-callout`, `marklane-mermaid`, and `marklane-math`. If your theme stylesheet loads after Marklane's stylesheet, the same selectors can override the defaults. Otherwise, use a more specific selector such as `.entry-content .marklane-callout`.

---

## Image Handling Notes

To ensure the most reliable operation, we recommend the following:

*   **Unique Filenames**: Use unique filenames (basenames) for your images and Markdown files to prevent ambiguity during resolution.
*   **Media Library Settings**: We recommend **disabling** the "Organize my uploads into month- and year-based folders" option in WordPress **Settings > Media** for the most predictable relative image resolution. If it remains enabled, Marklane can still fall back to unique basename matches across uploads and the Media Library.
*   **No Folder Preservation on Upload**: Dragging Markdown and supporting images together is supported for convenience, but uploaded images are stored as flat Media Library files. Nested folder paths such as `images/foo.jpg` are not recreated automatically.

## Advanced Customization

The sections below are optional. Use them only when you need compatibility tuning, custom renderers, or theme-level styling.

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

Themes can override these styles because Marklane outputs ordinary HTML classes. Each callout type also exposes one color custom property. Marklane derives the background and border from it with `color-mix()`:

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

---

## For Developers

For repository rules and implementation guidance, start with `docs/policy-index.yaml`.
Implementation decisions live in `docs/rules-coding.md`, development commands live in `CONTRIBUTING.md`, and shared writing conventions are resolved through `AGENTS.md`.

---

## Requirements

*   **WordPress**: 5.6 or later
*   **PHP**: 8.0 or later

---

## License

[GPL-2.0-or-later](LICENSE). See [LICENSE](LICENSE) for more details.

### Upgrading from Marklane Pro

The next major release includes batch import, custom fields (`meta`), and custom taxonomies (`taxonomies`) in Marklane itself. Update Marklane, then deactivate and remove the old Marklane Pro add-on. No imported posts or custom fields need to be removed.
