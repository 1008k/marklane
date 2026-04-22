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
}

function marklane_pro_register_extensions(): void
{
    if (!marklane_pro_is_core_available()) {
        return;
    }

    marklane_pro_load_classes();

    // Override the default frontmatter validator with the Pro version that
    // accepts and validates the 'meta' key.
    add_filter(
        'marklane_frontmatter_validator',
        static function ($validator) {
            return new Marklane_Pro_Meta_Validator();
        }
    );

    // Persist custom fields after a post is saved, using the standard action hook.
    add_action(
        'marklane_importer_after_save_post',
        static function (int $post_id, array $extra_data, int $attachment_id): void {
            if (empty($extra_data)) {
                return;
            }
            (new Marklane_Pro_Meta_Persister())->persist($post_id, $extra_data);
        },
        10,
        3
    );

    // Register the batch importer as the custom processor.
    add_filter(
        'marklane_custom_processor',
        static function ($processor, Marklane_Importer $importer) {
            return new Marklane_Pro_Batch_Importer($importer);
        },
        10,
        2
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
