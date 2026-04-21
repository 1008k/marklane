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

/**
 * Allows `.md` files in WordPress Multisite upload type restrictions.
 *
 * @param mixed $filetypes
 * @return string
 */
function marklane_allow_markdown_in_multisite_upload_filetypes($filetypes): string
{
    $items = preg_split('/\s+/', is_string($filetypes) ? trim($filetypes) : '', -1, PREG_SPLIT_NO_EMPTY);
    $items = is_array($items) ? $items : array();

    if (!in_array('md', $items, true)) {
        $items[] = 'md';
    }

    return implode(' ', $items);
}

/**
 * Ensures `.md` files pass WordPress filetype/extension security checks.
 *
 * @param array<string, mixed>          $data
 * @param string                        $file
 * @param string                        $filename
 * @param array<string, string>|false|null $mimes
 * @return array<string, mixed>
 */
function marklane_fix_markdown_filetype(array $data, string $file, string $filename, $mimes = null): array
{
    if (strtolower((string) pathinfo($filename, PATHINFO_EXTENSION)) !== 'md') {
        return $data;
    }

    $data['ext'] = 'md';
    if (!isset($data['type']) || $data['type'] === '') {
        $data['type'] = 'text/markdown';
    }

    return $data;
}
