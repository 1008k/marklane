<?php

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This file builds exception messages for server-side handling, not direct output.
class Marklane_Pro_Meta_Persister
{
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
                throw new RuntimeException(__('Invalid custom field key.', 'marklane-pro'));
            }

            if (!current_user_can('edit_post_meta', $post_id, $meta_key)) {
                throw new RuntimeException(
                    sprintf(
                        /* translators: %s: custom field key that the current user cannot edit. */
                        __('You do not have permission to edit custom field `%s`.', 'marklane-pro'),
                        $meta_key
                    )
                );
            }

            update_post_meta($post_id, $meta_key, wp_slash($value));
        }
    }
}
// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
