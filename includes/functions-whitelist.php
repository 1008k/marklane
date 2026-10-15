<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Returns the default whitelist configuration for the importer.
 *
 * Public post types registered in WordPress are allowed by default, except
 * attachments. Use the `marklane_whitelist` filter to add or remove post types, taxonomies,
 * or extra data keys without modifying this file.
 *
 * @return array{post_types: string[], taxonomies: string[], meta_keys: array<string, mixed>}
 */
function marklane_get_whitelist(): array
{
    $whitelist = array(
        'post_types' => marklane_get_default_allowed_post_types(),
        'taxonomies' => array(
            'category',
            'post_tag',
        ),
        'meta_keys' => array(),
    );

    if (function_exists('get_taxonomies')) {
        $registered = get_taxonomies(array('public' => true), 'objects');
        if (is_array($registered)) {
            foreach ($registered as $taxonomy => $object) {
                $taxonomy = sanitize_key((string) $taxonomy);
                if ($taxonomy === '' || (is_object($object) && empty($object->show_ui))) {
                    continue;
                }
                $whitelist['taxonomies'][] = $taxonomy;
            }
        }
    }

    $whitelist['taxonomies'] = array_values(array_unique($whitelist['taxonomies']));

    return (array) apply_filters('marklane_whitelist', $whitelist);
}

/**
 * Returns public post types that are reasonable import destinations.
 *
 * @return string[]
 */
function marklane_get_default_allowed_post_types(): array
{
    if (!function_exists('get_post_types')) {
        return array('post');
    }

    $post_types = get_post_types(
        array(
            'public' => true,
        ),
        'objects'
    );

    if (!is_array($post_types)) {
        return array('post');
    }

    $allowed = array();
    foreach ($post_types as $post_type => $post_type_object) {
        $post_type = sanitize_key((string) $post_type);
        if ($post_type === '' || $post_type === 'attachment') {
            continue;
        }

        if (is_object($post_type_object) && isset($post_type_object->show_ui) && $post_type_object->show_ui === false) {
            continue;
        }

        $allowed[] = $post_type;
    }

    $allowed = array_values(array_unique($allowed));

    return $allowed !== array() ? $allowed : array('post');
}
