<?php

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This file builds validation exception and warning strings for server-side handling, not direct output.
final class MUI_Validator
{
    private const REQUIRED_FIELDS = array('title', 'slug');
    private const ALLOWED_STATUSES = array('draft', 'publish');

    /**
     * @param array<string, mixed> $frontmatter
     * @param array{post_types: array<int, string>, taxonomies: array<int, string>} $whitelist
     * @return array<string, mixed>
     */
    public function validate(array $frontmatter, array $whitelist, MUI_Logger $logger): array
    {
        foreach (self::REQUIRED_FIELDS as $field) {
            if (!isset($frontmatter[$field]) || !is_string($frontmatter[$field]) || trim($frontmatter[$field]) === '') {
                /* translators: %s: required frontmatter field name. */
                throw new RuntimeException(
                    /* translators: %s: required frontmatter field name. */
                    sprintf(__('Required frontmatter field `%s` is missing.', 'markdown-upload-importer'), sanitize_key($field))
                );
            }
        }

        $normalized = array(
            'title' => wp_strip_all_tags(trim((string) $frontmatter['title'])),
            'slug' => sanitize_title((string) $frontmatter['slug']),
            'excerpt' => array_key_exists('excerpt', $frontmatter) ? sanitize_textarea_field((string) $frontmatter['excerpt']) : '',
            'postType' => array_key_exists('postType', $frontmatter) ? sanitize_key((string) $frontmatter['postType']) : 'post',
        );

        if ($normalized['slug'] === '') {
            throw new RuntimeException(__('The `slug` value is invalid.', 'markdown-upload-importer'));
        }

        if (!in_array($normalized['postType'], $whitelist['post_types'], true)) {
            /* translators: %s: requested post type slug. */
            throw new RuntimeException(
                /* translators: %s: requested post type slug. */
                sprintf(__('`postType` `%s` is not allowed.', 'markdown-upload-importer'), sanitize_key($normalized['postType']))
            );
        }

        $normalized['category'] = $this->validate_categories($frontmatter, $logger);
        $status = array_key_exists('status', $frontmatter) ? sanitize_key((string) $frontmatter['status']) : 'draft';
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            throw new RuntimeException(__('`status` must be either `draft` or `publish`.', 'markdown-upload-importer'));
        }

        $normalized['status'] = $status;
        $normalized['date'] = $this->validate_date($frontmatter);
        $normalized['lang'] = $this->validate_language($frontmatter);
        $normalized['translations'] = $this->validate_translations($frontmatter, $normalized['lang'], $normalized['slug']);
        $normalized['tags'] = $this->validate_tags($frontmatter);
        $normalized['tags_defined'] = array_key_exists('tags', $frontmatter);
        $normalized['featuredImage'] = $this->validate_featured_image($frontmatter);
        $this->assert_meta_is_not_present($frontmatter);
        $normalized['taxonomies'] = $this->validate_taxonomies($frontmatter, $whitelist, $logger);

