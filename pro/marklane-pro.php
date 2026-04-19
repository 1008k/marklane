<?php
/**
 * Plugin Name: Marklane Pro
 * Plugin URI: https://happas.jp/marklane/
 * Description: Add batch import and custom field import features to Marklane.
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

define('MUI_PRO_PLUGIN_FILE', __FILE__);
define('MUI_PRO_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('MUI_PRO_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once MUI_PRO_PLUGIN_PATH . 'includes/class-pro-meta-validator.php';
require_once MUI_PRO_PLUGIN_PATH . 'includes/class-pro-meta-persister.php';
require_once MUI_PRO_PLUGIN_PATH . 'includes/class-pro-batch-importer.php';

function mui_pro_is_core_available(): bool
{
    return class_exists('MUI_Importer') && class_exists('MUI_Meta_Validator') && class_exists('MUI_Meta_Persister');
}

function mui_pro_register_extensions(): void
{
    if (!mui_pro_is_core_available()) {
        return;
    }

    add_filter(
        'mui_meta_validator',
        static function ($validator) {
            return new MUI_Pro_Meta_Validator();
        }
    );

    add_filter(
        'mui_meta_persister',
        static function ($persister) {
            return new MUI_Pro_Meta_Persister();
        }
    );

    add_filter(
        'mui_batch_importer',
        static function ($batch_importer, MUI_Importer $importer) {
            return new MUI_Pro_Batch_Importer($importer);
        },
        10,
        2
    );
}

function mui_pro_render_missing_core_notice(): void
{
    if (mui_pro_is_core_available()) {
        return;
    }

    echo '<div class="notice notice-error"><p>' .
        esc_html__('Marklane Pro requires the free Marklane plugin to be installed and active.', 'marklane') .
        '</p></div>';
}

mui_pro_register_extensions();
add_action('admin_notices', 'mui_pro_render_missing_core_notice');
