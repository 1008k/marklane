<?php

if (!defined('ABSPATH')) {
    exit;
}

final class MUI_Validator
{
    private const REQUIRED_FIELDS = array('title', 'slug');
    private const ALLOWED_STATUSES = array('draft', 'publish');

    /**
     * @param array<string, mixed> $frontmatter
     * @param array{post_types: array<int, string>, meta_keys: array<int, string>, taxonomies: array<int, string>} $whitelist
     * @return array<string, mixed>
     */
    public function validate(array $frontmatter, array $whitelist, MUI_Logger $logger): array
    {
        foreach (self::REQUIRED_FIELDS as $field) {
            if (!isset($frontmatter[$field]) || !is_string($frontmatter[$field]) || trim($frontmatter[$field]) === '') {
                /* translators: %s: required frontmatter field name. */
                throw new RuntimeException(
                    /* translators: %s: required frontmatter field name. */
                    mui_translatef('Required frontmatter field `%s` is missing.', sanitize_key($field))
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
            throw new RuntimeException(mui_translate('The `slug` value is invalid.'));
        }

        if (!in_array($normalized['postType'], $whitelist['post_types'], true)) {
            /* translators: %s: requested post type slug. */
            throw new RuntimeException(
                /* translators: %s: requested post type slug. */
                mui_translatef('`postType` `%s` is not allowed.', sanitize_key($normalized['postType']))
            );
        }

        $normalized['category'] = $this->validate_categories($frontmatter, $logger);
        $status = array_key_exists('status', $frontmatter) ? sanitize_key((string) $frontmatter['status']) : 'draft';
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            throw new RuntimeException(mui_translate('`status` must be either `draft` or `publish`.'));
        }

        $normalized['status'] = $status;
        $normalized['date'] = $this->validate_date($frontmatter);
        $normalized['lang'] = $this->validate_language($frontmatter);
        $normalized['translations'] = $this->validate_translations($frontmatter, $normalized['lang'], $normalized['slug']);
        $normalized['tags'] = $this->validate_tags($frontmatter);
        $normalized['tags_defined'] = array_key_exists('tags', $frontmatter);
        $normalized['featuredImage'] = $this->validate_featured_image($frontmatter);
        $normalized['meta'] = $this->validate_meta($frontmatter, $whitelist, $logger);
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
            throw new RuntimeException(mui_translate('`category` must be an array of strings.'));
        }

        foreach ($raw_categories as $category) {
            if (!is_string($category)) {
                throw new RuntimeException(mui_translate('Each item in `category` must be a string.'));
            }

            $normalized = $this->normalize_term_reference($category);
            if ($normalized === '') {
                throw new RuntimeException(mui_translate('`category` contains an empty value.'));
            }

            $categories[] = $normalized;
        }

        if (array_key_exists('subCategory', $frontmatter)) {
            throw new RuntimeException(mui_translate('`subCategory` is no longer supported. Use `category` instead.'));
        }

        $categories = array_values(array_unique($categories));
        if (empty($categories)) {
            throw new RuntimeException(mui_translate('`category` must contain at least one value.'));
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
            throw new RuntimeException(mui_translate('`date` must be a string.'));
        }

        $raw_date = trim((string) $frontmatter['date']);
        if ($raw_date === '') {
            throw new RuntimeException(mui_translate('`date` is invalid.'));
        }

        $site_timezone = function_exists('wp_timezone')
            ? wp_timezone()
            : new DateTimeZone(date_default_timezone_get());
        $date = date_create_immutable($raw_date, $site_timezone);
        if (!$date instanceof DateTimeImmutable) {
            throw new RuntimeException(mui_translate('`date` is invalid.'));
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
            throw new RuntimeException(mui_translate('`tags` must be an array.'));
        }

        $tags = array();
        foreach ($frontmatter['tags'] as $tag) {
            if (!is_string($tag)) {
                throw new RuntimeException(mui_translate('Each item in `tags` must be a string.'));
            }

            $normalized = $this->normalize_term_reference($tag);
            if ($normalized === '') {
                throw new RuntimeException(mui_translate('`tags` contains an empty value.'));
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
            throw new RuntimeException(mui_translate('`lang` must be a string.'));
        }

        $language = sanitize_key((string) $frontmatter['lang']);
        if ($language === '') {
            throw new RuntimeException(mui_translate('`lang` is invalid.'));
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
            throw new RuntimeException(mui_translate('`featuredImage` must be a string.'));
        }

        $featured_image = trim((string) $frontmatter['featuredImage']);
        if ($featured_image === '') {
            throw new RuntimeException(mui_translate('`featuredImage` is invalid.'));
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
            throw new RuntimeException(mui_translate('`translations` requires `lang` to be set.'));
        }

        if (!is_array($frontmatter['translations'])) {
            throw new RuntimeException(mui_translate('`translations` must be an associative array.'));
        }

        $translations = array();
        foreach ($frontmatter['translations'] as $translation_language => $translation_slug) {
            $normalized_language = sanitize_key((string) $translation_language);
            if ($normalized_language === '') {
                throw new RuntimeException(mui_translate('`translations` contains an invalid language key.'));
            }

            if (!is_string($translation_slug)) {
                /* translators: %s: translation language slug. */
                throw new RuntimeException(
                    /* translators: %s: translation language slug. */
                    mui_translatef('`translations.%s` must be a string.', sanitize_key($normalized_language))
                );
            }

            $normalized_slug = sanitize_title($translation_slug);
            if ($normalized_slug === '') {
                /* translators: %s: translation language slug. */
                throw new RuntimeException(
                    /* translators: %s: translation language slug. */
                    mui_translatef('`translations.%s` has an invalid slug.', sanitize_key($normalized_language))
                );
            }

            if ($normalized_language === $language && $normalized_slug !== $slug) {
                throw new RuntimeException(mui_translate('`translations` for the current `lang` must match `slug`.'));
            }

            $translations[$normalized_language] = $normalized_slug;
        }

        return $translations;
    }

    /**
     * @param array<string, mixed> $frontmatter
     * @param array{post_types: array<int, string>, meta_keys: array<int, string>, taxonomies: array<int, string>} $whitelist
     * @return array<string, scalar>
     */
    private function validate_meta(array $frontmatter, array $whitelist, MUI_Logger $logger): array
    {
        if (!array_key_exists('meta', $frontmatter)) {
            return array();
        }

        if (!is_array($frontmatter['meta'])) {
            throw new RuntimeException(mui_translate('`meta` must be an associative array.'));
        }

        $meta = array();
        foreach ($frontmatter['meta'] as $key => $value) {
            $normalized_key = sanitize_key((string) $key);
            if ($normalized_key === '') {
                throw new RuntimeException(mui_translate('`meta` contains an invalid key.'));
            }

            if (!in_array($normalized_key, $whitelist['meta_keys'], true)) {
                /* translators: %s: unauthorized meta key. */
                $logger->warning(
                    /* translators: %s: unauthorized meta key. */
                    mui_translatef('Skipping unauthorized meta key `%s`.', $normalized_key)
                );
                continue;
            }

            if (!is_scalar($value)) {
                /* translators: %s: meta key. */
                throw new RuntimeException(
                    /* translators: %s: meta key. */
                    mui_translatef('`meta.%s` can only store scalar values.', sanitize_key($normalized_key))
                );
            }

            $meta[$normalized_key] = is_string($value) ? trim($value) : $value;
        }

        return $meta;
    }

    /**
     * @param array<string, mixed> $frontmatter
     * @param array{post_types: array<int, string>, meta_keys: array<int, string>, taxonomies: array<int, string>} $whitelist
     * @return array<string, array<int, string>>
     */
    private function validate_taxonomies(array $frontmatter, array $whitelist, MUI_Logger $logger): array
    {
        if (!array_key_exists('taxonomies', $frontmatter)) {
            return array();
        }

        if (!is_array($frontmatter['taxonomies'])) {
            throw new RuntimeException(mui_translate('`taxonomies` must be an associative array.'));
        }

        $taxonomies = array();
        foreach ($frontmatter['taxonomies'] as $taxonomy => $terms) {
            $taxonomy_key = sanitize_key((string) $taxonomy);
            if ($taxonomy_key === '') {
                throw new RuntimeException(mui_translate('`taxonomies` contains an invalid key.'));
            }

            if ($taxonomy_key === 'category') {
                throw new RuntimeException(mui_translate('Use `category` instead of `taxonomies.category`.'));
            }

            if ($taxonomy_key === 'post_tag') {
                throw new RuntimeException(mui_translate('Use `tags` instead of `taxonomies.post_tag`.'));
            }

            if (!in_array($taxonomy_key, $whitelist['taxonomies'], true)) {
                /* translators: %s: unauthorized taxonomy slug. */
                $logger->warning(
                    /* translators: %s: unauthorized taxonomy slug. */
                    mui_translatef('Skipping unauthorized taxonomy `%s`.', $taxonomy_key)
                );
                continue;
            }

            if (!is_array($terms)) {
                /* translators: %s: taxonomy slug. */
                throw new RuntimeException(
                    /* translators: %s: taxonomy slug. */
                    mui_translatef('`taxonomies.%s` must be an array.', sanitize_key($taxonomy_key))
                );
            }

            $normalized_terms = array();
            foreach ($terms as $term) {
                if (!is_string($term)) {
                    /* translators: %s: taxonomy slug. */
                    throw new RuntimeException(
                        /* translators: %s: taxonomy slug. */
                        mui_translatef('Each item in `taxonomies.%s` must be a string.', sanitize_key($taxonomy_key))
                    );
                }

                $term_reference = $this->normalize_term_reference($term);
                if ($term_reference === '') {
                    /* translators: %s: taxonomy slug. */
                    throw new RuntimeException(
                        /* translators: %s: taxonomy slug. */
                        mui_translatef('`taxonomies.%s` contains an empty value.', sanitize_key($taxonomy_key))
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
