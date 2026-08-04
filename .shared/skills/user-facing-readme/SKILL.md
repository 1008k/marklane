---
name: user-facing-readme
description: "Write, review, and improve user-facing README files and public project descriptions. Use when creating or revising README.md, readme.txt, package documentation, plugin listings, or other first-contact product documentation, including platform-specific requirements for GitHub, npm, or WordPress.org."
---

# User-facing README

## Purpose

Create a first-contact document that helps the intended reader understand the project, decide whether it is relevant, and take the next useful action. Keep the copy accurate, outcome-led, scannable, and appropriate for its publication context.

Treat the README as a product interface, not as a changelog or a complete technical manual. Put durable detail in appropriate documentation when it exists and remains discoverable, then link to it from the README. If no suitable destination exists, keep necessary operational detail in the README; do not remove it merely to make the document shorter.

## Review mode

When the user asks for a review, report findings without editing files unless the user explicitly asks to apply changes. Distinguish factual defects, platform violations, source-of-truth drift, and copy opportunities. State which checks were run and which could not be run.

Editing a README does not authorize publishing it, updating an external listing, committing, or pushing changes. Perform those actions only when the user explicitly requests them.

Before editing, inspect the current worktree and preserve unrelated user changes. Do not overwrite an existing draft or generated file merely to fit this workflow.

When delivering a draft or applied revision, report the changed files, the main content or structure decisions, the checks that were run, and any unresolved factual or publication decisions.

## Inputs and source of truth

Before drafting or revising:

1. Read the project policy and documentation index when one exists.
2. Identify the implementation, package metadata, plugin metadata, screenshots, demos, and official support links that establish what is actually available.
3. Find the current README or public listing and note its audience, platform, rendering rules, and existing links.
4. Confirm the target language, locale, terminology, and tone. Preserve an existing project glossary or translation convention when one exists.
5. Treat code, tests, and maintained project specifications as evidence. Do not infer a feature from an aspiration, a stale example, or a marketing phrase.

If the source of truth is unclear, report the conflict and preserve the more authoritative document until the owner resolves it.

## Choose the publication surface

Identify the artifact being written or reviewed before changing content. It may be a project-level README, a package README in a monorepo, a registry listing, a marketplace listing, or a generated public page. Confirm the owning source file and the target audience for that surface.

Do not make broad synchronized edits across multiple README files until their responsibilities are clear. Treat generated or vendored copies as outputs unless the target platform explicitly requires a checked-in copy to be edited.

## Core workflow

### 1. Identify the reader and the job to be done

State who the document is for and what they are trying to accomplish. Prefer a concrete user outcome over an implementation description.

For example, for a publishing tool, use “Publish a draft with its title, categories, image, and status already set” instead of “A parser with platform integration.”

### 2. Establish the promise and proof

Build the opening around this sequence:

1. Problem or friction.
2. Result the project enables.
3. The shortest path to try it.
4. Evidence that supports the claim, such as a working example, supported versions, a dry run, a test command, or a link to a live guide.

Make the primary differentiator visible early. Describe the workflow in the same order the reader experiences it. Separate core value from secondary conveniences and optional integrations.

### 3. Structure for scanning

Use only the sections that help the target reader. A useful default is:

1. Name and one-sentence value proposition.
2. Short explanation of who benefits and why.
3. Quick start: prerequisites, installation, and first successful action.
4. Core workflow or a small usage example.
5. Important capabilities, with optional features after the core workflow.
6. Configuration, limitations, compatibility, or safety notes when relevant.
7. Help, documentation, contributing, license, and project links as applicable.

Keep headings descriptive. Use bold sparingly for the few actions or outcomes the reader must notice. Use code formatting for commands, filenames, and settings. Use tables only when they make a comparison easier to scan.

### 4. Route detail to the right place

Link to official guides, reference documentation, examples, changelogs, and support pages when the detail would interrupt the first-use path. Use descriptive link text that makes the destination clear.

Do not use links to conceal a missing explanation, inflate the apparent feature set, or send every sentence to the project homepage. Keep public copy brief enough to read and complete enough to act on.

### 5. Check facts and maintain consistency

Before finishing, compare the README with the implementation and maintained metadata:

- installation commands and package names;
- supported versions and environment assumptions;
- feature names, defaults, and limitations;
- screenshots, demo URLs, and support channels;
- package or plugin descriptions that are displayed elsewhere.

Remove unsupported superlatives, fabricated metrics, vague guarantees, and claims that only apply to an unreleased branch. Synchronize duplicated public descriptions when the project treats them as one source of truth.

## Copy and formatting guidance

- Lead with the user-visible result, then explain how it works.
- Prefer short paragraphs and concrete verbs.
- Preserve the project’s terminology; do not introduce competing names for the same action.
- Show the smallest useful example before listing every option.
- Highlight a differentiator once in the opening and reinforce it through the workflow.
- Use screenshots, GIFs, or video only when they demonstrate a real first-use path and have useful alt text or nearby explanation. Confirm that the asset exists, is publicly reachable from the target surface, is permitted for use, and is not unnecessarily large.
- Use links to reduce clutter, not to replace the essential answer.
- Never invent testimonials, adoption numbers, compatibility, or security guarantees.

## Platform adaptations

