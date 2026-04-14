<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';

if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__) . '/');
}

if (!class_exists('WP_Error')) {
    class WP_Error
    {
    }
}

if (!class_exists('WP_Post')) {
    class WP_Post
    {
        public int $ID;
        public string $post_name;
        public string $post_type;
        public string $post_title;
        public string $post_status;
        public string $post_content;
        public string $post_date;
        public string $post_date_gmt;

        public function __construct(int $id, string $post_name, string $post_type, string $post_title = '', string $post_status = 'draft', string $post_content = '')
        {
            $this->ID = $id;
            $this->post_name = $post_name;
            $this->post_type = $post_type;
            $this->post_title = $post_title;
            $this->post_status = $post_status;
            $this->post_content = $post_content;
            $this->post_date = '';
            $this->post_date_gmt = '';
        }
    }
}

if (!class_exists('WP_Term')) {
    class WP_Term
    {
        public int $term_id;
        public string $slug;
        public string $taxonomy;
        public string $name;

        public function __construct(int $term_id, string $slug, string $taxonomy, ?string $name = null)
        {
            $this->term_id = $term_id;
            $this->slug = $slug;
            $this->taxonomy = $taxonomy;
            $this->name = $name ?? $slug;
        }
    }
}

if (!function_exists('taxonomy_exists')) {
    function taxonomy_exists(string $taxonomy): bool
    {
        return in_array($taxonomy, array('category', 'post_tag', 'plugin_type'), true);
    }
}

if (!function_exists('__')) {
    function __(string $text, string $domain = ''): string
    {
        return $text;
    }
}

if (!function_exists('esc_html__')) {
    function esc_html__(string $text, string $domain = ''): string
    {
        return $text;
    }
}

if (!function_exists('mui_translate')) {
    function mui_translate(string $text): string
    {
        return $text;
    }
}

if (!function_exists('mui_translatef')) {
    function mui_translatef(string $text, ...$args): string
    {
        return vsprintf($text, $args);
    }
}

if (!function_exists('sanitize_title')) {
    function sanitize_title(string $title): string
    {
        $title = trim($title);
        if ($title === '') {
            return '';
        }

        if (preg_match('/^[A-Za-z0-9 _-]+$/u', $title) === 1) {
            $title = strtolower($title);
            $title = preg_replace('/[^a-z0-9 _-]+/', '', $title);
            $title = preg_replace('/[ _]+/', '-', (string) $title);
            return trim((string) $title, '-');
        }

        return strtolower(rawurlencode($title));
    }
}

if (!function_exists('wp_strip_all_tags')) {
    function wp_strip_all_tags(string $text): string
    {
        return trim(strip_tags($text));
    }
}

if (!function_exists('sanitize_key')) {
    function sanitize_key(string $key): string
    {
        $key = strtolower($key);
        return preg_replace('/[^a-z0-9_\-]/', '', $key) ?? '';
    }
}

if (!function_exists('sanitize_textarea_field')) {
    function sanitize_textarea_field(string $text): string
    {
        return trim($text);
    }
}

if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field(string $text): string
    {
        return trim(strip_tags($text));
    }
}

if (!function_exists('sanitize_file_name')) {
    function sanitize_file_name(string $filename): string
    {
        $filename = preg_replace('/[\x00-\x1F\x7F]/u', '', $filename) ?? '';
        $filename = str_replace(array('\\', '/'), '-', $filename);
        $filename = preg_replace('/[^A-Za-z0-9._-]+/u', '-', $filename) ?? '';

        return trim($filename, '-');
    }
}

if (!function_exists('trailingslashit')) {
    function trailingslashit(string $value): string
    {
        return rtrim($value, "/\\") . '/';
    }
}

if (!function_exists('wp_is_writable')) {
    function wp_is_writable(string $path): bool
    {
        return is_writable($path);
    }
}

if (!function_exists('wp_unslash')) {
    function wp_unslash($value)
    {
        return is_string($value) ? stripslashes($value) : $value;
    }
}

if (!function_exists('wp_kses_post')) {
    function wp_kses_post(string $text): string
    {
        return $text;
    }
}

if (!function_exists('absint')) {
    function absint($maybeint): int
    {
        return abs((int) $maybeint);
    }
}

if (!function_exists('post_type_exists')) {
    function post_type_exists(string $post_type): bool
    {
        return in_array($post_type, array('post'), true);
    }
}

if (!function_exists('is_object_in_taxonomy')) {
    function is_object_in_taxonomy(string $post_type, string $taxonomy): bool
    {
        return $post_type === 'post' && in_array($taxonomy, array('category', 'post_tag', 'plugin_type'), true);
    }
}

if (!function_exists('get_term_by')) {
    function get_term_by(string $field, string $value, string $taxonomy)
    {
        global $mui_test_terms;

        if ($field === 'slug' && isset($mui_test_terms[$taxonomy][$value])) {
            return $mui_test_terms[$taxonomy][$value];
        }

        if ($field === 'name') {
            foreach ($mui_test_terms[$taxonomy] ?? array() as $term) {
                if ($term->name === $value) {
                    return $term;
                }
            }
        }

        return false;
    }
}

