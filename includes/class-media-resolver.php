<?php

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This file builds exception and logger strings for server-side handling, not direct output.
final class MUI_Media_Resolver
{
    /**
     * @param array<string, mixed> $uploaded_file
     */
    public function guess_markdown_source_path(array $uploaded_file, ?WP_Post $existing_post): string
    {
        if (!empty($uploaded_file['is_existing_attachment']) && !empty($uploaded_file['attachment_id'])) {
            $attachment_id = isset($uploaded_file['attachment_id']) ? (int) $uploaded_file['attachment_id'] : 0;
            if ($attachment_id > 0) {
                $attachment_path = get_attached_file($attachment_id);
                if (is_string($attachment_path) && $attachment_path !== '' && file_exists($attachment_path)) {
                    return $attachment_path;
                }
            }

            return isset($uploaded_file['tmp_name']) ? (string) $uploaded_file['tmp_name'] : '';
        }

        if (!empty($uploaded_file['name']) && is_string($uploaded_file['name'])) {
            $upload_dir = wp_upload_dir();
            $upload_path = isset($upload_dir['path']) ? (string) $upload_dir['path'] : '';
            if ($upload_path !== '' && is_dir($upload_path)) {
                return trailingslashit($upload_path) . sanitize_file_name((string) $uploaded_file['name']);
            }
        }

        if ($existing_post instanceof WP_Post) {
            $attachment_id = (int) get_post_meta($existing_post->ID, '_mui_markdown_attachment_id', true);
            if ($attachment_id > 0) {
                $attachment_path = get_attached_file($attachment_id);
                if (is_string($attachment_path) && $attachment_path !== '' && file_exists($attachment_path)) {
                    return $attachment_path;
                }
            }
        }

        $matching_attachment_id = $this->find_matching_attachment($uploaded_file);
        if ($matching_attachment_id <= 0) {
            return '';
        }

        $attachment_path = get_attached_file($matching_attachment_id);

        return is_string($attachment_path) && $attachment_path !== '' && file_exists($attachment_path)
            ? $attachment_path
            : '';
    }

    /**
     * @return array{has_relative_images: bool, featured_is_relative: bool}
     */
    public function resolve_media_context(string $markdown, string $featured_image): array
    {
        return array(
            'has_relative_images' => $this->markdown_contains_relative_images($markdown),
            'featured_is_relative' => $this->is_relative_media_reference($featured_image),
        );
    }

    /**
     * @return array{markdown: string, resolved_images: array<int, array<string, scalar>>}
     */
    public function resolve_markdown_image_references(
        string $markdown,
        string $source_path,
        MUI_Logger $logger,
        bool $contains_relative_images
    ): array {
        $resolved_images = array();
        if (!$contains_relative_images) {
            return array(
                'markdown' => $markdown,
                'resolved_images' => $resolved_images,
            );
        }

        $resolved_markdown = preg_replace_callback(
            '/!\[(?<alt>[^\]]*)\]\((?<destination>[^)\s]+)(?<suffix>(?:\s+"[^"]*")?)\)/',
            function (array $matches) use ($source_path, $logger, &$resolved_images): string {
                $destination = isset($matches['destination']) ? (string) $matches['destination'] : '';
                $resolution = $this->resolve_media_reference($destination, $source_path);
                $resolved_images[] = $resolution;

                if (($resolution['status'] ?? '') !== 'resolved') {
                    if (($resolution['status'] ?? '') === 'source_unavailable') {
                        $logger->warning(
                            sprintf(
                                /* translators: %s: unresolved relative image path from Markdown content. */
                                __('Relative image `%s` could not be resolved because the Markdown source path in uploads was unavailable. Select a Markdown attachment from the Media Library, or keep the Markdown file and images in the same uploads directory.', 'markdown-upload-importer'),
                                sanitize_text_field($destination)
                            )
                        );
                    } elseif (($resolution['status'] ?? '') === 'missing') {
                        $logger->warning(
                            sprintf(
                                /* translators: %s: unresolved relative image path from Markdown content. */
                                __('Relative image `%s` was not found in the Markdown directory, optimized variant candidates, or matching Media Library entries.', 'markdown-upload-importer'),
                                sanitize_text_field($destination)
                            )
                        );
                    } elseif (($resolution['status'] ?? '') === 'unregistered') {
                        $logger->warning(
                            sprintf(
                                /* translators: %s: relative image path from Markdown content. */
                                __('Relative image `%s` matched a file in uploads, but no Media Library attachment was registered for the resolved file.', 'markdown-upload-importer'),
                                sanitize_text_field($destination)
                            )
                        );
                    }

                    return $matches[0];
                }

                $resolved_url = isset($resolution['url']) ? (string) $resolution['url'] : '';
                $suffix = isset($matches['suffix']) ? (string) $matches['suffix'] : '';

                return sprintf('![%1$s](%2$s%3$s)', (string) ($matches['alt'] ?? ''), $resolved_url, $suffix);
            },
            $markdown
        );

        return array(
            'markdown' => is_string($resolved_markdown) ? $resolved_markdown : $markdown,
            'resolved_images' => $resolved_images,
        );
    }

