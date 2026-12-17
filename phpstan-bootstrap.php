<?php
/**
 * Bootstrap file for PHPStan static analysis.
 */

// Define constants expected by the plugin.
define('WPINC', 'wp-includes');
define('MARKLANE_PLUGIN_PATH', __DIR__ . '/');
define('MARKLANE_PLUGIN_URL', 'https://example.com/wp-content/plugins/marklane/');

// Stub Polylang functions.
if (!function_exists('pll_get_post_language')) {
    function pll_get_post_language($post_id, $output = 'name') {
        return 'en';
    }
}
if (!function_exists('pll_set_post_language')) {
    function pll_set_post_language($post_id, $lang) {
        return true;
    }
}
if (!function_exists('pll_save_post_translations')) {
    function pll_save_post_translations($translations) {
        return true;
    }
}
