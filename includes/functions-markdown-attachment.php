<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * @param array<string, mixed> $uploaded_file
 * @param callable(int): bool|null $can_read_attachment
 */
function marklane_find_matching_markdown_attachment(array $uploaded_file, ?callable $can_read_attachment = null): int
{
    $uploaded_tmp_name = isset($uploaded_file['tmp_name']) ? (string) $uploaded_file['tmp_name'] : '';
    if ($uploaded_tmp_name === '' || !is_file($uploaded_tmp_name)) {
        return 0;
    }

    $uploaded_hash = hash_file('sha256', $uploaded_tmp_name);
    if (!is_string($uploaded_hash) || $uploaded_hash === '') {
        return 0;
    }

    $uploaded_size = filesize($uploaded_tmp_name);
    $uploaded_size = is_int($uploaded_size) ? $uploaded_size : -1;

    $hash_candidates = get_posts(
        array(
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'post_mime_type' => array('text/plain', 'text/markdown', 'text/x-markdown'),
            'posts_per_page' => 5,
            'meta_key' => '_marklane_markdown_file_hash', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Exact hash lookup avoids hashing every Markdown attachment.
            'meta_value' => $uploaded_hash, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Exact hash lookup avoids hashing every Markdown attachment.
            'orderby' => 'ID',
            'order' => 'DESC',
        )
    );

    $matching_attachment_id = marklane_find_markdown_attachment_in_candidates(
        $hash_candidates,
        $uploaded_hash,
        $uploaded_size,
        $can_read_attachment
    );
    if ($matching_attachment_id > 0) {
        return $matching_attachment_id;
    }

    $legacy_scan_limit = max(
        0,
        (int) apply_filters('marklane_markdown_attachment_legacy_scan_limit', 100, $uploaded_file)
    );
    if ($legacy_scan_limit === 0) {
        return 0;
    }

    $legacy_candidates = get_posts(
        array(
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'post_mime_type' => array('text/plain', 'text/markdown', 'text/x-markdown'),
            'posts_per_page' => $legacy_scan_limit,
            'orderby' => 'ID',
            'order' => 'DESC',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Legacy fallback intentionally targets only attachments that predate Marklane's file-hash metadata.
            'meta_query' => array(
                array(
                    'key' => '_marklane_markdown_file_hash',
                    'compare' => 'NOT EXISTS',
                ),
            ),
        )
    );

    $matching_attachment_id = marklane_find_markdown_attachment_in_candidates(
        $legacy_candidates,
        $uploaded_hash,
        $uploaded_size,
        $can_read_attachment
    );
    if ($matching_attachment_id <= 0) {
        return 0;
    }

    $matching_attachment_path = get_attached_file($matching_attachment_id);
    if (is_string($matching_attachment_path) && $matching_attachment_path !== '') {
        marklane_remember_markdown_attachment_hash($matching_attachment_id, $matching_attachment_path);
    }

    return $matching_attachment_id;
}

/**
 * @param array<int, mixed> $attachments
 * @param callable(int): bool|null $can_read_attachment
 */
function marklane_find_markdown_attachment_in_candidates(
    array $attachments,
    string $uploaded_hash,
    int $uploaded_size,
    ?callable $can_read_attachment = null
): int {
    foreach ($attachments as $attachment) {
        if (!$attachment instanceof WP_Post) {
            continue;
        }

        $attachment_id = (int) $attachment->ID;
        $can_read = $can_read_attachment !== null
            ? (bool) call_user_func($can_read_attachment, $attachment_id)
            : current_user_can('read_post', $attachment_id);
        if (!$can_read) {
            continue;
        }

        $attachment_path = get_attached_file($attachment_id);
        if (!is_string($attachment_path) || $attachment_path === '' || !is_file($attachment_path)) {
            continue;
        }

        if (strtolower((string) pathinfo($attachment_path, PATHINFO_EXTENSION)) !== 'md') {
            continue;
        }

        $attachment_size = filesize($attachment_path);
        if ($uploaded_size >= 0 && is_int($attachment_size) && $attachment_size !== $uploaded_size) {
            continue;
        }

        $stored_hash = (string) get_post_meta($attachment_id, '_marklane_markdown_file_hash', true);
        if ($stored_hash !== '' && !hash_equals($stored_hash, $uploaded_hash)) {
            continue;
        }

        $attachment_hash = hash_file('sha256', $attachment_path);
        if (is_string($attachment_hash) && hash_equals($attachment_hash, $uploaded_hash)) {
            return $attachment_id;
        }
    }

    return 0;
}

function marklane_remember_markdown_attachment_hash(int $attachment_id, string $attachment_path): void
{
    if ($attachment_id <= 0 || $attachment_path === '' || !is_file($attachment_path)) {
        return;
    }

    if (strtolower((string) pathinfo($attachment_path, PATHINFO_EXTENSION)) !== 'md') {
        return;
    }

    $file_hash = hash_file('sha256', $attachment_path);
    if (!is_string($file_hash) || $file_hash === '') {
        return;
    }

    update_post_meta($attachment_id, '_marklane_markdown_file_hash', $file_hash);
}
