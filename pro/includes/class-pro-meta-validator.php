<?php

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This file builds validation exception strings for server-side handling, not direct output.
class Marklane_Pro_Meta_Validator extends Marklane_Frontmatter_Validator
{
    /**
     * @param array<string, mixed> $frontmatter
     * @param array<string, mixed> $whitelist
     * @return array<string, mixed>
     */
    public function validate(array $frontmatter, array $whitelist, Marklane_Logger $logger): array
    {
        if (!array_key_exists('meta', $frontmatter)) {
            return array();
        }

        if (!is_array($frontmatter['meta'])) {
            throw new Marklane_Frontmatter_Exception(__('`meta` must be an associative array.', 'marklane-pro'), array('meta'));
        }

        $normalized = array();

        foreach ($frontmatter['meta'] as $raw_key => $raw_value) {
            $meta_key = sanitize_key((string) $raw_key);
            if ($meta_key === '') {
                throw new Marklane_Frontmatter_Exception(__('`meta` contains an invalid key.', 'marklane-pro'), array('meta'));
            }

            $normalized[$meta_key] = $this->normalize_meta_value($meta_key, $raw_value);
        }

        return $normalized;
    }

    /**
     * @param mixed $raw_value
     * @return string|int|float|bool|array<int, string>
     */
    private function normalize_meta_value(string $meta_key, $raw_value)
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
                sprintf(__('`meta.%s` has an unsupported value type.', 'marklane-pro'), $meta_key),
                array('meta')
            );
        }

        if (!$this->is_list_array($raw_value)) {
            throw new Marklane_Frontmatter_Exception(
                /* translators: %s: sanitized custom field key from frontmatter meta. */
                sprintf(__('`meta.%s` must be a list of strings.', 'marklane-pro'), $meta_key),
                array('meta')
            );
        }

        $normalized_values = array();
        foreach ($raw_value as $item) {
            if (!is_string($item)) {
                throw new Marklane_Frontmatter_Exception(
                    /* translators: %s: sanitized custom field key from frontmatter meta. */
                    sprintf(__('Each item in `meta.%s` must be a string.', 'marklane-pro'), $meta_key),
                    array('meta')
                );
            }

            $normalized_item = sanitize_text_field($item);
            if ($normalized_item === '') {
                throw new Marklane_Frontmatter_Exception(
                    /* translators: %s: sanitized custom field key from frontmatter meta. */
                    sprintf(__('`meta.%s` contains an empty value.', 'marklane-pro'), $meta_key),
                    array('meta')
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
