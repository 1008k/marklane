<?php
/**
 * Plugin Name: Marklane
 * Plugin URI: https://happas.jp/marklane/
 * Description: Markdown Upload Importer for WordPress posts using YAML frontmatter.
 * Version: 1.4.2
 * Requires at least: 5.6
 * Requires PHP: 8.0
 * Author: Kodo
 * Author URI: https://happas.jp/en/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: marklane
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MUI_PLUGIN_FILE', __FILE__);
define('MUI_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('MUI_PLUGIN_URL', plugin_dir_url(__FILE__));

$marklane_autoload = MUI_PLUGIN_PATH . 'vendor/autoload.php';
if (file_exists($marklane_autoload)) {
    require_once $marklane_autoload;
}

require_once MUI_PLUGIN_PATH . 'includes/class-logger.php';
require_once MUI_PLUGIN_PATH . 'includes/class-frontmatter-exception.php';
require_once MUI_PLUGIN_PATH . 'includes/class-frontmatter-parser.php';
require_once MUI_PLUGIN_PATH . 'includes/class-markdown-converter.php';
require_once MUI_PLUGIN_PATH . 'includes/class-meta-validator.php';
require_once MUI_PLUGIN_PATH . 'includes/class-meta-persister.php';
require_once MUI_PLUGIN_PATH . 'includes/class-validator.php';
require_once MUI_PLUGIN_PATH . 'includes/class-post-mapper.php';
require_once MUI_PLUGIN_PATH . 'includes/class-media-resolver.php';
require_once MUI_PLUGIN_PATH . 'includes/class-importer.php';
require_once MUI_PLUGIN_PATH . 'includes/class-admin-request.php';
require_once MUI_PLUGIN_PATH . 'includes/class-admin-upload-helper.php';
require_once MUI_PLUGIN_PATH . 'includes/class-admin-result-renderer.php';
require_once MUI_PLUGIN_PATH . 'includes/class-admin-page.php';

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

    return apply_filters('marklane_whitelist', $whitelist);
}

function marklane_add_markdown_mime_type(array $mimes): array
{
    $mimes['md'] = 'text/plain';

    return $mimes;
}

function marklane_allow_markdown_in_multisite_upload_filetypes($filetypes): string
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
 * @param array<string, string>|false|null $mimes
 * @return array<string, mixed>
 */
function marklane_fix_markdown_filetype(array $data, string $file, string $filename, $mimes = null): array
{
    if (strtolower((string) pathinfo($filename, PATHINFO_EXTENSION)) !== 'md') {
        return $data;
    }

    $data['ext'] = 'md';
    $data['type'] = isset($data['type']) && $data['type'] !== '' ? $data['type'] : 'text/plain';

    return $data;
}

function marklane_register_upload_hooks(): void
{
    add_filter('mime_types', 'marklane_add_markdown_mime_type');
    add_filter('upload_mimes', 'marklane_add_markdown_mime_type');
    if (is_multisite()) {
        add_filter('site_option_upload_filetypes', 'marklane_allow_markdown_in_multisite_upload_filetypes');
    }
    add_filter('wp_check_filetype_and_ext', 'marklane_fix_markdown_filetype', 10, 4);
}

function marklane_create_meta_validator(): MUI_Meta_Validator
{
    $validator = apply_filters('marklane_meta_validator', new MUI_Meta_Validator());

    return $validator instanceof MUI_Meta_Validator ? $validator : new MUI_Meta_Validator();
}

function marklane_create_meta_persister(): MUI_Meta_Persister
{
    $persister = apply_filters('marklane_meta_persister', new MUI_Meta_Persister());

    return $persister instanceof MUI_Meta_Persister ? $persister : new MUI_Meta_Persister();
}

function marklane_create_importer(): MUI_Importer
{
    return new MUI_Importer(
        new MUI_Frontmatter_Parser(),
        new MUI_Markdown_Converter(),
        new MUI_Validator(marklane_create_meta_validator()),
        new MUI_Post_Mapper(),
        marklane_get_whitelist(),
        null,
        marklane_create_meta_persister()
    );
}

/**
 * @return object|null
 */
function marklane_create_batch_importer(MUI_Importer $importer)
{
    $batch_importer = apply_filters('marklane_batch_importer', null, $importer);

    return is_object($batch_importer) && method_exists($batch_importer, 'process')
        ? $batch_importer
        : null;
}

function marklane_register_admin_page(): void
{
    $importer = marklane_create_importer();
    $admin_page = new MUI_Admin_Page($importer, marklane_create_batch_importer($importer));
    $admin_page->register();
}

function marklane_bootstrap(): void
{
    marklane_register_upload_hooks();

    if (!is_admin()) {
        return;
    }

    marklane_register_admin_page();
}

add_action('plugins_loaded', 'marklane_bootstrap');
