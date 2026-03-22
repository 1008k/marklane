<?php
/**
 * Plugin Name: Markdown Importer&Uploader
 * Description: Import Markdown files into WordPress posts using YAML frontmatter.
 * Version: 0.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Author: Happas
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: markdown-importer-uploader
 */

if (!defined('ABSPATH')) {
    exit;
}

define('HMI_PLUGIN_FILE', __FILE__);
define('HMI_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('HMI_PLUGIN_URL', plugin_dir_url(__FILE__));

$hmi_autoload = HMI_PLUGIN_PATH . 'vendor/autoload.php';
if (file_exists($hmi_autoload)) {
    require_once $hmi_autoload;
}

require_once HMI_PLUGIN_PATH . 'includes/class-logger.php';
require_once HMI_PLUGIN_PATH . 'includes/class-frontmatter-parser.php';
require_once HMI_PLUGIN_PATH . 'includes/class-markdown-converter.php';
require_once HMI_PLUGIN_PATH . 'includes/class-validator.php';
require_once HMI_PLUGIN_PATH . 'includes/class-post-mapper.php';
require_once HMI_PLUGIN_PATH . 'includes/class-importer.php';
require_once HMI_PLUGIN_PATH . 'includes/class-admin-page.php';

function hmi_get_whitelist(): array
{
    $whitelist = array(
        'post_types' => array('post'),
        'meta_keys' => array(
            'plugin_url',
            'pricing_note',
            'is_recommended',
        ),
        'taxonomies' => array(
            'category',
            'post_tag',
        ),
    );

    return apply_filters('hmi_whitelist', $whitelist);
}

function hmi_register_markdown_mime_types(array $mimes): array
{
    $mimes['md'] = 'text/plain';

    return $mimes;
}

function hmi_add_markdown_mime_types(array $mimes): array
{
    $mimes['md'] = 'text/plain';

    return $mimes;
}

function hmi_allow_markdown_in_multisite_upload_filetypes($filetypes): string
{
    $items = preg_split('/\s+/', is_string($filetypes) ? trim($filetypes) : '', -1, PREG_SPLIT_NO_EMPTY);
    $items = is_array($items) ? $items : array();

    if (!in_array('md', $items, true)) {
        $items[] = 'md';
    }

    return implode(' ', $items);
}

/**
 * @param array<string, mixed> $data
 * @param array<string, string>|null $mimes
 * @return array<string, mixed>
 */
function hmi_fix_markdown_filetype(array $data, string $file, string $filename, ?array $mimes = null): array
{
    if (strtolower((string) pathinfo($filename, PATHINFO_EXTENSION)) !== 'md') {
        return $data;
    }

    $data['ext'] = 'md';
    $data['type'] = isset($data['type']) && $data['type'] !== '' ? $data['type'] : 'text/plain';

    return $data;
}

function hmi_bootstrap(): void
{
    add_filter('mime_types', 'hmi_register_markdown_mime_types');
    add_filter('upload_mimes', 'hmi_add_markdown_mime_types');
    add_filter('site_option_upload_filetypes', 'hmi_allow_markdown_in_multisite_upload_filetypes');
    add_filter('wp_check_filetype_and_ext', 'hmi_fix_markdown_filetype', 10, 4);

    if (!is_admin()) {
        return;
    }

    $importer = new HMI_Importer(
        new HMI_Frontmatter_Parser(),
        new HMI_Markdown_Converter(),
        new HMI_Validator(),
        new HMI_Post_Mapper(),
        hmi_get_whitelist()
    );

    $admin_page = new HMI_Admin_Page($importer);
    $admin_page->register();
}

add_action('plugins_loaded', 'hmi_bootstrap');
