# Changelog

## [2.1.0]
- **Link cards:** Add an optional setting to turn standalone URLs into cards with the linked page's title, description, and an optional thumbnail (disabled by default).
- Show the local upload file limit before selection and clarify errors when the limit is exceeded.
- Update the Markdown parser and related dependencies to address security advisories.
- Fix relative image resolution warning on external image URLs in mixed articles and matching image syntax inside code blocks or inline code.
- Fix empty frontmatter blocks swallowing horizontal rules in the body, and tighten validation for invalid frontmatter field types and deprecated `subCategory`.

## [2.0.4]
- Fix Mermaid diagrams failing to render on servers without a MIME mapping for .mjs files.
- Fix Mermaid label colors being overridden by theme styles.
- Reduce layout shifts when default callout titles appear.
- Add a link to open Marklane from the Plugins screen.
- Update dependencies.

## [2.0.3]
- Avoid unnecessary translation warnings in batch Dry Run and import results.
- Clarify documentation for optional plugin integrations.
- Test with WordPress 7.2.
- Update the Markdown parser to address a security vulnerability.
- Update Mermaid to 12.4.1.

## [2.0.2]
- Preview import results in greater detail with Dry Run.
- Import Markdown files without a title or H1 heading.
- Improve the design of callouts and collapsible blocks.
- Clarify admin labels and usage guidance.

## [2.0.1]
- Update the YAML parser to address a security vulnerability.
- Compare the planned import with the current post so re-importing restores changes made in WordPress.
- Show the Import button after a batch dry run with both unchanged and new or updated posts.
- Clarify Japanese import labels and messages, including renaming Dry Run to 事前確認.
- Remove redundant text from the import completion actions.
- Load frontend rendering scripts without blocking HTML parsing.
- Remove duplicate post-lookup diagnostics from import results.
- Update the WordPress.org plugin icons.

## [2.0.0]
- **Batch Markdown imports:** Import multiple Markdown files at once and review the result for each file.
- **Custom fields and taxonomies:** Import supported custom fields and assign terms in existing custom taxonomies from frontmatter.
- Restyle callouts to resemble GitHub Alerts with English type labels.
- Update Mermaid to version 12 with a revised rendering approach.
- Reduce distribution size by including only the necessary Mermaid files.
- Update the YAML parser to the Symfony 7.4 LTS series.
- **Minimum requirements changed:** WordPress 6.4+ and PHP 8.2+ are now required.

## [1.9.0]
- Add Japanese translations for the admin interface and import results.
- Stop saving Markdown files selected through the dropzone to the Media Library. To retain the original file, open the Media Library with the dedicated button and upload it.
- Simplify admin settings and import result controls.
- Warn about unsupported `meta` fields while importing other content.

## [1.8.0]
- Add an action to select another Markdown file after an import.
- Move less frequently used options into advanced settings.
- Load Mermaid on demand to reduce initial page loading.

## [1.7.0]
- Update imported posts when changes to import settings affect the result.
- Improve recovery of posts and taxonomy terms when an import fails during saving.
- Strengthen file format and character encoding validation for Markdown imports.
- Reduce lookup overhead when re-importing posts on sites with large media libraries.

## [1.6.4]
- Improve existing-post matching and restoration during re-imports.
- Strengthen validation when resolving supplementary images and media.

## [1.6.3]
- Improve Mermaid and math rendering reliability.
- Improve script loading reliability.
- Strengthen import permission checks and relative image path validation.

## [1.6.2]
- Load Extended Markdown assets only on pages containing callouts.
- Fix callout detection treating markers outside blockquotes as callouts and loading unnecessary assets.

## [1.6.1]
- Support collapsible sections using `:::details`.
- Add type-specific callout colors and CSS variables that can be overridden by themes.

## [1.6.0]
- **Extended Markdown:** Add optional support for GitHub Alerts and Zenn-style message blocks, and improve blockquote callouts.
- Add optional rendering of `$$...$$` math blocks.
- Fix backslashes disappearing when saving posts, including Windows paths in code blocks.

## [1.5.1]
- Improve the Mermaid-related settings UI and distribution packaging.

## [1.5.0]
- **Mermaid diagrams:** Add an optional setting to display `language-mermaid` code blocks as diagrams on the front end.

## [1.4.9]
- Fix featured image reassignment when switching from external FIFU images to local images.
- Test with WordPress 7.0.

## [1.4.8]
- Lower the minimum PHP requirement to `8.0+`.

## [1.4.7]
- Improve cleanup of temporary files after imports.
- Adjust admin translations and review links.

## [1.4.6]
- Add a short description for WordPress.org.

## [1.4.5]
- Add links to the official page, frontmatter examples, and review page in the admin screen.
- Improve temporary upload cache cleanup after imports.

## [1.4.4]
- Allow importing to public post types by default.
- Add a filter hook for enabling Markdown compatibility preprocessing.
- Strengthen supplementary image upload validation.

## [1.4.3]
- **Minimum requirement changed:** PHP 8.1+ is required.
- Support `text/markdown` MIME type variants when uploading Markdown files.

## [1.4.2]
- Reduce admin page loading overhead.

## [1.4.1]
- Allow selecting Markdown files and supplementary images together from the Media Library.
- Improve existing-post matching when Polylang is in use.
- Add debug information about existing-post matching to import results.

## [1.4.0]
- **Featured images:** Set a featured image with the `featuredImage` frontmatter field, including external URLs when FIFU is enabled.
- Upload Markdown and supplementary images together from the admin screen.
- Import Markdown content while ignoring invalid frontmatter.
- Improve import result display and stability.

## [1.3.1]
- Fix upload errors when loading Markdown from the Media Library on WordPress 5.6.
- Organize warning and success logs as readable admin notices during imports.

## [1.3.0]
- Improve distribution packaging.

## [1.2.0]
- **Import without frontmatter:** Create draft posts using the Markdown filename and first H1.
- Improve reuse of existing attachments when uploading Markdown with the same name again.

## [1.1.0]
- Change Dry Run from a checkbox to a dedicated execution button.

## [1.0.2]
- Improve WordPress.org compatibility and prepare for localization.

## [1.0.1]
- Improve packaging for WordPress.org distribution.

## [1.0.0]
- Initial release.