    /**
     * @return array<string, scalar>
     */
    public function resolve_featured_image(string $featured_image, string $source_path, MUI_Logger $logger, bool $is_relative): array
    {
        if ($featured_image === '') {
            return array();
        }

        $resolution = $this->resolve_media_reference($featured_image, $source_path);
        if (($resolution['status'] ?? '') === 'resolved') {
            return $resolution;
        }

        if (!$is_relative) {
            if ($this->is_fifu_available() && $this->is_supported_remote_media_url($featured_image)) {
                throw new MUI_Frontmatter_Exception(__('`featuredImage` could not be delegated to FIFU.', 'markdown-upload-importer'), array('featuredImage'));
            }

            throw new MUI_Frontmatter_Exception(__('`featuredImage` must reference an existing Media Library image attachment, or an external URL when FIFU is active.', 'markdown-upload-importer'), array('featuredImage'));
        }

        if (($resolution['status'] ?? '') === 'source_unavailable') {
            throw new MUI_Frontmatter_Exception(
                __(
                    '`featuredImage` could not be resolved because the Markdown source path in uploads was unavailable. Select a Markdown attachment from the Media Library, or keep the Markdown file and images in the same uploads directory.',
                    'markdown-upload-importer'
                ),
                array('featuredImage')
            );
        }

        if (($resolution['status'] ?? '') === 'missing') {
            throw new MUI_Frontmatter_Exception(
                sprintf(
                    /* translators: %s: unresolved featured image path from frontmatter. */
                    __('`featuredImage` `%s` was not found in the Markdown directory, optimized variant candidates, or matching Media Library entries.', 'markdown-upload-importer'),
                    sanitize_text_field($featured_image)
                ),
                array('featuredImage')
            );
        }

        $logger->warning(
            sprintf(
                /* translators: %s: featured image path from frontmatter. */
                __('`featuredImage` `%s` matched a file in uploads, but no Media Library attachment was registered for the resolved file.', 'markdown-upload-importer'),
                sanitize_text_field($featured_image)
            )
        );

        throw new MUI_Frontmatter_Exception(__('`featuredImage` must reference an existing Media Library image attachment, or an external URL when FIFU is active.', 'markdown-upload-importer'), array('featuredImage'));
    }

    /**
     * @param array<string, mixed> $uploaded_file
     */
    private function find_matching_attachment(array $uploaded_file): int
    {
        $uploaded_tmp_name = isset($uploaded_file['tmp_name']) ? (string) $uploaded_file['tmp_name'] : '';
        $uploaded_name = isset($uploaded_file['name']) ? basename((string) $uploaded_file['name']) : '';

        if ($uploaded_tmp_name === '' || $uploaded_name === '' || !file_exists($uploaded_tmp_name)) {
            return 0;
        }

        $uploaded_hash = hash_file('sha256', $uploaded_tmp_name);
        if (!is_string($uploaded_hash) || $uploaded_hash === '') {
            return 0;
        }

        $attachments = get_posts(
            array(
                'post_type' => 'attachment',
                'post_status' => 'inherit',
                'posts_per_page' => -1,
            )
        );

        foreach ($attachments as $attachment) {
            if (!$attachment instanceof WP_Post) {
                continue;
            }

            $attachment_path = get_attached_file($attachment->ID);
            if (!is_string($attachment_path) || $attachment_path === '' || !file_exists($attachment_path)) {
                continue;
            }

            $attachment_hash = hash_file('sha256', $attachment_path);
            if (is_string($attachment_hash) && hash_equals($attachment_hash, $uploaded_hash)) {
                return (int) $attachment->ID;
            }
        }

        return 0;
    }

