<?php
/**
 * Plugin Name: Marklane Pro
 * Plugin URI: https://happas.jp/marklane/
 * Description: Add batch import and custom field support to Marklane's Markdown publishing workflow.
 * Version: 1.4.8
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

    echo '<div class="notice notice-error"><p>' .
        esc_html__('Marklane Pro requires the free Marklane plugin to be installed and active.', 'marklane-pro') .
        '</p></div>';
}

add_filter('marklane_disable_default_admin_page', '__return_true');
add_filter('marklane_whitelist', 'marklane_pro_extend_whitelist');
add_action('plugins_loaded', 'marklane_pro_register_extensions', 20);
add_action('admin_notices', 'marklane_pro_render_missing_core_notice');
