# Markdown Upload Importer

Japanese: [README-ja.md](README-ja.md)
Plugin page: [English](https://happas.jp/en/markdown-upload-importer/) | [Japanese](https://happas.jp/markdown-upload-importer/)

Markdown Upload Importer is a WordPress plugin that lets you upload Markdown files to WordPress and import them as posts.

It supports Markdown imports with YAML frontmatter and gives you dry runs, existing post updates, category and tag mapping, relative image resolution, and Polylang integration from the WordPress admin.

## What Is This Plugin?

This plugin was built from a simple motivation:

write content locally, but publish it through WordPress.

It lets you upload the Markdown file itself into WordPress and apply post settings through YAML frontmatter. It also supports updating existing posts, previewing the result with dry run before saving, and reusing Markdown attachments already stored in the Media Library. The goal is to make the path from local Markdown writing to WordPress publishing easier to manage.

## Main Features

- Upload Markdown files and import them into posts
- Re-import and update existing posts
- Preview changes before saving with dry run
- Link multilingual posts with Polylang
- Automatically apply categories, tags, and other post settings from frontmatter
- Resolve relative body images and `featuredImage`
- Convert Markdown with `league/commonmark` using a CommonMark + GFM-based parser

## Why It Helps

### 1. You can upload `.md` files into WordPress

This plugin does more than just parse Markdown. It makes `.md` files part of the WordPress publishing workflow.

- Upload new `.md` files and import them
- Select existing Markdown attachments from the Media Library
- Reuse Markdown attachments already linked to an existing post

That makes it a better fit for workflows where you want the source Markdown file to remain visible and manageable inside WordPress, not only outside it.

### 2. You can check the result before saving

Dry run lets you inspect the import before it writes anything.

- whether the plugin will create a new post or update an existing one
- which post will be updated
- how categories, tags, and taxonomies will be assigned
- how relative images and `featuredImage` will resolve
- warnings and errors raised during the import

This makes the import process more predictable and easier to trust.

### 3. It works well for re-import workflows

The plugin matches existing posts by `slug + post_type`, or by `slug + post_type + lang` when Polylang is in use. That makes it practical to revise a Markdown source file and import it again as an update instead of creating duplicates.

### 4. It handles image workflows more realistically

Relative image paths are resolved against Media Library images in the same directory as the Markdown attachment. It also considers optimized variants such as `avif` and `webp` when the original file has been replaced.

That makes it easier to manage Markdown content and image assets together.

For the most predictable results, it is recommended to disable WordPress's year/month based upload folders and to use fully unique filenames for Markdown files and image assets.

## What It Does Not Try to Do

- Create custom post types
- Save custom fields
- Create taxonomy definitions
- Import multiple files at once
- Import ZIP archives
- Import through a REST API
- Import through WP-CLI
- Download external image URLs automatically

## Frontmatter Example

```yaml
---
title: "Moonlit Garden Notes" # required / post_title
slug: "moonlit-garden-notes" # required / post_name
postType: "post" # optional / post_type
featuredImage: "./hero.jpg" # optional / _thumbnail_id
lang: "ja" # optional / Polylang post language
translations:
  en: "moonlit-garden-notes-en" # optional / English post slug
  fr: "notes-du-jardin-nocturne-fr" # optional / French post slug
category: ["journal", "garden"] # optional / category taxonomy
tags: ["seasonal-notes", "greenhouse", "weekend"] # optional / post_tag taxonomy
excerpt: "An example summary for the post." # optional / post_excerpt
status: "draft" # optional / post_status
---
![Greenhouse photo](./hero.jpg)
```

## Typical Usage

- Write the article locally in Markdown
- Keep Markdown files and related images together, and prefer fully unique filenames
- If possible, disable WordPress's year/month based upload folders before uploading the Markdown file and related images
- Open `Tools > Markdown Upload Importer` in the WordPress admin
- Upload the Markdown file and, if needed, the images used in the article, or select a Markdown file already stored in the Media Library
- Run a dry run to review the result
- If everything looks correct, run the actual import to create or update the post

## Requirements

- WordPress 5.6 or later
- PHP 8.0 or later

These requirements are based on the current implementation, PHP syntax, and WordPress APIs used by the plugin.

## Installation

1. Install the plugin from `Plugins > Add New` in the WordPress admin.
2. Activate `Markdown Upload Importer`.
3. Open `Tools > Markdown Upload Importer`.

For manual installation, place the distributable `markdown-upload-importer` folder in `/wp-content/plugins/` and activate it from the WordPress admin.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
