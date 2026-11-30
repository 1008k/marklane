<?php

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This file builds exception messages for server-side handling, not direct output.
class Marklane_Meta_Persister
{
    /**
     * Only the built-in writer has known persistence semantics.
     *
     * @param callable $callback
     * @param array<string, mixed> $extra_data
     */
    public static function matches_callback(callable $callback, int $post_id, array $extra_data): bool
    {
        if (!is_array($callback) || !is_object($callback[0])
            || get_class($callback[0]) !== self::class || $callback[1] !== 'persist'
        ) {
            return false;
        }

        foreach ($extra_data['meta'] ?? array() as $key => $value) {
            $key = sanitize_key((string) $key);
            if ($key === '' || !current_user_can('edit_post_meta', $post_id, $key)
                || !metadata_exists('post', $post_id, $key)
            ) {
                return false;
            }
            $actual = get_post_meta($post_id, $key, true);
            if (is_array($value)) {
                if ($actual !== $value) {
                    return false;
                }
            } elseif (!is_scalar($actual) || (string) $actual !== (string) $value) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $extra_data
     */
    public function persist(int $post_id, array $extra_data): void
    {
        $meta = isset($extra_data['meta']) && is_array($extra_data['meta'])
            ? $extra_data['meta']
            : array();

        foreach ($meta as $meta_key => $value) {
            $meta_key = sanitize_key((string) $meta_key);
            if ($meta_key === '') {
                throw new RuntimeException(__('Invalid custom field key.', 'marklane'));
            }

            if (!current_user_can('edit_post_meta', $post_id, $meta_key)) {
                throw new RuntimeException(
                    sprintf(
                        /* translators: %s: custom field key that the current user cannot edit. */
                        __('You do not have permission to edit custom field `%s`.', 'marklane'),
                        $meta_key
                    )
                );
            }

            update_post_meta($post_id, $meta_key, wp_slash($value));
        }
    }
}
// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