    /**
     * @return array<string, scalar>
     */
    private function resolve_media_reference(string $reference, string $source_path): array
    {
        $reference = trim($reference);
        if ($reference === '') {
            return array('status' => 'empty');
        }

        if (!$this->is_relative_media_reference($reference)) {
            $attachment_id = $this->find_attachment_by_url($reference);
            if ($attachment_id <= 0) {
                if ($this->is_fifu_available() && $this->is_supported_remote_media_url($reference)) {
                    return array(
                        'reference' => $reference,
                        'status' => 'resolved',
                        'mode' => 'external',
                        'provider' => 'fifu',
                        'external_url' => $reference,
                        'url' => $reference,
                    );
                }

                return array(
                    'reference' => $reference,
                    'status' => 'unregistered',
                );
            }

            return array(
                'reference' => $reference,
                'status' => 'resolved',
                'attachment_id' => $attachment_id,
                'url' => $this->get_canonical_attachment_url($attachment_id),
                'path' => (string) get_attached_file($attachment_id),
            );
        }

        if ($source_path === '') {
            return array(
                'reference' => $reference,
                'status' => 'source_unavailable',
            );
        }

        $base_dir = dirname($source_path);
        if ($base_dir === '' || !is_dir($base_dir)) {
            return array(
                'reference' => $reference,
                'status' => 'source_unavailable',
            );
        }

        $candidate_path = $this->normalize_filesystem_path($base_dir . DIRECTORY_SEPARATOR . $reference);
        $real_candidate_path = realpath($candidate_path);
        if (!is_string($real_candidate_path) || $real_candidate_path === '' || !file_exists($real_candidate_path)) {
            $fallback_upload_path = $this->find_upload_file_by_basename(basename($reference), $base_dir);
            if ($fallback_upload_path !== '') {
                $real_candidate_path = $fallback_upload_path;
            }
        }

        if (!is_string($real_candidate_path) || $real_candidate_path === '' || !file_exists($real_candidate_path)) {
            $fallback_attachment_id = $this->find_attachment_by_basename(basename($reference), $base_dir);
            if ($fallback_attachment_id > 0) {
                $fallback_path = (string) get_attached_file($fallback_attachment_id);
                $fallback_url = $this->get_canonical_attachment_url($fallback_attachment_id);
                if ($fallback_path !== '' && $fallback_url !== '') {
                    return array(
                        'reference' => $reference,
                        'status' => 'resolved',
                        'attachment_id' => $fallback_attachment_id,
                        'url' => $fallback_url,
                        'path' => $fallback_path,
                    );
                }
            }

            return array(
                'reference' => $reference,
                'status' => 'missing',
                'path' => $candidate_path,
            );
        }

        $attachment_id = $this->find_attachment_by_path($real_candidate_path);
        if ($attachment_id <= 0) {
            $attachment_id = $this->find_attachment_by_basename(basename($reference), dirname($real_candidate_path));
        }

        if ($attachment_id <= 0) {
            return array(
                'reference' => $reference,
                'status' => 'unregistered',
                'path' => $real_candidate_path,
            );
        }

        $attachment_url = $this->get_canonical_attachment_url($attachment_id);
        if (!is_string($attachment_url) || $attachment_url === '') {
            return array(
                'reference' => $reference,
                'status' => 'unregistered',
                'path' => $real_candidate_path,
            );
        }

        return array(
            'reference' => $reference,
            'status' => 'resolved',
            'attachment_id' => $attachment_id,
            'url' => $attachment_url,
            'path' => $real_candidate_path,
        );
    }

    private function markdown_contains_relative_images(string $markdown): bool
    {
        if (!preg_match_all('/!\[[^\]]*]\(([^)\s]+)(?:\s+"[^"]*")?\)/', $markdown, $matches)) {
            return false;
        }

        foreach ($matches[1] as $destination) {
            if ($this->is_relative_media_reference((string) $destination)) {
                return true;
            }
        }

        return false;
    }

    private function is_relative_media_reference(string $reference): bool
    {
        $reference = trim($reference);
        if ($reference === '') {
            return false;
        }

        return preg_match('#^(?:https?:)?//#i', $reference) !== 1
            && !str_starts_with($reference, 'data:')
            && !str_starts_with($reference, '#');
    }

