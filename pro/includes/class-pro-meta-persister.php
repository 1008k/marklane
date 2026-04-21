<?php

if (!defined('ABSPATH')) {
    exit;
}

class Marklane_Pro_Meta_Persister extends Marklane_Meta_Persister
{
    /**
     * @param array<string, mixed> $meta
     */
    public function persist(int $post_id, array $meta): void
    {
        foreach ($meta as $meta_key => $value) {
            update_post_meta($post_id, sanitize_key((string) $meta_key), $value);
        }
    }
}
