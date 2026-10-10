# Changelog

## [Unreleased]

## [1.9.0]
- Import local Markdown without storing it in the Media Library, while keeping saved Markdown selection as a separate action.
- Refine admin controls and import results to better match WordPress UI conventions.
- Warn and continue importing when unsupported `meta` fields are present in the free plugin.

## [1.8.0]
- Add a follow-up action after successful imports to reset the input and start another Markdown import.
- Collapse infrequently changed admin options into advanced settings to shorten the path to Dry Run and Import.
- Use Mermaid's official ESM lazy-loading build to reduce the initial JavaScript loaded on diagram pages.

## [1.7.0]
- Strengthen Markdown upload UTF-8 and MIME validation, and scope Markdown MIME handling to the admin import workflow.
- Improve post, image, and Markdown attachment lookup performance for large media libraries with bounded queries and hash-first reuse.
- Combine the source hash with an import fingerprint so output-affecting setting changes trigger the required re-import.
- Improve rollback of newly created posts and unused taxonomy terms when persistence fails partway through an import.

## [1.6.4]
- Improve existing-post matching and restoration during re-imports.
- Strengthen validation when resolving supplementary images and media.

## [1.6.3]
- Improve script loading reliability.
- Improve Mermaid and math rendering reliability.
- Strengthen permission checks during imports.
- Strengthen relative image path validation.

## [1.6.2]
- Load Extended Markdown assets only on pages that contain callouts.
- Fix an issue where callout detection could pick up markers outside blockquotes and load unnecessary assets.

## [1.6.1]
- Render `:::details` as a native collapsible element without JavaScript.
- Add type-specific callout colors and CSS variables that can be overridden by themes.

## [1.6.0]
- Add optional Extended Markdown settings for formatting callout syntaxes such as GitHub Alerts and Zenn messages.
- Improve the saved HTML output for blockquote callouts such as GitHub Alerts.
- Add an optional Math Rendering setting for `$$...$$` display math, and load additional assets only on pages that contain math.
- Fix an issue where backslashes disappeared when saving posts, including Windows paths in code blocks.

## [1.5.1]
- Improve the Mermaid-related settings UI and distribution packaging.

## [1.5.0]
- Add an optional Mermaid rendering setting that displays `language-mermaid` code blocks as diagrams on the front end.

## [1.4.9]
- Add compatibility testing with WordPress 7.0.
- Fix featured image reassignment when switching from external FIFU images to local images.

## [1.4.8]
- Lower the minimum PHP requirement to `8.0+`.

## [1.4.7]
- Adjust admin translations and review links based on Plugin Check feedback.
- Improve temporary upload cache cleanup to comply with WordPress APIs.

## [1.4.6]
- Add a short description for WordPress.org.

## [1.4.5]
- Add links to the official page, frontmatter examples, and review page in the admin screen.
- Improve temporary upload cache cleanup after imports.
- Organize custom taxonomy mapping as a Pro-only feature.

## [1.4.4]
- Strengthen validation for supplementary image uploads.
- Allow imports to public post types by default.
- Add a filter hook to enable Markdown compatibility preprocessing.

## [1.4.3]
- Add MIME type detection for `text/markdown` variants when uploading Markdown files.
- Change the minimum PHP requirement to `8.1+`.

## [1.4.2]
- Optimize admin assets and distribution packages.

## [1.4.1]
- Improve existing-post matching when Polylang is in use.
- Display debug information about existing-post discovery in import results.
- Allow Markdown files and supplementary images to be selected together from the Media Library.

## [1.4.0]
- Allow featured images to be specified with the `featuredImage` frontmatter field; external URLs are also supported when FIFU is enabled.
- Allow importing the body while ignoring invalid frontmatter.
- Allow Markdown files and supplementary images to be uploaded together from the admin screen.
- Improve admin result display and import stability.

## [1.3.1]
- Fix upload errors when loading Markdown from the Media Library on WordPress 5.6.
- Organize warning and success logs as readable admin notices during imports.

## [1.3.0]
- Improve package metadata management for distribution builds.

## [1.2.0]
- Allow creating draft posts from Markdown without frontmatter by using the filename and first H1.
- Improve reuse of existing attachments when a Markdown file with the same name is uploaded again.

## [1.1.0]
- Change Dry Run from a checkbox to a dedicated execution button.

## [1.0.2]
- Address Plugin Check warnings and prepare for localization.

## [1.0.1]
- Organize Plugin Check fixes and adjust the package for WordPress.org distribution.

## [1.0.0]
- Allow Markdown files to be uploaded from the WordPress admin and imported as posts.
- Support Dry Run, existing-post updates, Polylang integration, and relative image resolution.

## [0.1.6]
- Improve resolution of relative-path images and `featuredImage` values.

## [0.1.5]
- Improve reuse of Markdown attachments when updating existing posts.

## [0.1.4]
- Improve importing unquoted ISO 8601 `date` values.

## [0.1.2]
- Organize frontmatter fields and improve importing categories, tags, and dates.

## [0.1.1]
- Improve the import preview display.

## [0.1.0]
- Initial release.
