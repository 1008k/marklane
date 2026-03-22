<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';

if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__) . '/');
}

if (!class_exists('WP_Error')) {
    class WP_Error
    {
    }
}

if (!class_exists('WP_Term')) {
    class WP_Term
    {
        public int $term_id;
        public string $slug;
        public string $taxonomy;
        public string $name;

        public function __construct(int $term_id, string $slug, string $taxonomy, ?string $name = null)
        {
            $this->term_id = $term_id;
            $this->slug = $slug;
            $this->taxonomy = $taxonomy;
            $this->name = $name ?? $slug;
        }
    }
}

if (!function_exists('taxonomy_exists')) {
    function taxonomy_exists(string $taxonomy): bool
    {
        return in_array($taxonomy, array('category', 'post_tag', 'plugin_type'), true);
    }
}

if (!function_exists('sanitize_title')) {
    function sanitize_title(string $title): string
    {
        $title = trim($title);
        if ($title === '') {
            return '';
        }

        if (preg_match('/^[A-Za-z0-9 _-]+$/u', $title) === 1) {
            $title = strtolower($title);
            $title = preg_replace('/[^a-z0-9 _-]+/', '', $title);
            $title = preg_replace('/[ _]+/', '-', (string) $title);
            return trim((string) $title, '-');
        }

        return strtolower(rawurlencode($title));
    }
}

if (!function_exists('wp_strip_all_tags')) {
    function wp_strip_all_tags(string $text): string
    {
        return trim(strip_tags($text));
    }
}

if (!function_exists('sanitize_key')) {
    function sanitize_key(string $key): string
    {
        $key = strtolower($key);
        return preg_replace('/[^a-z0-9_\-]/', '', $key) ?? '';
    }
}

if (!function_exists('sanitize_textarea_field')) {
    function sanitize_textarea_field(string $text): string
    {
        return trim($text);
    }
}

if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field(string $text): string
    {
        return trim(strip_tags($text));
    }
}

if (!function_exists('is_object_in_taxonomy')) {
    function is_object_in_taxonomy(string $post_type, string $taxonomy): bool
    {
        return $post_type === 'post' && in_array($taxonomy, array('category', 'post_tag', 'plugin_type'), true);
    }
}

if (!function_exists('get_term_by')) {
    function get_term_by(string $field, string $value, string $taxonomy)
    {
        global $hmi_test_terms;

        if ($field === 'slug' && isset($hmi_test_terms[$taxonomy][$value])) {
            return $hmi_test_terms[$taxonomy][$value];
        }

        if ($field === 'name') {
            foreach ($hmi_test_terms[$taxonomy] ?? array() as $term) {
                if ($term->name === $value) {
                    return $term;
                }
            }
        }

        return false;
    }
}

if (!function_exists('wp_insert_term')) {
    function wp_insert_term(string $term, string $taxonomy, array $args = array())
    {
        global $hmi_test_terms, $hmi_test_next_term_id;

        $slug = isset($args['slug']) ? (string) $args['slug'] : $term;
        $hmi_test_next_term_id++;
        $hmi_test_terms[$taxonomy][$slug] = new WP_Term($hmi_test_next_term_id, $slug, $taxonomy, $term);

        return array('term_id' => $hmi_test_next_term_id);
    }
}

if (!function_exists('get_term')) {
    function get_term(int $term_id, string $taxonomy)
    {
        global $hmi_test_terms;

        foreach ($hmi_test_terms[$taxonomy] ?? array() as $term) {
            if ($term->term_id === $term_id) {
                return $term;
            }
        }

        return false;
    }
}

if (!function_exists('is_wp_error')) {
    function is_wp_error($thing): bool
    {
        return $thing instanceof WP_Error;
    }
}

require_once dirname(__DIR__) . '/includes/class-frontmatter-parser.php';
require_once dirname(__DIR__) . '/includes/class-logger.php';
require_once dirname(__DIR__) . '/includes/class-post-mapper.php';
require_once dirname(__DIR__) . '/includes/class-validator.php';
