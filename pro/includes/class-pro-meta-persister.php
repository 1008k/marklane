<?php

if (!defined('ABSPATH')) {
    exit;
}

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
            update_post_meta($post_id, sanitize_key((string) $meta_key), wp_slash($value));
        }
    }
}
