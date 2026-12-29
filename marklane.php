<?php
/**
 * Plugin Name: Marklane
 * Plugin URI: https://happas.jp/marklane/
 * Description: Import multiple Markdown files into WordPress posts with custom fields, taxonomies, and a Dry Run preview.
 * Version: 2.1.0
 * Requires at least: 6.4
 * Requires PHP: 8.2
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
define('MARKLANE_VERSION', '2.1.0');
// Older Marklane Pro versions accept only extension API v1.
define('MARKLANE_EXTENSION_API_VERSION', 2);

$marklane_autoload = MARKLANE_PLUGIN_PATH . 'vendor/autoload.php';
$marklane_dependencies_ready = file_exists($marklane_autoload);
if ($marklane_dependencies_ready) {
    require_once $marklane_autoload;
    // Function-only files are not covered by the classmap autoloader.
    require_once MARKLANE_PLUGIN_PATH . 'includes/functions-whitelist.php';
    require_once MARKLANE_PLUGIN_PATH . 'includes/functions-upload.php';
}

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
    $importer = marklane_create_importer();
    $admin_page = new Marklane_Admin_Page($importer);
    $admin_page->register();
}

function marklane_bootstrap(): void
{
    (new Marklane_Extended_Markdown_Integration())->register();
    (new Marklane_Link_Cards())->register();
    (new Marklane_Math_Integration())->register();
    (new Marklane_Mermaid_Integration())->register();

    if (!is_admin()) {
        return;
    }

    add_filter('plugin_row_meta', static function (array $links, string $file): array {
        if (plugin_basename(__FILE__) === $file) {
            $links[] = '<a href="' . esc_url('https://github.com/sponsors/1008k') . '">' . esc_html__('Sponsor', 'marklane') . '</a>';
        }

        return $links;
    }, 10, 2);

    marklane_register_upload_hooks();
    marklane_register_admin_page();
}

add_action('init', static function (): void {
    load_plugin_textdomain('marklane', false, dirname(plugin_basename(__FILE__)) . '/languages');
});

if ($marklane_dependencies_ready) {
    add_action('init', 'marklane_bootstrap', 20);
} else {
    add_action('admin_notices', static function (): void {
        if (!current_user_can('activate_plugins')) {
            return;
        }
        echo '<div class="notice notice-error"><p>' . esc_html__('Marklane could not find its bundled dependencies. Please use the official release package or install the dependencies with Composer.', 'marklane') . '</p></div>';
    });
}
