<?php

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This file builds validation exception strings for server-side handling, not direct output.
class Marklane_Frontmatter_Validator
{
    /**
     * @param array<string, mixed> $frontmatter
     * @param array<string, mixed> $whitelist
     * @return array<string, mixed>
     */
    public function validate(array $frontmatter, array $whitelist, Marklane_Logger $logger): array
    {
        $extra_data = array();

        $meta = $this->validate_meta($frontmatter);
        if ($meta !== array()) {
            $extra_data['meta'] = $meta;
        }

        $taxonomies = $this->validate_taxonomies($frontmatter, $whitelist, $logger);
        if ($taxonomies !== array()) {
            $extra_data['taxonomies'] = $taxonomies;
        }

        return $extra_data;
    }

    /**
     * @param array<string, mixed> $frontmatter
     * @return array<string, string|int|float|bool|array<int, string>>
     */
    private function validate_meta(array $frontmatter): array
    {
        if (!array_key_exists('meta', $frontmatter)) {
            return array();
        }

        if (!is_array($frontmatter['meta'])) {
            throw new Marklane_Frontmatter_Exception(__('`meta` must be an associative array.', 'marklane'), array('meta'));
        }

        $normalized = array();

        foreach ($frontmatter['meta'] as $raw_key => $raw_value) {
            if (!is_string($raw_key)) {
                throw new Marklane_Frontmatter_Exception(__('`meta` must be an associative array.', 'marklane'), array('meta'));
            }

            $meta_key = sanitize_key($raw_key);
            if ($meta_key === '') {
                throw new Marklane_Frontmatter_Exception(__('`meta` contains an invalid key.', 'marklane'), array('meta.' . $raw_key));
            }

            if (array_key_exists($meta_key, $normalized)) {
                throw new Marklane_Frontmatter_Exception(__('`meta` contains duplicate normalized keys.', 'marklane'), array('meta.' . $raw_key));
            }

            $this->assert_meta_key_allowed($meta_key, $raw_key);
            $normalized[$meta_key] = $this->normalize_meta_value($meta_key, $raw_value, $raw_key);
        }

        return $normalized;
    }

    private function assert_meta_key_allowed(string $meta_key, string $raw_key): void
    {
        if (!$this->is_protected_or_reserved_meta_key($meta_key)) {
            return;
        }

        $allowed = (bool) apply_filters('marklane_allow_protected_meta_key', false, $meta_key);
        if ($allowed) {
            return;
        }

        throw new Marklane_Frontmatter_Exception(
            sprintf(
                /* translators: %s: protected custom field key from frontmatter meta. */
                __('`meta.%s` is protected and cannot be imported by default.', 'marklane'),
                $meta_key
            ),
            array('meta.' . $raw_key)
        );
    }