    private function is_fifu_available(): bool
    {
        if (array_key_exists('mui_test_fifu_available', $GLOBALS)) {
            return $GLOBALS['mui_test_fifu_available'] === true;
        }

        return function_exists('fifu_dev_set_image');
    }

    private function is_supported_remote_media_url(string $reference): bool
    {
        if (preg_match('#^https?://#i', $reference) !== 1) {
            return false;
        }

        return filter_var($reference, FILTER_VALIDATE_URL) !== false;
    }

    private function find_attachment_by_path(string $path): int
    {
        $attachments = get_posts(
            array(
                'post_type' => 'attachment',
                'post_status' => 'inherit',
                'posts_per_page' => -1,
            )
        );

        $normalized_path = $this->normalize_filesystem_path($path);
        foreach ($attachments as $attachment) {
            if (!$attachment instanceof WP_Post) {
                continue;
            }

            $attachment_path = get_attached_file($attachment->ID);
            if (!is_string($attachment_path) || $attachment_path === '') {
                continue;
            }

            if ($this->normalize_filesystem_path($attachment_path) === $normalized_path) {
                return (int) $attachment->ID;
            }
        }

        return 0;
    }

    private function find_attachment_by_url(string $url): int
    {
        $attachments = get_posts(
            array(
                'post_type' => 'attachment',
                'post_status' => 'inherit',
                'posts_per_page' => -1,
            )
        );

        foreach ($attachments as $attachment) {
            if (!$attachment instanceof WP_Post) {
                continue;
            }

            $attachment_url = wp_get_attachment_url($attachment->ID);
            $canonical_url = $this->get_canonical_attachment_url((int) $attachment->ID);
            if ($attachment_url === $url || $canonical_url === $url) {
                return (int) $attachment->ID;
            }
        }

        return 0;
    }

    private function find_attachment_by_basename(string $filename, string $preferred_directory = ''): int
    {
        if ($filename === '') {
            return 0;
        }

        $attachments = get_posts(
            array(
                'post_type' => 'attachment',
                'post_status' => 'inherit',
                'posts_per_page' => -1,
            )
        );

        $matches = array();
        $normalized_preferred_directory = $preferred_directory !== ''
            ? rtrim(str_replace('\\', '/', $preferred_directory), '/')
            : '';

        $candidate_filenames = $this->build_media_filename_candidates($filename);
        foreach ($attachments as $attachment) {
            if (!$attachment instanceof WP_Post) {
                continue;
            }

            $attachment_path = get_attached_file($attachment->ID);
            if (!is_string($attachment_path) || $attachment_path === '') {
                continue;
            }

            $attachment_filename = basename($attachment_path);
            $filename_rank = array_search(strtolower($attachment_filename), $candidate_filenames, true);
            if ($filename_rank !== false) {
                $normalized_attachment_path = str_replace('\\', '/', $attachment_path);
                $normalized_attachment_directory = rtrim(str_replace('\\', '/', dirname($attachment_path)), '/');
                $score = $normalized_preferred_directory !== ''
                    ? $this->calculate_directory_match_score($normalized_preferred_directory, $normalized_attachment_directory)
                    : 0;

                $matches[] = array(
                    'attachment_id' => (int) $attachment->ID,
                    'score' => $score,
                    'filename_rank' => (int) $filename_rank,
                    'path' => $normalized_attachment_path,
                );
            }
        }

        if (count($matches) === 0) {
            return 0;
        }

        usort(
            $matches,
            static function (array $left, array $right): int {
                if ($left['filename_rank'] !== $right['filename_rank']) {
                    return (int) $left['filename_rank'] <=> (int) $right['filename_rank'];
                }

                if ($left['score'] === $right['score']) {
                    return strcmp((string) $left['path'], (string) $right['path']);
                }

                return (int) $right['score'] <=> (int) $left['score'];
            }
        );

        return (int) $matches[0]['attachment_id'];
    }

