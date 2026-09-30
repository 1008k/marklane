<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers `.md` as an allowed upload MIME type.
 *
 * @param array<string, string> $mimes
 * @return array<string, string>
 */
function marklane_add_markdown_to_upload_mimes(array $mimes): array
{
    $mimes['md'] = 'text/plain|text/markdown|text/x-markdown';

    return $mimes;
}

function marklane_get_max_markdown_bytes(): int
{
    return max(1, (int) apply_filters('marklane_max_markdown_bytes', 5 * 1024 * 1024));
}

/**
 * Ensures valid UTF-8 Markdown text passes WordPress filetype/extension checks.
 *
 * @param array<string, mixed>              $data
 * @param string                            $file
 * @param string                            $filename
 * @param array<string, string>|false|null $mimes
 * @return array<string, mixed>
 */
function marklane_fix_markdown_filetype(array $data, string $file, string $filename, $mimes = null): array
{
    if (strtolower((string) pathinfo($filename, PATHINFO_EXTENSION)) !== 'md') {
        return $data;
    }

    if (!marklane_is_valid_markdown_upload_file($file)) {
        return $data;
    }

    $data['ext'] = 'md';
    $data['type'] = 'text/markdown';

    return $data;
}

function marklane_is_valid_markdown_upload_file(string $file): bool
{
    if ($file === '' || !is_file($file) || !is_readable($file)) {
        return false;
    }

    $file_size = filesize($file);
    if (!is_int($file_size) || $file_size > marklane_get_max_markdown_bytes()) {
        return false;
    }

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a validated local upload, not a remote URL.
    $contents = file_get_contents($file);
    if (!is_string($contents)) {
        return false;
    }

    if (strpos($contents, "\0") !== false) {
        return false;
    }

    if (function_exists('mb_check_encoding')) {
        return mb_check_encoding($contents, 'UTF-8');
    }

    return preg_match('//u', $contents) === 1;
}