    private function is_protected_or_reserved_meta_key(string $meta_key): bool
    {
        if ($meta_key === '_thumbnail_id' || strpos($meta_key, '_marklane_') === 0) {
            return true;
        }

        if (function_exists('is_protected_meta')) {
            return is_protected_meta($meta_key, 'post');
        }

        return strpos($meta_key, '_') === 0;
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
            if (!is_string($taxonomy)) {
                throw new Marklane_Frontmatter_Exception(__('`taxonomies` must be an associative array.', 'marklane'), array('taxonomies'));
            }

            $taxonomy_key = sanitize_key($taxonomy);
            if ($taxonomy_key === '') {
                throw new Marklane_Frontmatter_Exception(__('`taxonomies` contains an invalid key.', 'marklane'), array('taxonomies.' . $taxonomy));
            }

            if (array_key_exists($taxonomy_key, $taxonomies)) {
                throw new Marklane_Frontmatter_Exception(__('`taxonomies` contains duplicate normalized keys.', 'marklane'), array('taxonomies.' . $taxonomy));
            }

            if ($taxonomy_key === 'category') {
                throw new Marklane_Frontmatter_Exception(__('Use `category` instead of `taxonomies.category`.', 'marklane'), array('taxonomies.' . (string) $taxonomy));
            }

            if ($taxonomy_key === 'post_tag') {
                throw new Marklane_Frontmatter_Exception(__('Use `tags` instead of `taxonomies.post_tag`.', 'marklane'), array('taxonomies.' . (string) $taxonomy));
            }

            if (!in_array($taxonomy_key, $whitelist['taxonomies'] ?? array(), true)) {
                /* translators: %s: sanitized taxonomy key from frontmatter taxonomies. */
                $logger->warning(sprintf(__('Skipping unauthorized taxonomy `%s`.', 'marklane'), $taxonomy_key));
                continue;
            }

            if (!is_array($terms)) {
                throw new Marklane_Frontmatter_Exception(
                    /* translators: %s: sanitized taxonomy key from frontmatter taxonomies. */
                    sprintf(__('`taxonomies.%s` must be an array.', 'marklane'), sanitize_key($taxonomy_key)),
                    array('taxonomies.' . (string) $taxonomy)
                );
            }

            $normalized_terms = array();
            foreach ($terms as $term) {
                if (!is_string($term)) {
                    throw new Marklane_Frontmatter_Exception(
                        /* translators: %s: sanitized taxonomy key from frontmatter taxonomies. */
                        sprintf(__('Each item in `taxonomies.%s` must be a string.', 'marklane'), sanitize_key($taxonomy_key)),
                        array('taxonomies.' . (string) $taxonomy)
                    );
                }

                $normalized_term = trim(wp_strip_all_tags($term));
                if ($normalized_term === '') {
                    throw new Marklane_Frontmatter_Exception(
                        /* translators: %s: sanitized taxonomy key from frontmatter taxonomies. */
                        sprintf(__('`taxonomies.%s` contains an empty value.', 'marklane'), sanitize_key($taxonomy_key)),
                        array('taxonomies.' . (string) $taxonomy)
                    );
                }

                $normalized_terms[] = $normalized_term;
            }

            $taxonomies[$taxonomy_key] = array_values(array_unique($normalized_terms));
        }

        return $taxonomies;
    }

    /**
     * @param mixed $raw_value
     * @return string|int|float|bool|array<int, string>
     */
    private function normalize_meta_value(string $meta_key, $raw_value, string $raw_key)
    {
        if (is_string($raw_value)) {
            return sanitize_text_field($raw_value);
        }

        if (is_int($raw_value) || is_float($raw_value) || is_bool($raw_value)) {
            return $raw_value;
        }

        if (!is_array($raw_value)) {
            throw new Marklane_Frontmatter_Exception(
                /* translators: %s: sanitized custom field key from frontmatter meta. */
                sprintf(__('`meta.%s` has an unsupported value type.', 'marklane'), $meta_key),
                array('meta.' . $raw_key)
            );
        }

        if (!$this->is_list_array($raw_value)) {
            throw new Marklane_Frontmatter_Exception(
                /* translators: %s: sanitized custom field key from frontmatter meta. */
                sprintf(__('`meta.%s` must be a list of strings.', 'marklane'), $meta_key),
                array('meta.' . $raw_key)
            );
        }

        $normalized_values = array();
        foreach ($raw_value as $item) {
            if (!is_string($item)) {
                throw new Marklane_Frontmatter_Exception(
                    /* translators: %s: sanitized custom field key from frontmatter meta. */
                    sprintf(__('Each item in `meta.%s` must be a string.', 'marklane'), $meta_key),
                    array('meta.' . $raw_key)
                );
            }

            $normalized_item = sanitize_text_field($item);
            if ($normalized_item === '') {
                throw new Marklane_Frontmatter_Exception(
                    /* translators: %s: sanitized custom field key from frontmatter meta. */
                    sprintf(__('`meta.%s` contains an empty value.', 'marklane'), $meta_key),
                    array('meta.' . $raw_key)
                );
            }

            $normalized_values[] = $normalized_item;
        }

        return array_values($normalized_values);
    }

    /**
     * @param array<mixed> $value
     */
    private function is_list_array(array $value): bool
    {
        $expected_index = 0;
        foreach (array_keys($value) as $key) {
            if ($key !== $expected_index) {
                return false;
            }

            ++$expected_index;
        }

        return true;
    }
}
// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