if (!function_exists('wp_insert_term')) {
    function wp_insert_term(string $term, string $taxonomy, array $args = array())
    {
        global $mui_test_terms, $mui_test_next_term_id;

        $slug = isset($args['slug']) ? (string) $args['slug'] : $term;
        $mui_test_next_term_id++;
        $mui_test_terms[$taxonomy][$slug] = new WP_Term($mui_test_next_term_id, $slug, $taxonomy, $term);

        return array('term_id' => $mui_test_next_term_id);
    }
}

if (!function_exists('get_term')) {
    function get_term(int $term_id, string $taxonomy)
    {
        global $mui_test_terms;

        foreach ($mui_test_terms[$taxonomy] ?? array() as $term) {
            if ($term->term_id === $term_id) {
                return $term;
            }
        }

        return false;
    }
}

if (!function_exists('is_wp_error')) {
    function is_wp_error($thing): bool
    {
        return $thing instanceof WP_Error;
    }
}

if (!function_exists('get_posts')) {
    function get_posts(array $args = array()): array
    {
        $posts = $GLOBALS['mui_test_posts'] ?? array();

        return array_values(
            array_filter(
                $posts,
                static function ($post) use ($args): bool {
                    if (!$post instanceof WP_Post) {
                        return false;
                    }

                    if (isset($args['name']) && $post->post_name !== $args['name']) {
                        return false;
                    }

                    if (isset($args['post_type']) && $post->post_type !== $args['post_type']) {
                        return false;
                    }

                    return true;
                }
            )
        );
    }
}

if (!function_exists('get_post')) {
    function get_post(int $post_id)
    {
        return $GLOBALS['mui_test_posts'][$post_id] ?? null;
    }
}

if (!function_exists('get_post_meta')) {
    function get_post_meta(int $post_id, string $key, bool $single = false)
    {
        $meta = $GLOBALS['mui_test_post_meta'][$post_id][$key] ?? null;

        return $single ? $meta : array($meta);
    }
}

if (!function_exists('update_post_meta')) {
    function update_post_meta(int $post_id, string $key, $value): bool
    {
        $GLOBALS['mui_test_post_meta'][$post_id][$key] = $value;
        return true;
    }
}

if (!function_exists('delete_post_meta')) {
    function delete_post_meta(int $post_id, string $key): bool
    {
        unset($GLOBALS['mui_test_post_meta'][$post_id][$key]);

        return true;
    }
}

if (!function_exists('wp_insert_post')) {
    function wp_insert_post(array $postarr, bool $wp_error = false, bool $fire_after_hooks = true)
    {
        if (!empty($postarr['ID'])) {
            $post_id = (int) $postarr['ID'];
            $GLOBALS['mui_test_posts'][$post_id] = new WP_Post(
                $post_id,
                (string) $postarr['post_name'],
                (string) $postarr['post_type'],
                (string) ($postarr['post_title'] ?? ''),
                (string) ($postarr['post_status'] ?? 'draft'),
                (string) ($postarr['post_content'] ?? '')
            );

            return $post_id;
        }

        $GLOBALS['mui_test_next_post_id'] = ($GLOBALS['mui_test_next_post_id'] ?? 200) + 1;
        $post_id = $GLOBALS['mui_test_next_post_id'];
        $GLOBALS['mui_test_posts'][$post_id] = new WP_Post(
            $post_id,
            (string) $postarr['post_name'],
            (string) $postarr['post_type'],
            (string) ($postarr['post_title'] ?? ''),
            (string) ($postarr['post_status'] ?? 'draft'),
            (string) ($postarr['post_content'] ?? '')
        );

        return $post_id;
    }
}

if (!function_exists('wp_set_object_terms')) {
    function wp_set_object_terms(int $object_id, array $terms, string $taxonomy, bool $append = false): array
    {
        $GLOBALS['mui_test_object_terms'][$object_id][$taxonomy] = $terms;
        return $terms;
    }
}

if (!function_exists('current_time')) {
    function current_time(string $type, bool $gmt = false): string
    {
        return '2026-03-24 00:00:00';
    }
}

if (!function_exists('wp_timezone')) {
    function wp_timezone(): DateTimeZone
    {
        return new DateTimeZone('Asia/Tokyo');
    }
}

if (!function_exists('get_edit_post_link')) {
    function get_edit_post_link(int $post_id, string $context = ''): string
    {
        return 'https://example.com/wp-admin/post.php?post=' . $post_id;
    }
}

if (!function_exists('wp_delete_post')) {
    function wp_delete_post(int $post_id, bool $force_delete = false): bool
    {
        unset($GLOBALS['mui_test_posts'][$post_id], $GLOBALS['mui_test_post_meta'][$post_id]);
        return true;
    }
}

if (!function_exists('wp_delete_attachment')) {
    function wp_delete_attachment(int $post_id, bool $force_delete = false): bool
    {
        return true;
    }
}