Keep platform-specific rules in this section as the need arises. Add a new subsection when a publishing target has distinct metadata, syntax, rendering, validation, or content limits. Keep the common workflow above as the default instead of duplicating it in each platform subsection.

### GitHub README

Make the root README answer, in order, what the project does, why it is useful, how to get started, where to get help, and how to contribute or identify maintainers when relevant. Use GitHub-flavored Markdown and prefer relative links for files within the repository. Move long reference material to `docs/`, a wiki, or the project site.

When the project already uses Markdown linting, run it. `markdownlint` checks structure and style; an accessibility-oriented configuration such as GitHub’s `markdownlint-github` can additionally catch generic link text and missing useful alt text. Treat lint rules as platform or repository policy, not as a substitute for content review.

### npm and package registries

Make installation, configuration, first use, and helpful troubleshooting easy to find. Verify that commands and package names match `package.json` and the supported runtime. Remember that registry pages commonly render the root README as GitHub-flavored Markdown, so avoid relying on repository-only rendering behavior without checking the target page.

Keep package metadata and README claims aligned. Put API reference and exhaustive option lists in dedicated documentation when they would obscure the first successful use. When package contents affect the documentation, use `npm pack --dry-run` or an equivalent packaging check to confirm that the README, images, and examples are included and that relative links will resolve after publication.

### WordPress.org plugin readme.txt

Treat `readme.txt` as the public plugin page, not only as repository documentation. Follow the current WordPress.org readme format and run the [official Readme Validator](https://wordpress.org/plugins/developers/readme-validator/) before publishing when WordPress.org is the target.

The Validator checks readme parsing and format; it does not certify compliance with the [full Plugin Directory guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/), the plugin implementation, or the release package. Check those separately.

- Keep the header short description within 150 characters and use no markup in it.
- Use the supported readme sections and customized Markdown syntax; verify how links, headings, images, and video URLs render on the target page.
- Keep tags to 1–5 relevant terms. Do not keyword-stuff, spam links, or use competitor names as tags.
- Put the primary benefit and first-use path near the top, but keep the description factual and useful rather than turning it into a sales pitch. Keep detailed guides, image galleries, and exhaustive configuration on the project site and link to them in moderation.
- Keep the readme brief; a file around or above 10 KB may cause directory parsing problems. Move old changelog entries and extensive reference material to separate documentation.
- Use a version number for `Stable tag`; avoid `Stable tag: trunk` for new or actively maintained plugins.
- Synchronize the public description with the main plugin header and any maintained plugin metadata. Treat the shortest description as a constrained product promise, not as a keyword list.

For WordPress plugins, verify `Stable tag`, `Requires at least`, `Tested up to`, and `Requires PHP` against the project’s release layout and main plugin file. `Stable tag` determines which versioned `readme.txt` and package directory the directory reads; the displayed plugin version comes from the main plugin PHP header. When versioned tags are used, keep the relevant `readme.txt` copies synchronized. WordPress.org reads the WordPress and PHP minimum requirements from the main plugin PHP header, so do not rely on `readme.txt` alone. Also verify activation and permission assumptions and any marketplace-specific release checks before publishing.

If the official Validator is unavailable, report that it was not run and perform the available static checks instead; do not describe the file as fully validated.

## Validation

Consult the target platform’s official documentation for rules that may change, such as syntax, metadata, length limits, rendering, and publication requirements. Run the available lint, validator, packaging, and static checks. If a check requires network access or a tool that is unavailable, report it as not run and do not imply that it passed.

When a preview or published page is available, inspect the actual target rendering after the static checks. Do not treat a local Markdown preview as proof of GitHub, npm, WordPress.org, or other registry rendering. When external links cannot be reached, check their syntax and link text statically and report their destinations as unverified.

Check internal relative links and anchors from the publication surface as well as external links. A link that works from the repository root may still fail from a package, registry, marketplace, or generated-page URL.

### Add another target when needed

For a new target, document only the rules that differ from the common workflow: audience, required sections or metadata, syntax, character limits, rendering behavior, validation command, and link or asset restrictions. Prefer a small subsection here until the rules become substantial enough to warrant a separate skill or reference.

## Review checklist

Use this checklist for both drafting and review:

- [ ] The opening explains what the project does, who it helps, and the main outcome.
- [ ] The primary workflow can be understood without reading the entire document.
- [ ] Installation and first successful action are concrete and current.
- [ ] Core capabilities are separated from optional features.
- [ ] Claims, versions, commands, links, images, and metadata are verified against project evidence.
- [ ] Bold, headings, examples, and links create hierarchy without visual clutter.
- [ ] The target language, locale, terminology, and tone match the intended audience and project conventions.
- [ ] Images and videos exist, are reachable from the target surface, have useful alternatives, and are permitted for use.
- [ ] Detailed material is routed to an appropriate guide or reference page.
- [ ] Limitations, compatibility, safety, and support information are present when relevant.
- [ ] Internal links, anchors, and external links resolve from the target surface, point to the intended destinations, and use matching link text.
- [ ] The target platform’s syntax, metadata, rendering, length, and validation rules are satisfied.
- [ ] The final diff contains only intended changes, passes whitespace checks, and leaves generated or vendored copies untouched unless the target platform explicitly requires editing them.

When reporting a review, lead with concrete findings and file locations. Distinguish copy opportunity, factual defect, platform violation, and source-of-truth drift; do not treat all of them as the same kind of problem.
