<?php

if (!defined('ABSPATH')) {
    exit;
}

final class MUI_Validator
{
    private const REQUIRED_FIELDS = array('title', 'slug', 'category', 'subCategory', 'excerpt');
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
                throw new RuntimeException(sprintf(
                    __('Required frontmatter field `%s` is missing.', 'markdown-upload-importer'),
                    sanitize_key($field)
                ));
            }
        }

        $normalized = array(
            'title' => wp_strip_all_tags(trim((string) $frontmatter['title'])),
            'slug' => sanitize_title((string) $frontmatter['slug']),
            'category' => $this->normalize_term_reference((string) $frontmatter['category']),
            'subCategory' => $this->normalize_term_reference((string) $frontmatter['subCategory']),
            'excerpt' => sanitize_textarea_field((string) $frontmatter['excerpt']),
            'postType' => array_key_exists('postType', $frontmatter) ? sanitize_key((string) $frontmatter['postType']) : 'post',
        );

        if ($normalized['slug'] === '') {
            throw new RuntimeException(__('The `slug` value is invalid.', 'markdown-upload-importer'));
        }

        if ($normalized['category'] === '' || $normalized['subCategory'] === '') {
            throw new RuntimeException(__('`category` and `subCategory` must be non-empty strings.', 'markdown-upload-importer'));
        }

        if (!in_array($normalized['postType'], $whitelist['post_types'], true)) {
            throw new RuntimeException(sprintf(
                __('`postType` `%s` is not allowed.', 'markdown-upload-importer'),
                sanitize_key($normalized['postType'])
            ));
        }

        $status = array_key_exists('status', $frontmatter) ? sanitize_key((string) $frontmatter['status']) : 'draft';
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            throw new RuntimeException(__('`status` must be either `draft` or `publish`.', 'markdown-upload-importer'));
        }

        $normalized['status'] = $status;
        $normalized['tags'] = $this->validate_tags($frontmatter);
        $normalized['tags_defined'] = array_key_exists('tags', $frontmatter);
        $normalized['meta'] = $this->validate_meta($frontmatter, $whitelist, $logger);
        $normalized['taxonomies'] = $this->validate_taxonomies($frontmatter, $whitelist, $logger);

        if (array_key_exists('date', $frontmatter)) {
            $logger->warning(__('`date` was accepted but is not stored in the MVP.', 'markdown-upload-importer'));
            $normalized['date'] = is_scalar($frontmatter['date']) ? (string) $frontmatter['date'] : '';
        }

        if (isset($normalized['taxonomies']['category'])) {
            $logger->warning(__('`category` / `subCategory` and `taxonomies.category` are merged during import.', 'markdown-upload-importer'));
        }

        return $normalized;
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
     * @param array{post_types: array<int, string>, meta_keys: array<int, string>, taxonomies: array<int, string>} $whitelist
     * @return array<string, scalar>
     */
    private function validate_meta(array $frontmatter, array $whitelist, MUI_Logger $logger): array
    {
        if (!array_key_exists('meta', $frontmatter)) {
            return array();
        }

        if (!is_array($frontmatter['meta'])) {
            throw new RuntimeException(__('`meta` must be an associative array.', 'markdown-upload-importer'));
        }

        $meta = array();
        foreach ($frontmatter['meta'] as $key => $value) {
            $normalized_key = sanitize_key((string) $key);
            if ($normalized_key === '') {
                throw new RuntimeException(__('`meta` contains an invalid key.', 'markdown-upload-importer'));
            }

            if (!in_array($normalized_key, $whitelist['meta_keys'], true)) {
                $logger->warning(sprintf(
                    __('Skipping unauthorized meta key `%s`.', 'markdown-upload-importer'),
                    $normalized_key
                ));
                continue;
            }

            if (!is_scalar($value)) {
                throw new RuntimeException(sprintf(
                    __('`meta.%s` can only store scalar values.', 'markdown-upload-importer'),
                    sanitize_key($normalized_key)
                ));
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
            throw new RuntimeException(__('`taxonomies` must be an associative array.', 'markdown-upload-importer'));
        }

        $taxonomies = array();
        foreach ($frontmatter['taxonomies'] as $taxonomy => $terms) {
            $taxonomy_key = sanitize_key((string) $taxonomy);
            if ($taxonomy_key === '') {
                throw new RuntimeException(__('`taxonomies` contains an invalid key.', 'markdown-upload-importer'));
            }

            if (!in_array($taxonomy_key, $whitelist['taxonomies'], true)) {
                $logger->warning(sprintf(
                    __('Skipping unauthorized taxonomy `%s`.', 'markdown-upload-importer'),
                    $taxonomy_key
                ));
                continue;
            }

            if (!is_array($terms)) {
                throw new RuntimeException(sprintf(
                    __('`taxonomies.%s` must be an array.', 'markdown-upload-importer'),
                    sanitize_key($taxonomy_key)
                ));
            }

            $normalized_terms = array();
            foreach ($terms as $term) {
                if (!is_string($term)) {
                    throw new RuntimeException(sprintf(
                        __('Each item in `taxonomies.%s` must be a string.', 'markdown-upload-importer'),
                        sanitize_key($taxonomy_key)
                    ));
                }

                $term_reference = $this->normalize_term_reference($term);
                if ($term_reference === '') {
                    throw new RuntimeException(sprintf(
                        __('`taxonomies.%s` contains an empty value.', 'markdown-upload-importer'),
                        sanitize_key($taxonomy_key)
                    ));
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
