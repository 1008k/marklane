<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marklane_Admin_Upload_Helper
{
    private const CACHE_TTL_SECONDS = 172800;
    /**
     * @param array<string, mixed> $uploaded_file
     */
    public function has_uploaded_file(array $uploaded_file): bool
    {
        return isset($uploaded_file['tmp_name'], $uploaded_file['name'])
            && is_string($uploaded_file['tmp_name'])
            && $uploaded_file['tmp_name'] !== ''
            && empty($uploaded_file['is_cached'])
            && ((int) ($uploaded_file['error'] ?? UPLOAD_ERR_NO_FILE)) === UPLOAD_ERR_OK;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function get_cached_uploads(): array
    {
        $cached_uploads = get_user_meta(get_current_user_id(), 'marklane_cached_uploads', true);
        if (is_array($cached_uploads) && isset($cached_uploads['files']) && is_array($cached_uploads['files'])) {
            if ($this->is_cache_expired($cached_uploads)) {
                $this->clear_cached_uploads();
                return array();
            }

            $valid_files = array();
            foreach ($cached_uploads['files'] as $cached_upload) {
                if (
                    is_array($cached_upload)
                    && !empty($cached_upload['path'])
                    && is_string($cached_upload['path'])
                    && file_exists($cached_upload['path'])
                ) {
                    $valid_files[] = $cached_upload;
                }
            }

            if (!empty($valid_files)) {
                return $valid_files;
            }

            delete_user_meta(get_current_user_id(), 'marklane_cached_uploads');
            return array();
        }

        $user_id = get_current_user_id();
        $legacy_cached_upload = get_user_meta($user_id, 'marklane_cached_upload', true);
        if (!is_array($legacy_cached_upload)) {
            return array();
        }

        if (empty($legacy_cached_upload['path']) || !is_string($legacy_cached_upload['path']) || !file_exists($legacy_cached_upload['path'])) {
            delete_user_meta($user_id, 'marklane_cached_upload');
            return array();
        }

        $migrated_cache = array(
            'files' => array($legacy_cached_upload),
            'updated_at' => current_time('mysql', true),
        );
        if (!add_user_meta($user_id, 'marklane_cached_uploads', $migrated_cache, true)) {
            delete_user_meta($user_id, 'marklane_cached_upload');

            return $this->get_cached_uploads();
        }

        delete_user_meta($user_id, 'marklane_cached_upload');

        return array($legacy_cached_upload);
    }

    /**
     * @param array<int, array<string, mixed>> $cached_uploads
     * @return array<string, mixed>
     */
    public function get_cached_markdown_upload(array $cached_uploads): array
    {
        foreach ($cached_uploads as $cached_upload) {
            if (
                is_array($cached_upload)
                && !empty($cached_upload['name'])
                && is_string($cached_upload['name'])
                && $this->is_markdown_filename($cached_upload['name'])
            ) {
                return $cached_upload;
            }
        }

        return array();
    }

    /**
     * @param array<int, array<string, mixed>> $uploaded_files
     */
    public function cache_uploaded_files(array $uploaded_files): void
    {
        $files_to_cache = array();
        foreach ($uploaded_files as $uploaded_file) {
            if ($this->has_uploaded_file($uploaded_file) && $this->is_allowed_upload_file($uploaded_file)) {
                $files_to_cache[] = $uploaded_file;
            }
        }

        if (empty($files_to_cache)) {
            return;
        }

        $cache_root = $this->get_private_cache_root();
        if ($cache_root === '') {
            return;
        }

        $this->prune_expired_cache_directories($cache_root);
        $cache_dir = $cache_root . '/' . bin2hex(random_bytes(12));
        if (!wp_mkdir_p($cache_dir)) {
            return;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Private PHP temp cache requires restricted filesystem permissions.
        if (!chmod($cache_dir, 0700)) {
            return;
        }

        $cached_files = array();
        foreach ($files_to_cache as $uploaded_file) {
            $filename = isset($uploaded_file['name']) ? sanitize_file_name((string) $uploaded_file['name']) : 'upload.bin';
            $cached_path = wp_normalize_path($cache_dir . '/' . wp_unique_filename($cache_dir, $filename));

            if (!file_exists((string) $uploaded_file['tmp_name']) || !is_readable((string) $uploaded_file['tmp_name'])) {
                continue;
            }

            if (!copy((string) $uploaded_file['tmp_name'], $cached_path)) {
                continue;
            }

            $cached_files[] = array(
                'name' => isset($uploaded_file['name']) ? (string) $uploaded_file['name'] : basename($cached_path),
                'type' => isset($uploaded_file['type']) ? (string) $uploaded_file['type'] : '',
                'tmp_name' => $cached_path,
                'path' => $cached_path,
                'error' => UPLOAD_ERR_OK,
                'size' => (int) filesize($cached_path),
                'is_cached' => true,
                'attachment_id' => isset($uploaded_file['attachment_id']) ? (int) $uploaded_file['attachment_id'] : 0,
                'is_existing_attachment' => !empty($uploaded_file['attachment_id']),
            );
        }

        if (empty($cached_files)) {
            return;
        }

        $this->clear_cached_uploads();

        update_user_meta(
            get_current_user_id(),
            'marklane_cached_uploads',
            array(
                'files' => $cached_files,
                'updated_at' => current_time('mysql', true),
            )
        );
    }

    public function clear_cached_uploads(): void
    {
        $cached_uploads = array();
        $raw_cached_uploads = get_user_meta(get_current_user_id(), 'marklane_cached_uploads', true);
        if (is_array($raw_cached_uploads) && isset($raw_cached_uploads['files']) && is_array($raw_cached_uploads['files'])) {
            $cached_uploads = $raw_cached_uploads['files'];
        } else {
            $legacy_cached_upload = get_user_meta(get_current_user_id(), 'marklane_cached_upload', true);
            if (is_array($legacy_cached_upload)) {
                $cached_uploads = array($legacy_cached_upload);
            }
        }

        $directories_to_cleanup = array();
        foreach ($cached_uploads as $cached_upload) {
            if (is_array($cached_upload) && !empty($cached_upload['path']) && is_string($cached_upload['path']) && file_exists($cached_upload['path'])) {
                $directories_to_cleanup[] = dirname($cached_upload['path']);
                wp_delete_file($cached_upload['path']);
            }
        }

        foreach (array_unique($directories_to_cleanup) as $directory) {
            $this->remove_empty_cache_directory((string) $directory);
        }

        delete_user_meta(get_current_user_id(), 'marklane_cached_uploads');
        delete_user_meta(get_current_user_id(), 'marklane_cached_upload');
    }

    /**
     * @param array<int, array<string, mixed>> $uploaded_files
     * @return array{markdown_files: array<int, array<string, mixed>>, asset_files: array<int, array<string, mixed>>}
     */
    public function split_uploaded_files_by_role(array $uploaded_files): array
    {
        $markdown_files = array();
        $asset_files = array();

        foreach ($uploaded_files as $uploaded_file) {
            $name = isset($uploaded_file['name']) ? (string) $uploaded_file['name'] : '';
            if ($name === '') {
                continue;
            }

            if ($this->is_markdown_filename($name)) {
                $markdown_files[] = $uploaded_file;
                continue;
            }

            if ($this->is_supporting_asset_filename($name)) {
                $asset_files[] = $uploaded_file;
            }
        }

        return array(
            'markdown_files' => $markdown_files,
            'asset_files' => $asset_files,
        );
    }

    public function is_markdown_filename(string $filename): bool
    {
        return strtolower((string) pathinfo($filename, PATHINFO_EXTENSION)) === 'md';
    }

    public function count_supporting_assets(array $uploads): int
    {
        $count = 0;
        foreach ($uploads as $upload) {
            if (
                is_array($upload)
                && !empty($upload['name'])
                && is_string($upload['name'])
                && $this->is_supporting_asset_filename($upload['name'])
            ) {
                ++$count;
            }
        }

        return $count;
    }

    /**
     * @param array<int, array<string, mixed>> $asset_files
     * @return array<int, int>
     */
    public function stage_supporting_assets(array $asset_files): array
    {
        $attachment_ids = array();

        foreach ($asset_files as $asset_file) {
            if (!empty($asset_file['is_existing_attachment']) && !empty($asset_file['attachment_id'])) {
                continue;
            }

            $attachment_id = $this->store_supporting_asset($asset_file);
            if ($attachment_id > 0) {
                $attachment_ids[] = $attachment_id;
            }
        }

        return $attachment_ids;
    }

    /**
     * @param array<int, int> $attachment_ids
     */
    public function cleanup_staged_supporting_assets(array $attachment_ids): void
    {
        foreach ($attachment_ids as $attachment_id) {
            if ($attachment_id > 0) {
                wp_delete_attachment($attachment_id, true);
            }
        }
    }

    /**
     * @param array<string, mixed> $asset_file
     */
    private function store_supporting_asset(array $asset_file): int
    {
        $tmp_name = isset($asset_file['tmp_name']) ? (string) $asset_file['tmp_name'] : '';
        $name = isset($asset_file['name']) ? (string) $asset_file['name'] : '';
        if ($tmp_name === '' || $name === '' || !$this->is_supporting_asset_filename($name)) {
            return 0;
        }

        if (!file_exists($tmp_name) || !is_readable($tmp_name)) {
            return 0;
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';

        $upload_handler = !empty($asset_file['is_cached']) ? 'wp_handle_sideload' : 'wp_handle_upload';
        $upload = $upload_handler(
            $asset_file,
            array(
                'test_form' => false,
                'mimes' => $this->get_allowed_supporting_asset_mimes(),
            )
        );

        if (!is_array($upload) || isset($upload['error']) || empty($upload['file'])) {
            return 0;
        }

        $attachment_id = wp_insert_attachment(
            array(
                'post_mime_type' => isset($upload['type']) ? (string) $upload['type'] : '',
                'post_title' => sanitize_text_field(pathinfo($name, PATHINFO_FILENAME)),
                'post_status' => 'inherit',
            ),
            (string) $upload['file']
        );

        if (is_wp_error($attachment_id) || !$attachment_id) {
            return 0;
        }

        if (function_exists('update_attached_file')) {
            update_attached_file((int) $attachment_id, (string) $upload['file']);
        }

        if (function_exists('wp_generate_attachment_metadata') && function_exists('wp_update_attachment_metadata')) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
            $metadata = wp_generate_attachment_metadata((int) $attachment_id, (string) $upload['file']);
            if (!is_wp_error($metadata) && is_array($metadata)) {
                wp_update_attachment_metadata((int) $attachment_id, $metadata);
            }
        }

        return (int) $attachment_id;
    }

    public function is_supporting_asset_filename(string $filename): bool
    {
        return in_array(
            strtolower((string) pathinfo($filename, PATHINFO_EXTENSION)),
            array('jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'),
            true
        );
    }

    /**
     * @param array<string, mixed> $uploaded_file
     */
    private function is_allowed_upload_file(array $uploaded_file): bool
    {
        $name = isset($uploaded_file['name']) ? (string) $uploaded_file['name'] : '';
        $tmp_name = isset($uploaded_file['tmp_name']) ? (string) $uploaded_file['tmp_name'] : '';
        if ($name === '' || $tmp_name === '' || !is_readable($tmp_name)) {
            return false;
        }

        if (!$this->is_markdown_filename($name) && !$this->is_supporting_asset_filename($name)) {
            return false;
        }

        if (!function_exists('wp_check_filetype_and_ext')) {
            return true;
        }

        $filetype = wp_check_filetype_and_ext($tmp_name, $name, $this->get_allowed_upload_mimes());
        if (!is_array($filetype)) {
            return false;
        }

        return !empty($filetype['ext']) && !empty($filetype['type']);
    }

    /**
     * @return array<string, string>
     */
    private function get_allowed_upload_mimes(): array
    {
        return array_merge(
            array('md' => 'text/plain|text/markdown|text/x-markdown'),
            $this->get_allowed_supporting_asset_mimes()
        );
    }

    /**
     * @return array<string, string>
     */
    private function get_allowed_supporting_asset_mimes(): array
    {
        return array(
            'jpg|jpeg|jpe' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'avif' => 'image/avif',
        );
    }

    /**
     * @param array<string, mixed> $cached_uploads
     */
    private function is_cache_expired(array $cached_uploads): bool
    {
        $updated_at = isset($cached_uploads['updated_at']) && is_string($cached_uploads['updated_at'])
            ? trim($cached_uploads['updated_at'])
            : '';
        if ($updated_at === '') {
            return false;
        }

        $updated_timestamp = strtotime($updated_at . ' UTC');
        $current_timestamp = strtotime(current_time('mysql', true) . ' UTC');
        if ($updated_timestamp === false || $current_timestamp === false) {
            return true;
        }

        return ($current_timestamp - $updated_timestamp) > self::CACHE_TTL_SECONDS;
    }

    private function get_private_cache_root(): string
    {
        $temp_dir = realpath(sys_get_temp_dir());
        if ($temp_dir === false || !is_dir($temp_dir)) {
            return '';
        }

        $temp_dir = wp_normalize_path($temp_dir);
        foreach (array(defined('ABSPATH') ? ABSPATH : '', (string) (wp_upload_dir()['basedir'] ?? '')) as $public_dir) {
            $real_public_dir = realpath($public_dir);
            if ($real_public_dir === false) {
                continue;
            }

            $public_dir_path = rtrim(wp_normalize_path($real_public_dir), '/');
            if ($temp_dir === $public_dir_path || str_starts_with($temp_dir . '/', $public_dir_path . '/')) {
                return '';
            }
        }

        $cache_root = $temp_dir . '/marklane-pending-' . substr(hash('sha256', __DIR__), 0, 12);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Private cache must be created outside public uploads.
        if (is_link($cache_root)) {
            return '';
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Create a private, permission-restricted cache root directly in the PHP temporary directory.
        if (!is_dir($cache_root) && !@mkdir($cache_root, 0700)) {
            return '';
        }

        // Never follow a pre-existing link when changing permissions or pruning files.
        $resolved_root = realpath($cache_root);
        if (is_link($cache_root) || $resolved_root === false || wp_normalize_path($resolved_root) !== $cache_root) {
            return '';
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Check direct access to private PHP temporary directory.
        if (!is_dir($cache_root) || !is_writable($cache_root)) {
            return '';
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Require private-cache directory permissions.
        if (!chmod($cache_root, 0700)) {
            return '';
        }

        return wp_normalize_path($cache_root);
    }

    private function prune_expired_cache_directories(string $cache_root): void
    {
        $directories = glob($cache_root . '/*', GLOB_ONLYDIR);
        if (!is_array($directories)) {
            return;
        }

        foreach ($directories as $directory) {
            if (is_link($directory) || (int) filemtime($directory) >= time() - self::CACHE_TTL_SECONDS) {
                continue;
            }

            $files = glob($directory . '/*');
            if (!is_array($files)) {
                continue;
            }

            foreach ($files as $file) {
                if (is_file($file) || is_link($file)) {
                    wp_delete_file($file);
                }
            }

            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only expired private cache subdirectories.
            rmdir($directory);
        }
    }

    private function remove_empty_cache_directory(string $directory): void
    {
        $directory = wp_normalize_path($directory);
        if ($directory === '' || !is_dir($directory)) {
            return;
        }

        $cache_root = $this->get_private_cache_root();
        if ($cache_root === '' || !is_dir($cache_root)) {
            return;
        }

        if ($directory !== $cache_root && strpos($directory . '/', trailingslashit($cache_root)) !== 0) {
            return;
        }

        while ($directory !== '' && is_dir($directory)) {
            $items = scandir($directory);
            if (!is_array($items)) {
                return;
            }

            $items = array_values(array_diff($items, array('.', '..')));
            if ($items !== array()) {
                return;
            }

            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only empty directories within the private cache root.
            if (!@rmdir($directory)) {
                return;
            }

            if ($directory === $cache_root) {
                return;
            }

            $parent_directory = wp_normalize_path(dirname($directory));
            if ($parent_directory === $directory) {
                return;
            }

            $directory = $parent_directory;
        }
    }
}
