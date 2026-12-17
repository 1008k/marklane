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
        public string $post_excerpt = '';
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

if (!class_exists('WP_Query')) {
    class WP_Query
    {
        /** @var array<int, WP_Post> */
        public array $posts;

        /**
         * @param array<int, WP_Post> $posts
         */
        public function __construct(array $posts = array())
        {
            $this->posts = $posts;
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

if (!function_exists('current_user_can')) {
    function current_user_can(string $capability, ...$args): bool
    {
        $capability_key = $capability;
        if ($args !== array()) {
            $capability_key .= ':' . implode(':', array_map('strval', $args));
        }

        $capabilities = $GLOBALS['Marklane_test_capabilities'] ?? array();
        if (array_key_exists($capability_key, $capabilities)) {
            return (bool) $capabilities[$capability_key];
        }

        if (array_key_exists($capability, $capabilities)) {
            return (bool) $capabilities[$capability];
        }

        return true;
    }
}

if (!function_exists('get_post_type_object')) {
    function get_post_type_object(string $post_type)
    {
        if ($post_type === '') {
            return null;
        }

        $objects = $GLOBALS['Marklane_test_post_type_objects'] ?? array();
        if (array_key_exists($post_type, $objects)) {
            return $objects[$post_type];
        }

        return (object) array(
            'name' => $post_type,
            'cap' => (object) array(
                'edit_posts' => $post_type === 'post' ? 'edit_posts' : 'edit_' . $post_type . 's',
                'publish_posts' => $post_type === 'post' ? 'publish_posts' : 'publish_' . $post_type . 's',
            ),
        );
    }
}

if (!function_exists('get_taxonomy')) {
    function get_taxonomy(string $taxonomy)
    {
        if (!taxonomy_exists($taxonomy)) {
            return false;
        }

        $objects = $GLOBALS['Marklane_test_taxonomy_objects'] ?? array();
        if (array_key_exists($taxonomy, $objects)) {
            return $objects[$taxonomy];
        }

        $capability_suffix = $taxonomy === 'category' ? 'categories' : $taxonomy;

        return (object) array(
            'name' => $taxonomy,
            'cap' => (object) array(
                'assign_terms' => 'assign_' . $capability_suffix,
                'manage_terms' => 'manage_' . $capability_suffix,
            ),
        );
    }
}

if (!function_exists('__')) {
    function __(string $text, string $domain = ''): string
    {
        return $text;
    }
}

if (!function_exists('__return_true')) {
    function __return_true(): bool
    {
        return true;
    }
}

if (!function_exists('esc_html__')) {
    function esc_html__(string $text, string $domain = ''): string
    {
        return $text;
    }
}

if (!function_exists('esc_html')) {
    function esc_html(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('esc_attr')) {
    function esc_attr(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('esc_url')) {
    function esc_url(string $url): string
    {
        return $url;
    }
}

if (!function_exists('esc_url_raw')) {
    function esc_url_raw(string $url): string
    {
        return $url;
    }
}

if (!function_exists('Marklane_translate')) {
    function Marklane_translate(string $text): string
    {
        return $text;
    }
}

if (!function_exists('Marklane_translatef')) {
    function Marklane_translatef(string $text, ...$args): string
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
        if (is_array($value)) {
            return array_map('wp_unslash', $value);
        }

        return is_string($value) ? stripslashes($value) : $value;
    }
}

if (!function_exists('wp_slash')) {
    function wp_slash($value)
    {
        if (is_array($value)) {
            return array_map('wp_slash', $value);
        }

        return is_string($value) ? addslashes($value) : $value;
    }
}

if (!function_exists('wp_kses_post')) {
    function wp_kses_post(string $text): string
    {
        return $text;
    }
}

if (!function_exists('wp_json_encode')) {
    function wp_json_encode($value, int $flags = 0, int $depth = 512): string|false
    {
        return json_encode($value, $flags, $depth);
    }
}

if (!function_exists('wp_parse_url')) {
    function wp_parse_url(string $url, int $component = -1)
    {
        return parse_url($url, $component);
    }
}

if (!function_exists('get_transient')) {
    function get_transient(string $key)
    {
        return $GLOBALS['Marklane_test_transients'][$key] ?? false;
    }
}

if (!function_exists('set_transient')) {
    function set_transient(string $key, $value, int $expiration = 0): bool
    {
        $GLOBALS['Marklane_test_transients'][$key] = $value;
        return true;
    }
}

if (!function_exists('wp_safe_remote_get')) {
    function wp_safe_remote_get(string $url, array $args = array())
    {
        $GLOBALS['Marklane_test_http_requests'][] = array($url, $args);
        return $GLOBALS['Marklane_test_http_response'] ?? new WP_Error('http_error', 'Unavailable');
    }
}

if (!function_exists('wp_remote_retrieve_response_code')) {
    function wp_remote_retrieve_response_code(array $response): int
    {
        return $response['response']['code'];
    }
}

if (!function_exists('wp_remote_retrieve_header')) {
    function wp_remote_retrieve_header(array $response, string $name): string
    {
        return $response['headers'][$name] ?? '';
    }
}

if (!function_exists('wp_remote_retrieve_body')) {
    function wp_remote_retrieve_body(array $response): string
    {
        return $response['body'];
    }
}

if (!function_exists('get_option')) {
    function get_option(string $option, $default = false)
    {
        return $GLOBALS['Marklane_test_options'][$option] ?? $default;
    }
}

if (!function_exists('update_option')) {
    function update_option(string $option, $value, bool $autoload = null): bool
    {
        $GLOBALS['Marklane_test_options'][$option] = $value;

        return true;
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

if (!function_exists('get_post_types')) {
    function get_post_types(array $args = array(), string $output = 'names'): array
    {
        $post_types = $GLOBALS['Marklane_test_registered_post_types'] ?? array(
            'post' => (object) array('public' => true, 'show_ui' => true),
            'page' => (object) array('public' => true, 'show_ui' => true),
        );

        $filtered = array();
        foreach ($post_types as $name => $object) {
            foreach ($args as $property => $expected) {
                if (!is_object($object) || !property_exists($object, $property) || $object->{$property} !== $expected) {
                    continue 2;
                }
            }

            $filtered[(string) $name] = $output === 'objects' ? $object : (string) $name;
        }

        return $filtered;
    }
}

if (!function_exists('get_taxonomies')) {
    function get_taxonomies(array $args = array(), string $output = 'names'): array
    {
        $taxonomies = $GLOBALS['Marklane_test_registered_taxonomies'] ?? array(
            'category' => (object) array('public' => true, 'show_ui' => true),
            'post_tag' => (object) array('public' => true, 'show_ui' => true),
            'plugin_type' => (object) array('public' => true, 'show_ui' => true),
        );

        $filtered = array();
        foreach ($taxonomies as $name => $object) {
            foreach ($args as $property => $expected) {
                if (!is_object($object) || !property_exists($object, $property) || $object->{$property} !== $expected) {
                    continue 2;
                }
            }

            $filtered[(string) $name] = $output === 'objects' ? $object : (string) $name;
        }

        return $filtered;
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
        global $Marklane_test_terms;

        if ($field === 'slug' && isset($Marklane_test_terms[$taxonomy][$value])) {
            return $Marklane_test_terms[$taxonomy][$value];
        }

        if ($field === 'name') {
            foreach ($Marklane_test_terms[$taxonomy] ?? array() as $term) {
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
        global $Marklane_test_terms, $Marklane_test_next_term_id;

        $slug = isset($args['slug']) ? (string) $args['slug'] : $term;
        $Marklane_test_next_term_id++;
        $Marklane_test_terms[$taxonomy][$slug] = new WP_Term($Marklane_test_next_term_id, $slug, $taxonomy, $term);

        return array('term_id' => $Marklane_test_next_term_id);
    }
}

if (!function_exists('wp_delete_term')) {
    function wp_delete_term(int $term_id, string $taxonomy)
    {
        global $Marklane_test_terms;

        foreach ($Marklane_test_terms[$taxonomy] ?? array() as $slug => $term) {
            if ($term instanceof WP_Term && $term->term_id === $term_id) {
                unset($Marklane_test_terms[$taxonomy][$slug]);
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('get_term')) {
    function get_term(int $term_id, string $taxonomy)
    {
        global $Marklane_test_terms;

        foreach ($Marklane_test_terms[$taxonomy] ?? array() as $term) {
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
        $GLOBALS['Marklane_test_get_posts_call_count'] = (int) ($GLOBALS['Marklane_test_get_posts_call_count'] ?? 0) + 1;

        if (isset($GLOBALS['Marklane_test_get_posts_override']) && is_callable($GLOBALS['Marklane_test_get_posts_override'])) {
            return (array) call_user_func($GLOBALS['Marklane_test_get_posts_override'], $args);
        }

        $posts = $GLOBALS['Marklane_test_posts'] ?? array();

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
        return $GLOBALS['Marklane_test_posts'][$post_id] ?? null;
    }
}

if (!function_exists('get_post_meta')) {
    function get_post_meta(int $post_id, string $key, bool $single = false)
    {
        $meta = $GLOBALS['Marklane_test_post_meta'][$post_id][$key] ?? null;

        return $single ? $meta : array($meta);
    }
}

if (!function_exists('metadata_exists')) {
    function metadata_exists(string $meta_type, int $object_id, string $meta_key): bool
    {
        return isset($GLOBALS['Marklane_test_post_meta'][$object_id])
            && array_key_exists($meta_key, $GLOBALS['Marklane_test_post_meta'][$object_id]);
    }
}

if (!function_exists('get_current_user_id')) {
    function get_current_user_id(): int
    {
        return $GLOBALS['Marklane_test_current_user_id'] ?? 1;
    }
}

if (!function_exists('get_user_meta')) {
    function get_user_meta(int $user_id, string $key, bool $single = false)
    {
        $meta = $GLOBALS['Marklane_test_user_meta'][$user_id][$key] ?? null;

        return $single ? $meta : array($meta);
    }
}

if (!function_exists('update_user_meta')) {
    function update_user_meta(int $user_id, string $key, $value): bool
    {
        $GLOBALS['Marklane_test_user_meta'][$user_id][$key] = $value;

        return true;
    }
}

if (!function_exists('add_user_meta')) {
    function add_user_meta(int $user_id, string $key, $value, bool $unique = false): bool
    {
        if ($unique && array_key_exists($key, $GLOBALS['Marklane_test_user_meta'][$user_id] ?? array())) {
            return false;
        }

        $GLOBALS['Marklane_test_user_meta'][$user_id][$key] = $value;

        return true;
    }
}

if (!function_exists('delete_user_meta')) {
    function delete_user_meta(int $user_id, string $key): bool
    {
        unset($GLOBALS['Marklane_test_user_meta'][$user_id][$key]);

        return true;
    }
}

if (!function_exists('update_post_meta')) {
    function update_post_meta(int $post_id, string $key, $value): bool
    {
        $GLOBALS['Marklane_test_post_meta'][$post_id][$key] = wp_unslash($value);
        return true;
    }
}

if (!function_exists('delete_post_meta')) {
    function delete_post_meta(int $post_id, string $key): bool
    {
        unset($GLOBALS['Marklane_test_post_meta'][$post_id][$key]);

        return true;
    }
}

if (!function_exists('wp_insert_post')) {
    function wp_insert_post(array $postarr, bool $wp_error = false, bool $fire_after_hooks = true)
    {
        $postarr = wp_unslash($postarr);

        if (!empty($postarr['ID'])) {
            $post_id = (int) $postarr['ID'];
            $GLOBALS['Marklane_test_posts'][$post_id] = new WP_Post(
                $post_id,
                (string) $postarr['post_name'],
                (string) $postarr['post_type'],
                (string) ($postarr['post_title'] ?? ''),
                (string) ($postarr['post_status'] ?? 'draft'),
                (string) ($postarr['post_content'] ?? '')
            );
            $GLOBALS['Marklane_test_posts'][$post_id]->post_excerpt = (string) ($postarr['post_excerpt'] ?? '');

            return $post_id;
        }

        $GLOBALS['Marklane_test_next_post_id'] = ($GLOBALS['Marklane_test_next_post_id'] ?? 200) + 1;
        $post_id = $GLOBALS['Marklane_test_next_post_id'];
        $GLOBALS['Marklane_test_posts'][$post_id] = new WP_Post(
            $post_id,
            (string) $postarr['post_name'],
            (string) $postarr['post_type'],
            (string) ($postarr['post_title'] ?? ''),
            (string) ($postarr['post_status'] ?? 'draft'),
            (string) ($postarr['post_content'] ?? '')
        );
        $GLOBALS['Marklane_test_posts'][$post_id]->post_excerpt = (string) ($postarr['post_excerpt'] ?? '');

        return $post_id;
    }
}

if (!function_exists('wp_update_post')) {
    function wp_update_post(array $postarr, bool $wp_error = false, bool $fire_after_hooks = true)
    {
        return wp_insert_post($postarr, $wp_error, $fire_after_hooks);
    }
}

if (!function_exists('wp_set_object_terms')) {
    function wp_set_object_terms(int $object_id, array $terms, string $taxonomy, bool $append = false): array
    {
        $GLOBALS['Marklane_test_object_terms'][$object_id][$taxonomy] = $terms;
        return $terms;
    }
}

if (!function_exists('wp_get_object_terms')) {
    function wp_get_object_terms(int $object_id, string $taxonomy, array $args = array()): array
    {
        $term_ids = $GLOBALS['Marklane_test_object_terms'][$object_id][$taxonomy] ?? array();
        if (($args['fields'] ?? '') === 'ids') {
            return array_map('intval', $term_ids);
        }

        return $term_ids;
    }
}

if (!function_exists('current_time')) {
    function current_time(string $type, bool $gmt = false): string
    {
        return '2026-03-24 00:00:00';
    }
}

if (!function_exists('wp_generate_password')) {
    function wp_generate_password(int $length = 12, bool $special_chars = true, bool $extra_special_chars = false): string
    {
        return str_repeat('a', max(1, $length));
    }
}

if (!function_exists('wp_mkdir_p')) {
    function wp_mkdir_p(string $target): bool
    {
        return is_dir($target) || mkdir($target, 0777, true);
    }
}

if (!function_exists('wp_unique_filename')) {
    function wp_unique_filename(string $dir, string $filename): string
    {
        if (!file_exists(trailingslashit($dir) . $filename)) {
            return $filename;
        }

        $info = pathinfo($filename);
        $name = $info['filename'] ?? 'file';
        $extension = isset($info['extension']) ? '.' . $info['extension'] : '';
        $index = 1;

        do {
            $candidate = $name . '-' . $index . $extension;
            ++$index;
        } while (file_exists(trailingslashit($dir) . $candidate));

        return $candidate;
    }
}

if (!function_exists('wp_normalize_path')) {
    function wp_normalize_path(string $path): string
    {
        return str_replace('\\', '/', $path);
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
        unset($GLOBALS['Marklane_test_posts'][$post_id], $GLOBALS['Marklane_test_post_meta'][$post_id]);
        return true;
    }
}

if (!function_exists('wp_delete_attachment')) {
    function wp_delete_attachment(int $post_id, bool $force_delete = false): bool
    {
        return true;
    }
}

if (!function_exists('wp_insert_attachment')) {
    function wp_insert_attachment(array $attachment, string $file)
    {
        $GLOBALS['Marklane_test_next_attachment_id'] = ($GLOBALS['Marklane_test_next_attachment_id'] ?? 500) + 1;
        $attachment_id = $GLOBALS['Marklane_test_next_attachment_id'];
        $GLOBALS['Marklane_test_attachment_paths'][$attachment_id] = $file;

        return $attachment_id;
    }
}

if (!function_exists('update_attached_file')) {
    function update_attached_file(int $attachment_id, string $file): bool
    {
        $GLOBALS['Marklane_test_attachment_paths'][$attachment_id] = $file;

        return true;
    }
}

if (!function_exists('wp_generate_attachment_metadata')) {
    function wp_generate_attachment_metadata(int $attachment_id, string $file): array
    {
        return array(
            'file' => basename($file),
        );
    }
}

if (!function_exists('wp_update_attachment_metadata')) {
    function wp_update_attachment_metadata(int $attachment_id, array $metadata): bool
    {
        $GLOBALS['Marklane_test_attachment_metadata'][$attachment_id] = $metadata;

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
        return $GLOBALS['Marklane_test_attachment_paths'][$attachment_id] ?? '';
    }
}


if (!function_exists('wp_check_filetype_and_ext')) {
    function wp_check_filetype_and_ext(string $file, string $filename, ?array $mimes = null): array
    {
        $extension = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));
        foreach ($mimes ?? array() as $extensions => $mime) {
            if (in_array($extension, explode('|', (string) $extensions), true)) {
                return array('ext' => $extension, 'type' => $mime);
            }
        }

        return array('ext' => false, 'type' => false);
    }
}

if (!function_exists('attachment_url_to_postid')) {
    function attachment_url_to_postid(string $url): int
    {
        $GLOBALS['Marklane_test_attachment_url_to_postid_calls'][] = $url;
        $upload_dir = wp_upload_dir();
        $base_dir = rtrim(str_replace('\\\\', '/', (string) ($upload_dir['basedir'] ?? '')), '/');
        $base_url = rtrim((string) ($upload_dir['baseurl'] ?? ''), '/');

        foreach ($GLOBALS['Marklane_test_attachment_paths'] ?? array() as $attachment_id => $path) {
            $normalized_path = str_replace('\\\\', '/', (string) $path);
            if ($base_dir === '' || $base_url === '' || !str_starts_with($normalized_path, $base_dir . '/')) {
                continue;
            }

            $relative_path = ltrim(substr($normalized_path, strlen($base_dir)), '/');
            $canonical_url = $base_url . '/' . implode(
                '/',
                array_map('rawurlencode', explode('/', $relative_path))
            );
            if ($canonical_url === $url) {
                return (int) $attachment_id;
            }
        }

        return 0;
    }
}

if (!function_exists('wp_attachment_is_image')) {
    function wp_attachment_is_image(int $attachment_id): bool
    {
        $images = $GLOBALS['Marklane_test_attachment_images'] ?? array();

        return !array_key_exists($attachment_id, $images) || (bool) $images[$attachment_id];
    }
}

if (!function_exists('wp_upload_dir')) {
    function wp_upload_dir(): array
    {
        $base_dir = $GLOBALS['Marklane_test_upload_base_dir'] ?? sys_get_temp_dir() . '/mui-uploads';
        $base_url = $GLOBALS['Marklane_test_upload_base_url'] ?? 'https://example.com/wp-content/uploads';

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

if (!function_exists('wp_handle_upload')) {
    function wp_handle_upload(array $file, array $overrides = array()): array
    {
        $target_dir = trailingslashit((string) wp_upload_dir()['basedir']);
        wp_mkdir_p($target_dir);
        $target_file = $target_dir . wp_unique_filename($target_dir, sanitize_file_name((string) ($file['name'] ?? 'upload.bin')));
        copy((string) ($file['tmp_name'] ?? ''), $target_file);

        return array(
            'file' => $target_file,
            'type' => (string) ($file['type'] ?? ''),
            'url' => trailingslashit((string) wp_upload_dir()['baseurl']) . basename($target_file),
        );
    }
}

if (!function_exists('wp_handle_sideload')) {
    function wp_handle_sideload(array $file, array $overrides = array()): array
    {
        return wp_handle_upload($file, $overrides);
    }
}

if (!function_exists('wp_get_attachment_url')) {
    function wp_get_attachment_url(int $attachment_id): string
    {
        if (isset($GLOBALS['Marklane_test_attachment_urls'][$attachment_id])) {
            return (string) $GLOBALS['Marklane_test_attachment_urls'][$attachment_id];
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
        $GLOBALS['Marklane_test_post_meta'][$post_id]['_thumbnail_id'] = $attachment_id;

        return true;
    }
}

if (!function_exists('fifu_dev_set_image')) {
    function fifu_dev_set_image(int $post_id, string $image_url): void
    {
        $GLOBALS['Marklane_test_post_meta'][$post_id]['fifu_image_url'] = $image_url;
    }
}

if (!function_exists('pll_is_translated_post_type')) {
    function pll_is_translated_post_type(string $post_type): bool
    {
        return in_array($post_type, $GLOBALS['Marklane_test_polylang_post_types'] ?? array('post'), true);
    }
}

if (!function_exists('pll_languages_list')) {
    function pll_languages_list(array $args = array()): array
    {
        return $GLOBALS['Marklane_test_polylang_languages'] ?? array('ja', 'en');
    }
}

if (!function_exists('pll_get_post_language')) {
    function pll_get_post_language(int $post_id, string $field = 'slug'): string
    {
        return $GLOBALS['Marklane_test_post_languages'][$post_id] ?? '';
    }
}

if (!function_exists('pll_set_post_language')) {
    function pll_set_post_language(int $post_id, string $language): void
    {
        $GLOBALS['Marklane_test_post_languages'][$post_id] = $language;
    }
}

if (!function_exists('pll_get_post_translations')) {
    function pll_get_post_translations(int $post_id): array
    {
        foreach ($GLOBALS['Marklane_test_polylang_translations'] ?? array() as $translations) {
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
        $GLOBALS['Marklane_test_polylang_translations'][] = $translations;
    }
}

if (!function_exists('add_action')) {
    function add_action(string $hook, callable $callback, int $priority = 10, int $accepted_args = 1): void
    {
        $GLOBALS['Marklane_test_actions'][$hook][] = array($callback, $priority, $accepted_args);
    }
}

if (!function_exists('add_filter')) {
    function add_filter(string $hook, callable $callback, int $priority = 10, int $accepted_args = 1): void
    {
        $GLOBALS['Marklane_test_filters'][$hook][] = array($callback, $priority, $accepted_args);
        usort(
            $GLOBALS['Marklane_test_filters'][$hook],
            static fn (array $left, array $right): int => $left[1] <=> $right[1]
        );
    }
}

if (!function_exists('remove_all_filters')) {
    function remove_all_filters(string $hook): void
    {
        unset($GLOBALS['Marklane_test_filters'][$hook]);
    }
}

if (!function_exists('do_action')) {
    function do_action(string $hook, ...$args): void
    {
        foreach ($GLOBALS['Marklane_test_actions'][$hook] ?? array() as $entry) {
            [$callback, , $accepted_args] = $entry;
            call_user_func_array($callback, array_slice($args, 0, $accepted_args));
        }
    }
}

if (!function_exists('apply_filters')) {
    function apply_filters(string $hook, $value, ...$args)
    {
        foreach ($GLOBALS['Marklane_test_filters'][$hook] ?? array() as $entry) {
            [$callback, , $accepted_args] = $entry;
            $value = call_user_func_array($callback, array_slice(array_merge(array($value), $args), 0, $accepted_args));
        }

        return $value;
    }
}

if (!function_exists('plugin_dir_path')) {
    function plugin_dir_path(string $file): string
    {
        return rtrim(str_replace('\\', '/', dirname($file)), '/') . '/';
    }
}

if (!function_exists('plugin_dir_url')) {
    function plugin_dir_url(string $file): string
    {
        return 'https://example.com/plugins/' . basename(dirname($file)) . '/';
    }
}

if (!function_exists('wp_enqueue_script')) {
    function wp_enqueue_script(string $handle, string $src = '', array $deps = array(), $ver = false, bool|array $args = false): void
    {
        $GLOBALS['Marklane_test_enqueued_scripts'][$handle] = array(
            'src' => $src,
            'deps' => $deps,
            'ver' => $ver,
            'in_footer' => is_array($args) ? (bool) ($args['in_footer'] ?? false) : $args,
            'strategy' => is_array($args) ? ($args['strategy'] ?? null) : null,
        );
    }
}

if (!function_exists('wp_enqueue_style')) {
    function wp_enqueue_style(string $handle, string $src = '', array $deps = array(), $ver = false, string $media = 'all'): void
    {
        $GLOBALS['Marklane_test_enqueued_styles'][$handle] = array(
            'src' => $src,
            'deps' => $deps,
            'ver' => $ver,
            'media' => $media,
        );
    }
}

if (!function_exists('wp_register_style')) {
    function wp_register_style(string $handle, $src, array $deps = array(), $ver = false, string $media = 'all'): bool
    {
        $GLOBALS['Marklane_test_registered_styles'][$handle] = $src;
        return true;
    }
}

if (!function_exists('wp_add_inline_style')) {
    function wp_add_inline_style(string $handle, string $data): bool
    {
        if (!array_key_exists($handle, $GLOBALS['Marklane_test_registered_styles'] ?? array())) {
            return false;
        }
        $GLOBALS['Marklane_test_inline_styles'][$handle][] = $data;
        return true;
    }
}

if (!function_exists('wp_add_inline_script')) {
    function wp_add_inline_script(string $handle, string $data, string $position = 'after'): bool
    {
        $GLOBALS['Marklane_test_inline_scripts'][$handle][] = array(
            'data' => $data,
            'position' => $position,
        );

        return true;
    }
}

if (!defined('MARKLANE_PLUGIN_PATH')) {
    define('MARKLANE_PLUGIN_PATH', dirname(__DIR__) . '/');
}

if (!defined('MARKLANE_PLUGIN_URL')) {
    define('MARKLANE_PLUGIN_URL', 'https://example.com/plugins/marklane/');
}

require_once dirname(__DIR__) . '/includes/class-frontmatter-parser.php';
require_once dirname(__DIR__) . '/includes/class-frontmatter-exception.php';
require_once dirname(__DIR__) . '/includes/class-admin-request.php';
require_once dirname(__DIR__) . '/includes/class-admin-upload-helper.php';
require_once dirname(__DIR__) . '/includes/class-admin-result-renderer.php';
require_once dirname(__DIR__) . '/includes/class-logger.php';
require_once dirname(__DIR__) . '/includes/class-extended-markdown-integration.php';
require_once dirname(__DIR__) . '/includes/class-link-cards.php';
require_once dirname(__DIR__) . '/includes/class-math-integration.php';
require_once dirname(__DIR__) . '/includes/class-markdown-converter.php';
require_once dirname(__DIR__) . '/includes/class-mermaid-integration.php';
require_once dirname(__DIR__) . '/includes/class-frontmatter-validator.php';
require_once dirname(__DIR__) . '/includes/class-meta-persister.php';
require_once dirname(__DIR__) . '/includes/class-capability-guard.php';
require_once dirname(__DIR__) . '/includes/class-media-resolver.php';
require_once dirname(__DIR__) . '/includes/class-post-mapper.php';
require_once dirname(__DIR__) . '/includes/class-validator.php';
require_once dirname(__DIR__) . '/includes/class-importer.php';
require_once dirname(__DIR__) . '/includes/class-admin-page.php';
require_once dirname(__DIR__) . '/includes/functions-whitelist.php';
require_once dirname(__DIR__) . '/includes/class-batch-importer.php';
require_once __DIR__ . '/ImporterTestCase.php';
