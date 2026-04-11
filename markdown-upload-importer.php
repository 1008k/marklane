<?php
/**
 * Plugin Name: Markdown Upload Importer
 * Plugin URI: https://happas.jp/en/markdown-upload-importer/
 * Description: Import Markdown files into WordPress posts using YAML frontmatter.
 * Version: 1.2.0
 * Requires at least: 5.6
 * Requires PHP: 8.0
 * Author: Happas
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: markdown-upload-importer
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MUI_PLUGIN_FILE', __FILE__);
define('MUI_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('MUI_PLUGIN_URL', plugin_dir_url(__FILE__));

if (!defined('MUI_BUILD_VARIANT')) {
    define('MUI_BUILD_VARIANT', 'pro');
}

$mui_autoload = MUI_PLUGIN_PATH . 'vendor/autoload.php';
if (file_exists($mui_autoload)) {
    require_once $mui_autoload;
}

require_once MUI_PLUGIN_PATH . 'includes/class-logger.php';
require_once MUI_PLUGIN_PATH . 'includes/class-frontmatter-parser.php';
require_once MUI_PLUGIN_PATH . 'includes/class-markdown-converter.php';
require_once MUI_PLUGIN_PATH . 'includes/class-meta-validator.php';
require_once MUI_PLUGIN_PATH . 'includes/class-meta-persister.php';
require_once MUI_PLUGIN_PATH . 'includes/class-validator.php';
require_once MUI_PLUGIN_PATH . 'includes/class-post-mapper.php';
require_once MUI_PLUGIN_PATH . 'includes/class-media-resolver.php';
require_once MUI_PLUGIN_PATH . 'includes/class-importer.php';
require_once MUI_PLUGIN_PATH . 'includes/class-admin-request.php';
require_once MUI_PLUGIN_PATH . 'includes/class-admin-page.php';

if (mui_is_pro_build()) {
    require_once MUI_PLUGIN_PATH . 'includes/class-pro-meta-validator.php';
    require_once MUI_PLUGIN_PATH . 'includes/class-pro-meta-persister.php';
    require_once MUI_PLUGIN_PATH . 'includes/class-pro-batch-importer.php';
}

function mui_is_pro_build(): bool
{
    return MUI_BUILD_VARIANT === 'pro';
}

function mui_get_whitelist(): array
{
    $whitelist = array(
        'post_types' => array('post'),
        'taxonomies' => array(
            'category',
            'post_tag',
        ),
        'meta_keys' => array(),
    );

    return apply_filters('mui_whitelist', $whitelist);
}

function mui_register_markdown_mime_types(array $mimes): array
{
    $mimes['md'] = 'text/plain';

    return $mimes;
}

function mui_add_markdown_mime_types(array $mimes): array
{
    $mimes['md'] = 'text/plain';

    return $mimes;
}

function mui_allow_markdown_in_multisite_upload_filetypes($filetypes): string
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
function mui_fix_markdown_filetype(array $data, string $file, string $filename, ?array $mimes = null): array
{
    if (strtolower((string) pathinfo($filename, PATHINFO_EXTENSION)) !== 'md') {
        return $data;
    }

    $data['ext'] = 'md';
    $data['type'] = isset($data['type']) && $data['type'] !== '' ? $data['type'] : 'text/plain';

    return $data;
}

function mui_bootstrap(): void
{
    add_filter('mime_types', 'mui_register_markdown_mime_types');
    add_filter('upload_mimes', 'mui_add_markdown_mime_types');
    add_filter('site_option_upload_filetypes', 'mui_allow_markdown_in_multisite_upload_filetypes');
    add_filter('wp_check_filetype_and_ext', 'mui_fix_markdown_filetype', 10, 4);

    if (!is_admin()) {
        return;
    }

    $meta_validator = mui_is_pro_build() ? new MUI_Pro_Meta_Validator() : new MUI_Meta_Validator();
    $meta_persister = mui_is_pro_build() ? new MUI_Pro_Meta_Persister() : new MUI_Meta_Persister();

    $importer = new MUI_Importer(
        new MUI_Frontmatter_Parser(),
        new MUI_Markdown_Converter(),
        new MUI_Validator($meta_validator),
        new MUI_Post_Mapper(),
        mui_get_whitelist(),
        null,
        $meta_persister
    );
    $batch_importer = mui_is_pro_build() ? new MUI_Pro_Batch_Importer($importer) : null;

    $admin_page = new MUI_Admin_Page($importer, $batch_importer);
    $admin_page->register();
}

add_action('plugins_loaded', 'mui_bootstrap');
