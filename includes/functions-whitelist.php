<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Returns the default whitelist configuration for the importer.
 *
 * Use the `marklane_whitelist` filter to add custom post types, taxonomies,
 * or extra data keys without modifying this file.
 *
 * @return array{post_types: string[], taxonomies: string[], meta_keys: array<string, mixed>}
 */
function marklane_get_whitelist(): array
{
    $whitelist = array(
        'post_types' => array('post'),
        'taxonomies' => array(
            'category',
            'post_tag',
        ),
        'meta_keys' => array(),
    );

    return (array) apply_filters('marklane_whitelist', $whitelist);
}
