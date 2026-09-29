<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Dormant adapter foundation for external Markdown sources.
 *
 * This class is intentionally not loaded by marklane.php while #39 and #44
 * remain unimplemented. Keep it covered by tests so a future major feature can
 * connect the adapter without reviving an unverified implementation.
 */

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This file builds exception strings for server-side handling, not direct output.
final class Marklane_External_Markdown_Input
{
    private const DEFAULT_MAX_MARKDOWN_BYTES = 5 * 1024 * 1024;

    /**
     * @return array{name: string, tmp_name: string, type: string, error: int, size: int, is_cached: bool, marklane_external_tmp: bool}
     */
    public static function create_payload(string $contents, string $filename): array
    {
        $filename = self::normalize_filename($filename);
        self::assert_valid_contents($contents);

        if (!function_exists('wp_tempnam')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        $tmp_name = wp_tempnam($filename);
        if (!is_string($tmp_name) || $tmp_name === '') {
            throw new RuntimeException(__('Failed to create a temporary Markdown file.', 'marklane'));
        }

        $size = strlen($contents);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writes to a wp_tempnam() local temporary file; WP_Filesystem is not appropriate here.
        $written = file_put_contents($tmp_name, $contents, LOCK_EX);
        if ($written !== $size) {
            self::delete_temp_file($tmp_name);
            throw new RuntimeException(__('Failed to write the temporary Markdown file.', 'marklane'));
        }

        $input = Marklane_Markdown_Input::from_local_file(
            $filename,
            $tmp_name,
            array(
                'type' => 'text/markdown',
                'size' => $size,
                'marklane_external_tmp' => true,
            )
        );

        return $input->to_uploaded_file();
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function cleanup_payload(array $payload): void
    {
        if (empty($payload['marklane_external_tmp'])) {
            return;
        }

        $tmp_name = isset($payload['tmp_name']) ? (string) $payload['tmp_name'] : '';
        if ($tmp_name === '' || !is_file($tmp_name)) {
            return;
        }

        self::delete_temp_file($tmp_name);
    }

    private static function normalize_filename(string $filename): string
    {
        $filename = str_replace('\\', '/', $filename);
        $filename = sanitize_file_name(basename($filename));

        if ($filename === '' || strtolower((string) pathinfo($filename, PATHINFO_EXTENSION)) !== 'md') {
            throw new RuntimeException(__('Only `.md` files can be imported.', 'marklane'));
        }

        return $filename;
    }

    private static function assert_valid_contents(string $contents): void
    {
        $max_markdown_bytes = max(
            1,
            (int) apply_filters('marklane_max_markdown_bytes', self::DEFAULT_MAX_MARKDOWN_BYTES)
        );

        if (strlen($contents) > $max_markdown_bytes) {
            throw new RuntimeException(__('The Markdown file exceeds the configured size limit.', 'marklane'));
        }

        if (strpos($contents, "\0") !== false) {
            throw new RuntimeException(__('The Markdown file must not contain NUL bytes.', 'marklane'));
        }

        if (preg_match('//u', $contents) !== 1) {
            throw new RuntimeException(__('The Markdown file must be valid UTF-8.', 'marklane'));
        }
    }

    private static function delete_temp_file(string $path): void
    {
        wp_delete_file($path);
    }
}
