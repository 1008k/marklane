<?php

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This file builds validation exception and warning strings for server-side handling, not direct output.
final class Marklane_Validator
{
    private const REQUIRED_FIELDS = array('title', 'slug');
    private const ALLOWED_STATUSES = array('draft', 'publish');
    private Marklane_Frontmatter_Validator $frontmatter_validator;

    public function __construct(?Marklane_Frontmatter_Validator $frontmatter_validator = null)
    {
        $this->frontmatter_validator = $frontmatter_validator ?? new Marklane_Frontmatter_Validator();
    }

    /**
     * @param array<string, mixed> $frontmatter
     * @param array<string, mixed> $whitelist
     * @return array<string, mixed>
     */
    public function validate(array $frontmatter, array $whitelist, Marklane_Logger $logger): array
    {
        foreach (self::REQUIRED_FIELDS as $field) {
            if (!isset($frontmatter[$field]) || !is_string($frontmatter[$field]) || trim($frontmatter[$field]) === '') {
                /* translators: %s: required frontmatter field name. */
                throw new Marklane_Frontmatter_Exception(
                    /* translators: %s: required frontmatter field name. */
                    sprintf(__('Required frontmatter field `%s` is missing.', 'marklane'), sanitize_key($field)),
                    array($field)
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
            throw new Marklane_Frontmatter_Exception(__('The `slug` value is invalid.', 'marklane'), array('slug'));
        }

        if (!in_array($normalized['postType'], $whitelist['post_types'], true)) {
            /* translators: %s: requested post type slug. */
            throw new Marklane_Frontmatter_Exception(
                /* translators: %s: requested post type slug. */
                sprintf(__('`postType` `%s` is not allowed.', 'marklane'), sanitize_key($normalized['postType'])),
                array('postType')
            );
        }

        $normalized['category'] = $this->validate_categories($frontmatter, $logger);
        $status = array_key_exists('status', $frontmatter) ? sanitize_key((string) $frontmatter['status']) : 'draft';
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            throw new Marklane_Frontmatter_Exception(__('`status` must be either `draft` or `publish`.', 'marklane'), array('status'));
        }

        $normalized['status'] = $status;
        $normalized['date'] = $this->validate_date($frontmatter);
        $normalized['lang'] = $this->validate_language($frontmatter);
        $normalized['translations'] = $this->validate_translations($frontmatter, $normalized['lang'], $normalized['slug']);
        $normalized['tags'] = $this->validate_tags($frontmatter);
        $normalized['tags_defined'] = array_key_exists('tags', $frontmatter);
        $normalized['featuredImage'] = $this->validate_featured_image($frontmatter);
        $normalized['extra_data'] = $this->frontmatter_validator->validate($frontmatter, $whitelist, $logger);
        $normalized['taxonomies'] = $this->validate_taxonomies($frontmatter, $whitelist, $logger);

        return $normalized;
    }

    /**
     * @param array<string, mixed> $frontmatter
     * @return array<int, string>
     */
    private function validate_categories(array $frontmatter, Marklane_Logger $logger): array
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
            throw new Marklane_Frontmatter_Exception(__('`category` must be an array of strings.', 'marklane'), array('category'));
        }

        foreach ($raw_categories as $category) {
            if (!is_string($category)) {
                throw new Marklane_Frontmatter_Exception(__('Each item in `category` must be a string.', 'marklane'), array('category'));
            }

            $normalized = $this->normalize_term_reference($category);
            if ($normalized === '') {
                throw new Marklane_Frontmatter_Exception(__('`category` contains an empty value.', 'marklane'), array('category'));
            }

            $categories[] = $normalized;
        }

        if (array_key_exists('subCategory', $frontmatter)) {
            throw new Marklane_Frontmatter_Exception(__('`subCategory` is no longer supported. Use `category` instead.', 'marklane'), array('category'));
        }

        $categories = array_values(array_unique($categories));
        if (empty($categories)) {
            throw new Marklane_Frontmatter_Exception(__('`category` must contain at least one value.', 'marklane'), array('category'));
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
            throw new Marklane_Frontmatter_Exception(__('`date` must be a string.', 'marklane'), array('date'));
        }

        $raw_date = trim((string) $frontmatter['date']);
        if ($raw_date === '') {
            throw new Marklane_Frontmatter_Exception(__('`date` is invalid.', 'marklane'), array('date'));
        }

        $site_timezone = function_exists('wp_timezone')
            ? wp_timezone()
            : new DateTimeZone(date_default_timezone_get());
        $date = date_create_immutable($raw_date, $site_timezone);
        if (!$date instanceof DateTimeImmutable) {
            throw new Marklane_Frontmatter_Exception(__('`date` is invalid.', 'marklane'), array('date'));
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
            throw new Marklane_Frontmatter_Exception(__('`tags` must be an array.', 'marklane'), array('tags'));
        }