if (!function_exists('wp_delete_file')) {
    function wp_delete_file(string $file): bool
    {
        return !file_exists($file) || unlink($file);
    }
}

if (!function_exists('get_attached_file')) {
    function get_attached_file(int $attachment_id)
    {
        return $GLOBALS['mui_test_attachment_paths'][$attachment_id] ?? '';
    }
}

if (!function_exists('wp_upload_dir')) {
    function wp_upload_dir(): array
    {
        $base_dir = $GLOBALS['mui_test_upload_base_dir'] ?? sys_get_temp_dir() . '/mui-uploads';
        $base_url = $GLOBALS['mui_test_upload_base_url'] ?? 'https://example.com/wp-content/uploads';

        return array(
            'path' => $base_dir,
            'url' => $base_url,
            'subdir' => '',
            'basedir' => $base_dir,
            'baseurl' => $base_url,
            'error' => false,
        );
    }
}

if (!function_exists('wp_get_attachment_url')) {
    function wp_get_attachment_url(int $attachment_id): string
    {
        if (isset($GLOBALS['mui_test_attachment_urls'][$attachment_id])) {
            return (string) $GLOBALS['mui_test_attachment_urls'][$attachment_id];
        }

        $path = get_attached_file($attachment_id);
        if (!is_string($path) || $path === '' || !file_exists($path)) {
            return '';
        }

        $upload_dir = wp_upload_dir();
        $base_dir = isset($upload_dir['basedir']) ? (string) $upload_dir['basedir'] : '';
        $base_url = isset($upload_dir['baseurl']) ? (string) $upload_dir['baseurl'] : '';
        if ($base_dir === '' || $base_url === '') {
            return '';
        }

        $normalized_path = str_replace('\\', '/', $path);
        $normalized_base_dir = rtrim(str_replace('\\', '/', $base_dir), '/');
        if (!str_starts_with($normalized_path, $normalized_base_dir . '/')) {
            return '';
        }

        $relative_path = ltrim(substr($normalized_path, strlen($normalized_base_dir)), '/');

        return rtrim($base_url, '/') . '/' . $relative_path;
    }
}

if (!function_exists('set_post_thumbnail')) {
    function set_post_thumbnail(int $post_id, int $attachment_id): bool
    {
        $GLOBALS['mui_test_post_meta'][$post_id]['_thumbnail_id'] = $attachment_id;

        return true;
    }
}

if (!function_exists('fifu_dev_set_image')) {
    function fifu_dev_set_image(int $post_id, string $image_url): void
    {
        $GLOBALS['mui_test_post_meta'][$post_id]['fifu_image_url'] = $image_url;
    }
}

if (!function_exists('pll_is_translated_post_type')) {
    function pll_is_translated_post_type(string $post_type): bool
    {
        return in_array($post_type, $GLOBALS['mui_test_polylang_post_types'] ?? array('post'), true);
    }
}

if (!function_exists('pll_languages_list')) {
    function pll_languages_list(array $args = array()): array
    {
        return $GLOBALS['mui_test_polylang_languages'] ?? array('ja', 'en');
    }
}

if (!function_exists('pll_get_post_language')) {
    function pll_get_post_language(int $post_id, string $field = 'slug'): string
    {
        return $GLOBALS['mui_test_post_languages'][$post_id] ?? '';
    }
}

if (!function_exists('pll_set_post_language')) {
    function pll_set_post_language(int $post_id, string $language): void
    {
        $GLOBALS['mui_test_post_languages'][$post_id] = $language;
    }
}

if (!function_exists('pll_get_post_translations')) {
    function pll_get_post_translations(int $post_id): array
    {
        foreach ($GLOBALS['mui_test_polylang_translations'] ?? array() as $translations) {
            if (in_array($post_id, $translations, true)) {
                return $translations;
            }
        }

        return array();
    }
}

if (!function_exists('pll_save_post_translations')) {
    function pll_save_post_translations(array $translations): void
    {
        $GLOBALS['mui_test_polylang_translations'][] = $translations;
    }
}

require_once dirname(__DIR__) . '/includes/class-frontmatter-parser.php';
require_once dirname(__DIR__) . '/includes/class-admin-request.php';
require_once dirname(__DIR__) . '/includes/class-logger.php';
require_once dirname(__DIR__) . '/includes/class-markdown-converter.php';
require_once dirname(__DIR__) . '/includes/class-meta-validator.php';
require_once dirname(__DIR__) . '/includes/class-meta-persister.php';
require_once dirname(__DIR__) . '/includes/class-pro-meta-validator.php';
require_once dirname(__DIR__) . '/includes/class-pro-meta-persister.php';
require_once dirname(__DIR__) . '/includes/class-pro-batch-importer.php';
require_once dirname(__DIR__) . '/includes/class-media-resolver.php';
require_once dirname(__DIR__) . '/includes/class-post-mapper.php';
require_once dirname(__DIR__) . '/includes/class-validator.php';
require_once dirname(__DIR__) . '/includes/class-importer.php';
require_once __DIR__ . '/ImporterTestCase.php';