    private function find_upload_file_by_basename(string $filename, string $preferred_directory = ''): string
    {
        if ($filename === '') {
            return '';
        }

        $upload_dir = wp_upload_dir();
        $base_dir = isset($upload_dir['basedir']) ? (string) $upload_dir['basedir'] : '';
        if ($base_dir === '' || !is_dir($base_dir)) {
            return '';
        }

        $matches = array();
        $normalized_preferred_directory = $preferred_directory !== ''
            ? rtrim(str_replace('\\', '/', $preferred_directory), '/')
            : '';
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base_dir, FilesystemIterator::SKIP_DOTS)
        );

        $candidate_filenames = $this->build_media_filename_candidates($filename);
        foreach ($iterator as $file_info) {
            if (!$file_info instanceof SplFileInfo || !$file_info->isFile()) {
                continue;
            }

            $filename_rank = array_search(strtolower($file_info->getFilename()), $candidate_filenames, true);
            if ($filename_rank === false) {
                continue;
            }

            $full_path = $file_info->getRealPath();
            if (!is_string($full_path) || $full_path === '') {
                continue;
            }

            $normalized_full_path = str_replace('\\', '/', $full_path);
            $normalized_directory = rtrim(str_replace('\\', '/', dirname($full_path)), '/');
            $score = $normalized_preferred_directory !== ''
                ? $this->calculate_directory_match_score($normalized_preferred_directory, $normalized_directory)
                : 0;

            $matches[] = array(
                'path' => $normalized_full_path,
                'score' => $score,
                'filename_rank' => (int) $filename_rank,
            );
        }

        if (count($matches) === 0) {
            return '';
        }

        usort(
            $matches,
            static function (array $left, array $right): int {
                if ($left['filename_rank'] !== $right['filename_rank']) {
                    return (int) $left['filename_rank'] <=> (int) $right['filename_rank'];
                }

                if ($left['score'] === $right['score']) {
                    return strcmp((string) $left['path'], (string) $right['path']);
                }

                return (int) $right['score'] <=> (int) $left['score'];
            }
        );

        return (string) $matches[0]['path'];
    }

    /**
     * @return array<int, string>
     */
    private function build_media_filename_candidates(string $filename): array
    {
        $filename = strtolower($filename);
        $extension = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));
        $basename = $extension !== ''
            ? substr($filename, 0, -1 * (strlen($extension) + 1))
            : $filename;

        $candidates = array($filename);
        foreach (array('avif', 'webp', 'jpg', 'jpeg', 'png', 'gif') as $candidate_extension) {
            if ($candidate_extension === $extension) {
                continue;
            }

            $candidates[] = $basename . '.' . $candidate_extension;
        }

        return array_values(array_unique($candidates));
    }

    private function calculate_directory_match_score(string $preferred_directory, string $candidate_directory): int
    {
        $preferred_parts = array_values(array_filter(explode('/', trim($preferred_directory, '/')), 'strlen'));
        $candidate_parts = array_values(array_filter(explode('/', trim($candidate_directory, '/')), 'strlen'));

        $score = 0;
        $max = min(count($preferred_parts), count($candidate_parts));
        for ($index = 0; $index < $max; $index++) {
            if ($preferred_parts[$index] !== $candidate_parts[$index]) {
                break;
            }

            $score++;
        }

        return $score;
    }

    private function get_canonical_attachment_url(int $attachment_id): string
    {
        $attachment_path = get_attached_file($attachment_id);
        if (!is_string($attachment_path) || $attachment_path === '' || !file_exists($attachment_path)) {
            return '';
        }

        $upload_dir = wp_upload_dir();
        $base_dir = isset($upload_dir['basedir']) ? (string) $upload_dir['basedir'] : '';
        $base_url = isset($upload_dir['baseurl']) ? (string) $upload_dir['baseurl'] : '';
        if ($base_dir === '' || $base_url === '') {
            return '';
        }

        $normalized_path = str_replace('\\', '/', $attachment_path);
        $normalized_base_dir = rtrim(str_replace('\\', '/', $base_dir), '/');
        if (!str_starts_with($normalized_path, $normalized_base_dir . '/')) {
            return '';
        }

        $relative_path = ltrim(substr($normalized_path, strlen($normalized_base_dir)), '/');
        if ($relative_path === '') {
            return '';
        }

        $encoded_relative_path = implode(
            '/',
            array_map(
                'rawurlencode',
                explode('/', $relative_path)
            )
        );

        return rtrim($base_url, '/') . '/' . $encoded_relative_path;
    }

    private function normalize_filesystem_path(string $path): string
    {
        return str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $path);
    }
}
// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