        return $normalized;
    }

    /**
     * @param array<string, mixed> $frontmatter
     * @return array<int, string>
     */
    private function validate_categories(array $frontmatter, MUI_Logger $logger): array
    {
        if (!array_key_exists('category', $frontmatter)) {
            return array();
        }

        $categories = array();
        $raw_categories = $frontmatter['category'];

        if (is_string($raw_categories)) {
            $raw_categories = array($raw_categories);
        }

        if (!is_array($raw_categories)) {
            throw new RuntimeException(__('`category` must be an array of strings.', 'markdown-upload-importer'));
        }

        foreach ($raw_categories as $category) {
            if (!is_string($category)) {
                throw new RuntimeException(__('Each item in `category` must be a string.', 'markdown-upload-importer'));
            }

            $normalized = $this->normalize_term_reference($category);
            if ($normalized === '') {
                throw new RuntimeException(__('`category` contains an empty value.', 'markdown-upload-importer'));
            }

            $categories[] = $normalized;
        }

        if (array_key_exists('subCategory', $frontmatter)) {
            throw new RuntimeException(__('`subCategory` is no longer supported. Use `category` instead.', 'markdown-upload-importer'));
        }

        $categories = array_values(array_unique($categories));
        if (empty($categories)) {
            throw new RuntimeException(__('`category` must contain at least one value.', 'markdown-upload-importer'));
        }

        return $categories;
    }

    /**
     * @param array<string, mixed> $frontmatter
     * @return array{post_date: string, post_date_gmt: string}|null
     */
    private function validate_date(array $frontmatter): ?array
    {
        if (!array_key_exists('date', $frontmatter)) {
            return null;
        }

        if (!is_scalar($frontmatter['date'])) {
            throw new RuntimeException(__('`date` must be a string.', 'markdown-upload-importer'));
        }

        $raw_date = trim((string) $frontmatter['date']);
        if ($raw_date === '') {
            throw new RuntimeException(__('`date` is invalid.', 'markdown-upload-importer'));
        }

        $site_timezone = function_exists('wp_timezone')
            ? wp_timezone()
            : new DateTimeZone(date_default_timezone_get());
        $date = date_create_immutable($raw_date, $site_timezone);
        if (!$date instanceof DateTimeImmutable) {
            throw new RuntimeException(__('`date` is invalid.', 'markdown-upload-importer'));
        }

        return array(
            'post_date' => $date->setTimezone($site_timezone)->format('Y-m-d H:i:s'),
            'post_date_gmt' => $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        );
    }

    /**
     * @param array<string, mixed> $frontmatter
     * @return array<int, string>
     */
    private function validate_tags(array $frontmatter): array
    {
        if (!array_key_exists('tags', $frontmatter)) {
            return array();
        }

        if (!is_array($frontmatter['tags'])) {
            throw new RuntimeException(__('`tags` must be an array.', 'markdown-upload-importer'));
        }

        $tags = array();
        foreach ($frontmatter['tags'] as $tag) {
            if (!is_string($tag)) {
                throw new RuntimeException(__('Each item in `tags` must be a string.', 'markdown-upload-importer'));
            }

            $normalized = $this->normalize_term_reference($tag);
            if ($normalized === '') {
                throw new RuntimeException(__('`tags` contains an empty value.', 'markdown-upload-importer'));
            }

            $tags[] = $normalized;
        }

        return array_values(array_unique($tags));
    }

    /**
     * @param array<string, mixed> $frontmatter
     */
    private function validate_language(array $frontmatter): string
    {
        if (!array_key_exists('lang', $frontmatter)) {
            return '';
        }

        if (!is_string($frontmatter['lang'])) {
            throw new RuntimeException(__('`lang` must be a string.', 'markdown-upload-importer'));
        }

        $language = sanitize_key((string) $frontmatter['lang']);
        if ($language === '') {
            throw new RuntimeException(__('`lang` is invalid.', 'markdown-upload-importer'));
        }

        return $language;
    }

    /**
     * @param array<string, mixed> $frontmatter
     */
    private function validate_featured_image(array $frontmatter): string
    {
        if (!array_key_exists('featuredImage', $frontmatter)) {
            return '';
        }

        if (!is_scalar($frontmatter['featuredImage'])) {
            throw new RuntimeException(__('`featuredImage` must be a string.', 'markdown-upload-importer'));
        }

        $featured_image = trim((string) $frontmatter['featuredImage']);
        if ($featured_image === '') {
            throw new RuntimeException(__('`featuredImage` is invalid.', 'markdown-upload-importer'));
        }

        return $featured_image;
    }

    /**
     * @param array<string, mixed> $frontmatter
     * @return array<string, string>
     */
    private function validate_translations(array $frontmatter, string $language, string $slug): array
    {
        if (!array_key_exists('translations', $frontmatter)) {
            return array();
        }

        if ($language === '') {
            throw new RuntimeException(__('`translations` requires `lang` to be set.', 'markdown-upload-importer'));
        }

        if (!is_array($frontmatter['translations'])) {
            throw new RuntimeException(__('`translations` must be an associative array.', 'markdown-upload-importer'));
        }

        $translations = array();
        foreach ($frontmatter['translations'] as $translation_language => $translation_slug) {
            $normalized_language = sanitize_key((string) $translation_language);
            if ($normalized_language === '') {
                throw new RuntimeException(__('`translations` contains an invalid language key.', 'markdown-upload-importer'));
            }

            if (!is_string($translation_slug)) {
                /* translators: %s: translation language slug. */
                throw new RuntimeException(
                    /* translators: %s: translation language slug. */
                    sprintf(__('`translations.%s` must be a string.', 'markdown-upload-importer'), sanitize_key($normalized_language))
                );
            }

            $normalized_slug = sanitize_title($translation_slug);
            if ($normalized_slug === '') {
                /* translators: %s: translation language slug. */
                throw new RuntimeException(
                    /* translators: %s: translation language slug. */
                    sprintf(__('`translations.%s` has an invalid slug.', 'markdown-upload-importer'), sanitize_key($normalized_language))
                );
            }

            if ($normalized_language === $language && $normalized_slug !== $slug) {
                throw new RuntimeException(__('`translations` for the current `lang` must match `slug`.', 'markdown-upload-importer'));
            }

            $translations[$normalized_language] = $normalized_slug;
        }

        return $translations;
    }

    /**
     * @param array<string, mixed> $frontmatter
     */
    private function assert_meta_is_not_present(array $frontmatter): void
    {
        if (!array_key_exists('meta', $frontmatter)) {
            return;
        }

        throw new RuntimeException(__('`meta` is no longer supported.', 'markdown-upload-importer'));
    }

    /**
     * @param array<string, mixed> $frontmatter
     * @param array{post_types: array<int, string>, taxonomies: array<int, string>} $whitelist
     * @return array<string, array<int, string>>
     */
    private function validate_taxonomies(array $frontmatter, array $whitelist, MUI_Logger $logger): array
    {
        if (!array_key_exists('taxonomies', $frontmatter)) {
            return array();
        }

        if (!is_array($frontmatter['taxonomies'])) {
            throw new RuntimeException(__('`taxonomies` must be an associative array.', 'markdown-upload-importer'));
        }

        $taxonomies = array();
        foreach ($frontmatter['taxonomies'] as $taxonomy => $terms) {
            $taxonomy_key = sanitize_key((string) $taxonomy);
            if ($taxonomy_key === '') {
                throw new RuntimeException(__('`taxonomies` contains an invalid key.', 'markdown-upload-importer'));
            }

            if ($taxonomy_key === 'category') {
                throw new RuntimeException(__('Use `category` instead of `taxonomies.category`.', 'markdown-upload-importer'));
            }

            if ($taxonomy_key === 'post_tag') {
                throw new RuntimeException(__('Use `tags` instead of `taxonomies.post_tag`.', 'markdown-upload-importer'));
            }

            if (!in_array($taxonomy_key, $whitelist['taxonomies'], true)) {
                /* translators: %s: unauthorized taxonomy slug. */
                $logger->warning(
                    /* translators: %s: unauthorized taxonomy slug. */
                    sprintf(__('Skipping unauthorized taxonomy `%s`.', 'markdown-upload-importer'), $taxonomy_key)
                );
                continue;
            }

            if (!is_array($terms)) {
                /* translators: %s: taxonomy slug. */
                throw new RuntimeException(
                    /* translators: %s: taxonomy slug. */
                    sprintf(__('`taxonomies.%s` must be an array.', 'markdown-upload-importer'), sanitize_key($taxonomy_key))
                );
            }

            $normalized_terms = array();
            foreach ($terms as $term) {
                if (!is_string($term)) {
                    /* translators: %s: taxonomy slug. */
                    throw new RuntimeException(
                        /* translators: %s: taxonomy slug. */
                        sprintf(__('Each item in `taxonomies.%s` must be a string.', 'markdown-upload-importer'), sanitize_key($taxonomy_key))
                    );
                }

                $term_reference = $this->normalize_term_reference($term);
                if ($term_reference === '') {
                    /* translators: %s: taxonomy slug. */
                    throw new RuntimeException(
                        /* translators: %s: taxonomy slug. */
                        sprintf(__('`taxonomies.%s` contains an empty value.', 'markdown-upload-importer'), sanitize_key($taxonomy_key))
                    );
                }

                $normalized_terms[] = $term_reference;
            }

            $taxonomies[$taxonomy_key] = array_values(array_unique($normalized_terms));
        }

        return $taxonomies;
    }

    private function normalize_term_reference(string $value): string
    {
        return trim(wp_strip_all_tags($value));
    }
}
// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
