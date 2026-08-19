<?php
/**
 * Plugin Name: Marklane Pro
 * Plugin URI: https://happas.jp/marklane/
 * Description: Add batch import and custom field support to Marklane's Markdown publishing workflow.
 * Version: 1.6.3
 * Requires at least: 5.6
 * Requires PHP: 8.0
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
define('MARKLANE_PRO_SUPPORTED_CORE_API_VERSION', 1);

function marklane_pro_has_core_classes(): bool
{
    return class_exists('Marklane_Importer') && class_exists('Marklane_Frontmatter_Validator');
}

function marklane_pro_is_supported_core_api_version(?int $api_version): bool
{
    return $api_version === null || $api_version === MARKLANE_PRO_SUPPORTED_CORE_API_VERSION;
}

function marklane_pro_has_compatible_core_api(): bool
{
    $api_version = defined('MARKLANE_EXTENSION_API_VERSION')
        ? (int) constant('MARKLANE_EXTENSION_API_VERSION')
        : null;

    return marklane_pro_is_supported_core_api_version($api_version);
}

function marklane_pro_is_core_available(): bool
{
    return marklane_pro_has_core_classes() && marklane_pro_has_compatible_core_api();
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

    $importer = marklane_create_importer(
        new Marklane_Pro_Meta_Validator(),
        static function (int $post_id, array $extra_data): void {
            (new Marklane_Pro_Meta_Persister())->persist($post_id, $extra_data);
        }
    );
    $admin_page = new Marklane_Pro_Admin_Page($importer, new Marklane_Pro_Batch_Importer($importer));
    $admin_page->register();
}

/**
 * @param array<string, mixed> $whitelist
 * @return array<string, mixed>
 */
function marklane_pro_extend_whitelist(array $whitelist): array
{
    $taxonomies = isset($whitelist['taxonomies']) && is_array($whitelist['taxonomies'])
        ? $whitelist['taxonomies']
        : array();

    if (function_exists('get_taxonomies')) {
        $registered_taxonomies = get_taxonomies(
            array(
                'public' => true,
            ),
            'objects'
        );

        if (is_array($registered_taxonomies)) {
            foreach ($registered_taxonomies as $taxonomy => $taxonomy_object) {
                $taxonomy = sanitize_key((string) $taxonomy);
                if ($taxonomy === '' || in_array($taxonomy, array('category', 'post_tag'), true)) {
                    continue;
                }

                if (is_object($taxonomy_object) && isset($taxonomy_object->show_ui) && $taxonomy_object->show_ui === false) {
                    continue;
                }

                $taxonomies[] = $taxonomy;
            }
        }
    }

    $whitelist['taxonomies'] = array_values(array_unique($taxonomies));

    return $whitelist;
}

function marklane_pro_render_missing_core_notice(): void
{
    if (marklane_pro_is_core_available()) {
        return;
    }

    $message = marklane_pro_has_core_classes() && !marklane_pro_has_compatible_core_api()
        ? __('Marklane Pro is not compatible with the active Marklane core API version. Update Marklane Pro or the free Marklane plugin so their extension API versions match.', 'marklane-pro')
        : __('Marklane Pro requires the free Marklane plugin to be installed and active.', 'marklane-pro');

    echo '<div class="notice notice-error"><p>' . esc_html($message) . '</p></div>';
}

add_filter('marklane_disable_default_admin_page', '__return_true');
add_filter('marklane_whitelist', 'marklane_pro_extend_whitelist');
add_action('plugins_loaded', 'marklane_pro_register_extensions', 20);
add_action('admin_notices', 'marklane_pro_render_missing_core_notice');
