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

Write locally in Markdown, add YAML frontmatter for post settings, then import the file from `Tools > Marklane`. Marklane can create a new post or update an existing one by slug, apply categories, tags, dates, featured images, post status, and Polylang language links in one import. If frontmatter is omitted, it can still create a draft post using the filename and the first H1 heading. If your content includes Mermaid diagrams, Marklane can render them on the front end with the bundled local Mermaid.js asset while keeping the stored post content as ordinary Markdown code blocks.

Official site: <https://happas.jp/marklane/>

---

## Key Features

- **Fast Markdown Publishing**: Import prepared Markdown files from the WordPress admin.
- **YAML-Controlled Post Settings**: Set title, slug, status, date, categories, tags, featured image, and language links from frontmatter.
- **Safe Re-Imports**: Update existing posts by slug instead of creating duplicates.
- **Dry Run Preview**: Review the planned create/update action, taxonomy mapping, image resolution, warnings, and errors before saving.
- **Media Library Image Resolution**: Resolve relative Markdown image paths and `featuredImage` against existing attachments.
- **Polylang Support**: Connect translated posts from `lang` and `translations` frontmatter.
- **Optional Mermaid Rendering**: Turn ` ```mermaid ` code blocks into diagrams on pages that contain them when enabled.
- **Optional Extended Markdown**: Render common callout syntax such as GitHub alerts and Zenn messages when enabled.
- **Optional Math Rendering**: Render `$$...$$` display formulas on pages that contain them when enabled.
- **Light Front-End Loading**: Extended Markdown, Mermaid, and math assets are loaded only on pages that contain matching content.

---

## Preview

![Admin Mockup](assets/admin-mockup.png)

---

## Getting Started

1.  **Draft Your Content**: Create a Markdown file with YAML frontmatter, or write plain Markdown and let the plugin derive defaults from the filename and first H1.
2.  **Upload**: Navigate to `Tools > Marklane` and upload your Markdown file (or select one from the Media Library).
3.  **Dry Run**: Run `Dry Run` to review the transformation results, warnings, and image resolution status.
4.  **Publish or Update**: If everything looks correct, run `Import` to create or update the post with those settings applied.

If you enable `Ignore invalid frontmatter`, the plugin ignores only the invalid frontmatter keys and keeps the valid ones. If the YAML block itself is broken, it falls back to the filename and first H1 while keeping the selected post status and date options.

> **Source Markdown storage:** Imported `.md` files are retained in the WordPress Media Library / uploads area as the source of truth for re-imports. Marklane does not add access control to those files, so a draft post does not imply that its source `.md` URL has the same visibility. For sensitive source material, review your site, uploads, CDN, and server access-control settings.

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

---

## For Developers

For repository rules and implementation guidance, start with `docs/policy-index.yaml`.
Implementation decisions live in `docs/rules-coding.md`, writing conventions live in `docs/rules-writing.md`, and development commands live in `CONTRIBUTING.md`.
This repository keeps the free plugin as the shared core and places the Pro add-on under `pro/`, so WordPress.org builds do not ship Pro code.

---

## Frontmatter Specifications

| Key | Required / Default | Description | Notes |
| :--- | :---: | :--- | :--- |
| `title` | Auto | Post title | Maps to `post_title`. If omitted, Marklane uses the first H1, then the filename. |
| `slug` | Auto | Post slug | Used as the primary key for updates. If omitted, Marklane derives it from the filename. |
| `postType` | | Post type | Defaults to `post`. Public registered post types are allowed by default, except attachments. |
| `status` | | Post status | `draft` or `publish` (Default: `draft`) |
| `category` | | Categories | Array format. Created if missing. |
| `tags` | | Tags | Array format. Created if missing. |
| `featuredImage` | | Featured Image | Relative path, a Media Library URL, or an external URL when FIFU is active. |
| `excerpt` | | Excerpt | Maps to `post_excerpt`. |
| `date` | | Post Date | ISO 8601 etc. Maps to `post_date`. |
| `lang` | | Polylang Language | Example: `en` |
| `translations` | | Polylang Translations | Mapping format: `Language: Slug`. |

---

## Frequently Asked Questions

**Q: What happens to existing images when I update a post?**  
A: Body image paths are resolved and linked to existing Media Library attachments. New duplicates won't be created for images already in the library.

**Q: Can `featuredImage` use an external URL?**  
A: Yes, if [FIFU](https://wordpress.org/plugins/featured-image-from-url/) is active. Without FIFU, `featuredImage` must resolve to an existing Media Library attachment.

**Q: Can I still import a file when the YAML frontmatter is broken?**  
A: Yes. Enable `Ignore invalid frontmatter` and the plugin will ignore only the failing frontmatter keys when possible. If the YAML block itself is broken, it falls back to the filename and first H1 while keeping the selected post status and date options.

**Q: Image path resolution (replacement) is failing.**  
A: This plugin searches for images located in the **same directory as the uploaded Markdown file**. Ensure that your images and the Markdown file are uploaded together and reside in the same folder.

**Q: Can I upload `markdown.md` together with an `images/` subfolder and keep paths like `images/foo.jpg`?**  
A: Not through the drag-and-drop uploader. Supporting images uploaded together are flattened into Media Library files, so folder structures are not preserved. Relative paths work best when the Markdown file and images end up in the same directory, or when the target structure already exists in uploads.

**Q: Does it support custom fields or custom taxonomy mappings?**  
A: The free plugin focuses on standard post fields, categories, tags, media, and language links. Custom field support and custom taxonomy mappings belong to Marklane Pro.

**Q: Can I repeatedly update a post while keeping it as a draft?**  
A: Yes. Keep the `status` as `draft` in your YAML frontmatter, and you can re-import and update the content as many times as you like before publishing.

**Q: Can it render Mermaid diagrams?**  
A: Yes, optionally. Enable Mermaid rendering from `Tools > Marklane`, and Marklane will load the diagram renderer only on front-end pages that contain `language-mermaid` code blocks. The post content is still stored as an ordinary fenced code block, so disabling the option simply returns the front end to plain code blocks.

**Q: Can it render GitHub alerts or Zenn-style callouts?**
A: Yes, optionally. Enable Extended Markdown from `Tools > Marklane`, and Marklane will render common callout syntax such as GitHub / Obsidian / GitLab blockquote alerts on front-end pages that contain callouts. Zenn / Docusaurus / Quarto `:::` callouts are normalized to GitHub-style blockquotes during import, then enhanced on the front end. External embed syntax such as tweets, cards, or videos is not expanded.

**Q: Can it render math formulas?**
A: Yes, optionally. Enable Math rendering from `Tools > Marklane`, and Marklane will render display formulas written as `$$...$$` only on front-end pages that contain math blocks. Inline math is not expanded. Under the hood, Marklane converts the formulas to browser-native MathML with a bundled local renderer.

**Q: Can my theme override these styles?**
A: Yes. Extended Markdown callouts, Mermaid rendering, and Math rendering use ordinary HTML and CSS classes, so themes can override them with their own CSS. Marklane outputs classes such as `marklane-callout`, `marklane-rendered-block`, `marklane-mermaid`, `marklane-math`, and `marklane-math-display`. If your theme stylesheet loads after Marklane's stylesheet, the same selectors can override the defaults. Otherwise, use a more specific selector such as `.entry-content .marklane-callout`.

---

## Guidelines & Important Notes

To ensure the most reliable operation, we recommend the following:

*   **Unique Filenames**: Use unique filenames (basenames) for your images and Markdown files to prevent ambiguity during resolution.
*   **Media Library Settings**: We strongly recommend **disabling** the "Organize my uploads into month- and year-based folders" option in WordPress **Settings > Media**. This ensures that your Markdown file and images are placed in the same directory, which is required for correct relative path resolution.
*   **No Folder Preservation on Upload**: Dragging Markdown and supporting images together is supported for convenience, but uploaded images are stored as flat Media Library files. Nested folder paths such as `images/foo.jpg` are not recreated automatically.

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

Marklane loads the Mermaid renderer only on front-end pages that contain Mermaid code blocks. Advanced sites can replace the script URL with a filter if needed:

```php
add_filter(
    'marklane_mermaid_script_src',
    static function (): string {
        return content_url('uploads/marklane/mermaid.min.js');
    }
);
```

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

- `marklane-callout`
- `marklane-callout__title`
- `marklane-callout-note`
- `marklane-callout-tip`
- `marklane-callout-info`
- `marklane-callout-important`
- `marklane-callout-warning`
- `marklane-callout-caution`
- `marklane-callout-danger`
- `marklane-details`
- `marklane-details__summary`
- `marklane-details__content`
- `marklane-rendered-block`
- `marklane-mermaid`
- `marklane-math`
- `marklane-math-display`

If your theme stylesheet loads after Marklane's stylesheet, the same selectors can override the defaults. Otherwise, use a more specific selector:

```css
:root {
  --marklane-callout-color-note: #3157b7;
  --marklane-callout-color-warning: #9a6700;
}

.entry-content .marklane-rendered-block {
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

## Requirements

*   **WordPress**: 5.6 or later
*   **PHP**: 8.0 or later

---

## License

[GPL-2.0-or-later](LICENSE). See [LICENSE](LICENSE) for more details.
