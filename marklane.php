<?php
/**
 * Plugin Name: Marklane
 * Plugin URI: https://happas.jp/marklane/
 * Description: Markdown Upload Importer for WordPress posts using YAML frontmatter.
 * Version: 1.4.2
 * Requires at least: 5.6
 * Tested up to: 6.9
 * Requires PHP: 8.1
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

define('MARKLANE_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('MARKLANE_PLUGIN_URL', plugin_dir_url(__FILE__));

$marklane_autoload = MARKLANE_PLUGIN_PATH . 'vendor/autoload.php';
if (file_exists($marklane_autoload)) {
    require_once $marklane_autoload;
}

require_once MARKLANE_PLUGIN_PATH . 'includes/class-logger.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-frontmatter-exception.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-frontmatter-parser.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-markdown-converter.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-frontmatter-validator.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-validator.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-post-mapper.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-media-resolver.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-importer.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-admin-request.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-admin-upload-helper.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-admin-result-renderer.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-admin-page.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/functions-whitelist.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/functions-upload.php';

function marklane_load_textdomain(): void
{
    load_plugin_textdomain('marklane', false, dirname(plugin_basename(__FILE__)) . '/languages');
}

add_action('init', 'marklane_load_textdomain');

function marklane_register_upload_hooks(): void
{
    add_filter('mime_types', 'marklane_add_markdown_to_upload_mimes');
    add_filter('upload_mimes', 'marklane_add_markdown_to_upload_mimes');
    if (is_multisite()) {
        add_filter('site_option_upload_filetypes', 'marklane_allow_markdown_in_multisite_upload_filetypes');
    }
    add_filter('wp_check_filetype_and_ext', 'marklane_fix_markdown_filetype', 10, 4);
}

function marklane_resolve_frontmatter_validator(): Marklane_Frontmatter_Validator
{
    $validator = apply_filters('marklane_frontmatter_validator', new Marklane_Frontmatter_Validator());

    return $validator instanceof Marklane_Frontmatter_Validator ? $validator : new Marklane_Frontmatter_Validator();
}

function marklane_create_importer(): Marklane_Importer
{
    return new Marklane_Importer(
        new Marklane_Frontmatter_Parser(),
        new Marklane_Markdown_Converter(),
        new Marklane_Validator(marklane_resolve_frontmatter_validator()),
        new Marklane_Post_Mapper(),
        marklane_get_whitelist()
    );
}

/**
 * @return object|null
 */
function marklane_resolve_custom_processor(Marklane_Importer $importer)
{
    $processor = apply_filters('marklane_custom_processor', null, $importer);

    return is_object($processor) && method_exists($processor, 'process')
        ? $processor
        : null;
}

function marklane_register_admin_page(): void
{
    $importer = marklane_create_importer();
    $admin_page = new Marklane_Admin_Page($importer, marklane_resolve_custom_processor($importer));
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
