<?php
/**
 * Plugin Name: Marklane
 * Plugin URI: https://happas.jp/marklane/
 * Description: Turn Markdown drafts into WordPress posts with titles, categories, images, and publish status set in one workflow—without opening the post editor.
 * Version: 1.9.0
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

define('MARKLANE_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('MARKLANE_PLUGIN_URL', plugin_dir_url(__FILE__));
define('MARKLANE_VERSION', '1.9.0');
define('MARKLANE_EXTENSION_API_VERSION', 1);

$marklane_autoload = MARKLANE_PLUGIN_PATH . 'vendor/autoload.php';
if (file_exists($marklane_autoload)) {
    require_once $marklane_autoload;
}

require_once MARKLANE_PLUGIN_PATH . 'includes/class-logger.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-frontmatter-exception.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-frontmatter-parser.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-extended-markdown-integration.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-math-integration.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-markdown-converter.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-mermaid-integration.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-frontmatter-validator.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-meta-persister.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-validator.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-capability-guard.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-post-mapper.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-media-resolver.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-importer.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-batch-importer.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-admin-request.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-admin-upload-helper.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-admin-result-renderer.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/class-admin-page.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/functions-whitelist.php';
require_once MARKLANE_PLUGIN_PATH . 'includes/functions-upload.php';

function marklane_register_upload_hooks(): void
{
    add_filter('mime_types', 'marklane_add_markdown_to_upload_mimes');
    add_filter('upload_mimes', 'marklane_add_markdown_to_upload_mimes');
    add_filter('wp_check_filetype_and_ext', 'marklane_fix_markdown_filetype', 10, 4);
}

function marklane_create_importer(?Marklane_Frontmatter_Validator $frontmatter_validator = null, $extra_data_persister = null): Marklane_Importer
{
    return new Marklane_Importer(
        new Marklane_Frontmatter_Parser(),
        new Marklane_Markdown_Converter(),
        new Marklane_Validator($frontmatter_validator),
        new Marklane_Post_Mapper(),
        marklane_get_whitelist(),
        null,
        $extra_data_persister ?? array(new Marklane_Meta_Persister(), 'persist')
    );
}

function marklane_register_admin_page(): void
{
    if (apply_filters('marklane_disable_default_admin_page', false)) {
        return;
    }

    $importer = marklane_create_importer();
    $admin_page = new Marklane_Admin_Page($importer);
    $admin_page->register();
}

function marklane_bootstrap(): void
{
    (new Marklane_Extended_Markdown_Integration())->register();
    (new Marklane_Math_Integration())->register();
    (new Marklane_Mermaid_Integration())->register();

    if (!is_admin()) {
        return;
    }

    marklane_register_upload_hooks();
    marklane_register_admin_page();
}

add_action('init', static function (): void {
    load_plugin_textdomain('marklane', false, dirname(plugin_basename(__FILE__)) . '/languages');
});

add_action('plugins_loaded', 'marklane_bootstrap');
