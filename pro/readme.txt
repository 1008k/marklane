=== Marklane Pro ===
Contributors: cck23
Tags: markdown, import, importer, yaml, frontmatter
Requires at least: 5.6
Tested up to: 6.9
Requires PHP: 8.0
Stable tag: 1.6.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add batch import and custom field support to Marklane's Markdown publishing workflow.

== Description ==

Marklane Pro is an add-on plugin for Marklane's editor-free Markdown publishing workflow.

It keeps the same `Tools > Marklane` workflow as the free plugin and adds Pro-only extensions, including batch import on that existing screen, custom taxonomy mappings, and custom fields.

Features:

* Save custom fields from frontmatter `meta`
* Map custom taxonomy terms from frontmatter `taxonomies`
* Run batch imports for multiple Markdown files from the admin UI
* Reuse the free plugin's Dry Run, import, media resolution, and post update flow

Custom field notes:

* Use `meta` in frontmatter, for example `meta: { lang: "ja" }`
* Meta keys are normalized with `sanitize_key()`
* Arbitrary non-protected meta keys can be imported without maintaining a separate allowlist
* WordPress protected meta and Marklane internal meta are rejected by default
* Protected meta can be explicitly enabled per key with the `marklane_pro_allow_protected_meta_key` filter
* Saving still requires the current user to have `edit_post_meta` permission for the target post and key
* Supported value types are `string`, `int`, `float`, `bool`, and `string[]`

Custom taxonomy notes:

* Use `taxonomies` for custom taxonomy mappings, for example `taxonomies: { location: ["tokyo"] }`
* `category` and `tags` stay in the free plugin fields; `taxonomies.category` and `taxonomies.post_tag` are not used
* Pro enables public custom taxonomies with `show_ui` enabled by default

== Installation ==

1. Install and activate the free Marklane plugin.
2. Upload the Pro plugin folder to `/wp-content/plugins/`.
3. Activate the Pro add-on from the `Plugins` screen.
4. Open `Tools > Marklane`.
5. Use batch import or `meta` frontmatter fields as needed.

== Frequently Asked Questions ==

= Does Pro work without the free plugin? =

No.

The free Marklane plugin must be installed and active first.

= How do I write custom fields in frontmatter? =

Use `meta`:

* `meta: { lang: "ja" }`
* `meta.subtitle: "Short summary"` expressed in YAML mapping form

= Can I import any custom field key? =

Normal non-protected meta keys are accepted without a separate allowlist. WordPress protected meta and Marklane internal meta are blocked by default. Advanced sites can explicitly allow a protected key with the `marklane_pro_allow_protected_meta_key` filter, but the importing user must still have permission to edit that meta key on the target post.

= Does Pro support batch import? =

Yes.

Pro can process multiple Markdown files from the `Tools > Marklane` screen and report success, warnings, failures, and unchanged items per file.

= What value types are allowed in meta? =

These value types are supported:

* `string`
* `int`
* `float`
* `bool`
* `string[]`

Nested arrays and object-like structures are not supported in the current release.

== Changelog ==

= 1.6.3 =
* Improve shared script loading reliability.
* Improve shared Mermaid and math rendering reliability.
* Strengthen permission checks in the shared importer.
* Strengthen relative media path validation in the shared importer.

= 1.6.2 =
* Load shared Extended Markdown assets only on pages that contain callouts.
* Fix shared callout detection so markers outside blockquotes do not trigger unnecessary assets.

= 1.6.1 =
* Render shared `:::details` blocks as native collapsible details elements.
* Add shared type-specific callout colors and theme-overridable CSS variables.

= 1.6.0 =
* Fix backslashes disappearing from saved custom field values, such as Windows paths.

= 1.4.9 =
* Warn when batch uploads appear to hit the PHP simultaneous file upload limit.

= 1.4.8 =
* Lower the minimum supported PHP version to 8.0.

= 1.4.7 =
* Keep the shared admin screen aligned with WordPress.org Plugin Check expectations.

= 1.4.6 =
* Update GitHub Actions checkout steps to the Node 24 runtime release.

= 1.4.5 =
* Add in-admin links to the official page, YAML frontmatter examples, and reviews.
* Reserve custom taxonomy mappings for Marklane Pro and keep the shared import screen aligned with the free plugin.

= 1.4.4 =
* Strengthen supporting image upload validation.
* Allow imports into public post types by default.

= 1.4.3 =
* Replace the same `Tools > Marklane` screen with the Pro-enabled import screen.
* Show custom field previews in Dry Run and import results.
* Move custom field validation and persistence into the Pro implementation.
* Change the PHP requirement to 8.1 or later.

= 1.4.2 =
* Optimize admin assets and distribution packaging.

= 1.4.1 =
* Improve existing-post lookup when Polylang is active.
* Show update lookup debug details in import results.
* Allow selecting Markdown and supporting images together from Media Library.
* Fix batch execution when multiple Markdown files are selected by drag and drop.