        $tags = array();
        foreach ($frontmatter['tags'] as $tag) {
            if (!is_string($tag)) {
                throw new Marklane_Frontmatter_Exception(__('Each item in `tags` must be a string.', 'marklane'), array('tags'));
            }

            $normalized = $this->normalize_term_reference($tag);
            if ($normalized === '') {
                throw new Marklane_Frontmatter_Exception(__('`tags` contains an empty value.', 'marklane'), array('tags'));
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
            throw new Marklane_Frontmatter_Exception(__('`lang` must be a string.', 'marklane'), array('lang', 'translations'));
        }

        $language = sanitize_key((string) $frontmatter['lang']);
        if ($language === '') {
            throw new Marklane_Frontmatter_Exception(__('`lang` is invalid.', 'marklane'), array('lang', 'translations'));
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
            throw new Marklane_Frontmatter_Exception(__('`featuredImage` must be a string.', 'marklane'), array('featuredImage'));
        }

        $featured_image = trim((string) $frontmatter['featuredImage']);
        if ($featured_image === '') {
            throw new Marklane_Frontmatter_Exception(__('`featuredImage` is invalid.', 'marklane'), array('featuredImage'));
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
            throw new Marklane_Frontmatter_Exception(__('`translations` requires `lang` to be set.', 'marklane'), array('translations'));
        }

        if (!is_array($frontmatter['translations'])) {
            throw new Marklane_Frontmatter_Exception(__('`translations` must be an associative array.', 'marklane'), array('translations'));
        }

        $translations = array();
        foreach ($frontmatter['translations'] as $translation_language => $translation_slug) {
            $normalized_language = sanitize_key((string) $translation_language);
            if ($normalized_language === '') {
                throw new Marklane_Frontmatter_Exception(__('`translations` contains an invalid language key.', 'marklane'), array('translations'));
            }

            if (!is_string($translation_slug)) {
                /* translators: %s: translation language slug. */
                throw new Marklane_Frontmatter_Exception(
                    /* translators: %s: translation language slug. */
                    sprintf(__('`translations.%s` must be a string.', 'marklane'), sanitize_key($normalized_language)),
                    array('translations')
                );
            }

            $normalized_slug = sanitize_title($translation_slug);
            if ($normalized_slug === '') {
                /* translators: %s: translation language slug. */
                throw new Marklane_Frontmatter_Exception(
                    /* translators: %s: translation language slug. */
                    sprintf(__('`translations.%s` has an invalid slug.', 'marklane'), sanitize_key($normalized_language)),
                    array('translations')
                );
            }

            if ($normalized_language === $language && $normalized_slug !== $slug) {
                throw new Marklane_Frontmatter_Exception(__('`translations` for the current `lang` must match `slug`.', 'marklane'), array('translations'));
            }

            $translations[$normalized_language] = $normalized_slug;
        }

        return $translations;
    }

    /**
     * @param array<string, mixed> $frontmatter
     * @param array<string, mixed> $whitelist
     * @return array<string, array<int, string>>
     */
    private function validate_taxonomies(array $frontmatter, array $whitelist, Marklane_Logger $logger): array
    {
        if (!array_key_exists('taxonomies', $frontmatter)) {
            return array();
        }

        if (!is_array($frontmatter['taxonomies'])) {
            throw new Marklane_Frontmatter_Exception(__('`taxonomies` must be an associative array.', 'marklane'), array('taxonomies'));
        }

        $taxonomies = array();
        foreach ($frontmatter['taxonomies'] as $taxonomy => $terms) {
            $taxonomy_key = sanitize_key((string) $taxonomy);
            if ($taxonomy_key === '') {
                throw new Marklane_Frontmatter_Exception(__('`taxonomies` contains an invalid key.', 'marklane'), array('taxonomies'));
            }

            if ($taxonomy_key === 'category') {
                throw new Marklane_Frontmatter_Exception(__('Use `category` instead of `taxonomies.category`.', 'marklane'), array('category'));
            }

            if ($taxonomy_key === 'post_tag') {
                throw new Marklane_Frontmatter_Exception(__('Use `tags` instead of `taxonomies.post_tag`.', 'marklane'), array('tags'));
            }

            if (!in_array($taxonomy_key, $whitelist['taxonomies'], true)) {
                /* translators: %s: unauthorized taxonomy slug. */
                $logger->warning(
                    /* translators: %s: unauthorized taxonomy slug. */
                    sprintf(__('Skipping unauthorized taxonomy `%s`.', 'marklane'), $taxonomy_key)
                );
                continue;
            }

            if (!is_array($terms)) {
                /* translators: %s: taxonomy slug. */
                throw new Marklane_Frontmatter_Exception(
                    /* translators: %s: taxonomy slug. */
                    sprintf(__('`taxonomies.%s` must be an array.', 'marklane'), sanitize_key($taxonomy_key)),
                    array('taxonomies.' . $taxonomy_key)
                );
            }

            $normalized_terms = array();
            foreach ($terms as $term) {
                if (!is_string($term)) {
                    /* translators: %s: taxonomy slug. */
                    throw new Marklane_Frontmatter_Exception(
                        /* translators: %s: taxonomy slug. */
                        sprintf(__('Each item in `taxonomies.%s` must be a string.', 'marklane'), sanitize_key($taxonomy_key)),
                        array('taxonomies.' . $taxonomy_key)
                    );
                }

                $term_reference = $this->normalize_term_reference($term);
                if ($term_reference === '') {
                    /* translators: %s: taxonomy slug. */
                    throw new Marklane_Frontmatter_Exception(
                        /* translators: %s: taxonomy slug. */
                        sprintf(__('`taxonomies.%s` contains an empty value.', 'marklane'), sanitize_key($taxonomy_key)),
                        array('taxonomies.' . $taxonomy_key)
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
