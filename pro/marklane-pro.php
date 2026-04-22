<?php
/**
 * Plugin Name: Marklane Pro
 * Plugin URI: https://happas.jp/marklane/
 * Description: Add batch import and custom field import features to Marklane.
 * Version: 1.4.3
 * Requires at least: 5.6
 * Requires PHP: 8.1
 * Author: Kodo
 * Author URI: https://happas.jp/en/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: marklane-pro
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MARKLANE_PRO_PLUGIN_FILE', __FILE__);
define('MARKLANE_PRO_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('MARKLANE_PRO_PLUGIN_URL', plugin_dir_url(__FILE__));

function marklane_pro_is_core_available(): bool
{
    return class_exists('Marklane_Importer') && class_exists('Marklane_Frontmatter_Validator');
}

function marklane_pro_load_classes(): void
{
    require_once MARKLANE_PRO_PLUGIN_PATH . 'includes/class-pro-meta-validator.php';
    require_once MARKLANE_PRO_PLUGIN_PATH . 'includes/class-pro-meta-persister.php';
    require_once MARKLANE_PRO_PLUGIN_PATH . 'includes/class-pro-batch-importer.php';
    require_once MARKLANE_PRO_PLUGIN_PATH . 'includes/class-pro-admin-page.php';
}

function marklane_pro_register_extensions(): void
{
    if (!marklane_pro_is_core_available()) {
        return;
    }

    marklane_pro_load_classes();

    add_filter('marklane_disable_default_admin_page', '__return_true');

    add_action(
        'plugins_loaded',
        static function (): void {
            $importer = marklane_create_importer(
                new Marklane_Pro_Meta_Validator(),
                static function (int $post_id, array $extra_data): void {
                    (new Marklane_Pro_Meta_Persister())->persist($post_id, $extra_data);
                }
            );
            $admin_page = new Marklane_Pro_Admin_Page($importer, new Marklane_Pro_Batch_Importer($importer));
            $admin_page->register();
        }
    );
}

function marklane_pro_render_missing_core_notice(): void
{
    if (marklane_pro_is_core_available()) {
        return;
    }

    echo '<div class="notice notice-error"><p>' .
        esc_html__('Marklane Pro requires the free Marklane plugin to be installed and active.', 'marklane-pro') .
        '</p></div>';
}

marklane_pro_register_extensions();
add_action('admin_notices', 'marklane_pro_render_missing_core_notice');
