<?php

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/functions-markdown-attachment.php';

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This file builds exception and logger strings for server-side handling, not direct output.
final class Marklane_Media_Resolver
{
    /**
     * @var array{by_path: array<string, int>, by_url: array<string, int>, by_basename: array<string, array<int, array{attachment_id: int, path: string, directory: string}>>}|null
     */
    private ?array $attachment_index = null;

    /**
     * @var array<string, array<int, string>>|null
     */
    private ?array $upload_file_index = null;

    private Marklane_Capability_Guard $capability_guard;

    public function __construct(?Marklane_Capability_Guard $capability_guard = null)
    {
        $this->capability_guard = $capability_guard ?? new Marklane_Capability_Guard();
    }

    /**
     * @param array<string, mixed> $uploaded_file
     */
    public function guess_markdown_source_path(array $uploaded_file, ?WP_Post $existing_post): string
    {
        if (!empty($uploaded_file['is_existing_attachment']) && !empty($uploaded_file['attachment_id'])) {
            $attachment_id = isset($uploaded_file['attachment_id']) ? (int) $uploaded_file['attachment_id'] : 0;
            if ($attachment_id > 0 && $this->can_read_attachment($attachment_id)) {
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

        if ($existing_post instanceof WP_Post && empty($uploaded_file['name'])) {
            $attachment_id = (int) get_post_meta($existing_post->ID, '_marklane_markdown_attachment_id', true);
            if ($attachment_id > 0 && $this->can_read_attachment($attachment_id)) {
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
        Marklane_Logger $logger,
        bool $contains_relative_images
    ): array {
        $resolved_images = array();
        if (!$contains_relative_images) {
            return array(
                'markdown' => $markdown,
                'resolved_images' => $resolved_images,
            );
        }

        $resolved_markdown = $this->transform_non_code_markdown(
            $markdown,
            function (string $segment) use ($source_path, $logger, &$resolved_images): string {
                $replaced = preg_replace_callback(
                    '/!\[(?<alt>[^\]]*)\]\((?<destination>[^)\s]+)(?<suffix>(?:\s+"[^"]*")?)\)/',
                    function (array $matches) use ($source_path, $logger, &$resolved_images): string {
                        $destination = isset($matches['destination']) ? (string) $matches['destination'] : '';
                        if (!$this->is_relative_media_reference($destination)) {
                            return $matches[0];
                        }

                        $resolution = $this->resolve_media_reference($destination, $source_path);
                        $resolved_images[] = $resolution;

                        if (($resolution['status'] ?? '') !== 'resolved') {
                            if (($resolution['status'] ?? '') === 'source_unavailable') {
                                $logger->warning(
                                    sprintf(
                                        /* translators: %s: unresolved relative image path from Markdown content. */
                                        __('Relative image `%s` could not be resolved because the Markdown source path in uploads was unavailable. Select a Markdown attachment from the Media Library, or keep the Markdown file and images in the same uploads directory.', 'marklane'),
                                        sanitize_text_field($destination)
                                    )
                                );
                            } elseif (($resolution['status'] ?? '') === 'missing') {
                                $logger->warning(
                                    sprintf(
                                        /* translators: %s: unresolved relative image path from Markdown content. */
                                        __('Relative image `%s` was not found in the Markdown directory, optimized variant candidates, or matching Media Library entries.', 'marklane'),
                                        sanitize_text_field($destination)
                                    )
                                );
                            } elseif (($resolution['status'] ?? '') === 'unregistered') {
                                $logger->warning(
                                    sprintf(
                                        /* translators: %s: relative image path from Markdown content. */
                                        __('Relative image `%s` matched a file in uploads, but no Media Library attachment was registered for the resolved file.', 'marklane'),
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
                    $segment
                );

                return is_string($replaced) ? $replaced : $segment;
            }
        );

        return array(
            'markdown' => $resolved_markdown,
            'resolved_images' => $resolved_images,
        );
    }

    /**
     * @return array<string, scalar>
     */
    public function resolve_featured_image(string $featured_image, string $source_path, Marklane_Logger $logger, bool $is_relative): array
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
                throw new Marklane_Frontmatter_Exception(__('`featuredImage` could not be delegated to FIFU.', 'marklane'), array('featuredImage'));
            }

            throw new Marklane_Frontmatter_Exception(__('`featuredImage` must reference an existing Media Library image attachment, or an external URL when FIFU is active.', 'marklane'), array('featuredImage'));
        }

        if (($resolution['status'] ?? '') === 'source_unavailable') {
            throw new Marklane_Frontmatter_Exception(
                __(
                    '`featuredImage` could not be resolved because the Markdown source path in uploads was unavailable. Select a Markdown attachment from the Media Library, or keep the Markdown file and images in the same uploads directory.',
                    'marklane'
                ),
                array('featuredImage')
            );
        }

        if (($resolution['status'] ?? '') === 'missing') {
            throw new Marklane_Frontmatter_Exception(
                sprintf(
                    /* translators: %s: unresolved featured image path from frontmatter. */
                    __('`featuredImage` `%s` was not found in the Markdown directory, optimized variant candidates, or matching Media Library entries.', 'marklane'),
                    sanitize_text_field($featured_image)
                ),
                array('featuredImage')
            );
        }

        $logger->warning(
            sprintf(
                /* translators: %s: featured image path from frontmatter. */
                __('`featuredImage` `%s` matched a file in uploads, but no Media Library attachment was registered for the resolved file.', 'marklane'),
                sanitize_text_field($featured_image)
            )
        );

        throw new Marklane_Frontmatter_Exception(__('`featuredImage` must reference an existing Media Library image attachment, or an external URL when FIFU is active.', 'marklane'), array('featuredImage'));
    }

    /**
     * @param array<string, mixed> $uploaded_file
     */
    private function find_matching_attachment(array $uploaded_file): int
    {
        return marklane_find_matching_markdown_attachment(
            $uploaded_file,
            fn (int $attachment_id): bool => $this->can_read_attachment($attachment_id)
        );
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

            if (!$this->is_image_attachment($attachment_id)) {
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

        if (!$this->is_safe_relative_media_path($reference)) {
            return array(
                'reference' => $reference,
                'status' => 'invalid',
            );
        }

        $real_base_dir = realpath($base_dir);
        if (!is_string($real_base_dir) || $real_base_dir === '') {
            return array(
                'reference' => $reference,
                'status' => 'source_unavailable',
            );
        }

        $candidate_path = $this->normalize_filesystem_path($base_dir . DIRECTORY_SEPARATOR . $reference);
        $real_candidate_path = realpath($candidate_path);
        if (
            is_string($real_candidate_path)
            && $real_candidate_path !== ''
            && !$this->is_path_within_directory($real_candidate_path, $real_base_dir)
        ) {
            return array(
                'reference' => $reference,
                'status' => 'invalid',
            );
        }

        if (!is_string($real_candidate_path) || $real_candidate_path === '' || !file_exists($real_candidate_path)) {
            $fallback_attachment_id = $this->find_attachment_by_basename(basename($reference), $base_dir);
            if ($fallback_attachment_id > 0 && $this->is_image_attachment($fallback_attachment_id)) {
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

            $fallback_upload_path = $this->find_upload_file_by_basename(basename($reference), $base_dir);
            if ($fallback_upload_path !== '') {
                $real_candidate_path = $fallback_upload_path;
            }
        }

        if (!is_string($real_candidate_path) || $real_candidate_path === '' || !file_exists($real_candidate_path)) {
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

        if (!$this->is_image_attachment($attachment_id)) {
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
        $found = false;
        $this->transform_non_code_markdown(
            $markdown,
            function (string $segment) use (&$found): string {
                if ($found) {
                    return $segment;
                }

                if (preg_match_all('/!\[[^\]]*]\(([^)\s]+)(?:\s+"[^"]*")?\)/', $segment, $matches)) {
                    foreach ($matches[1] as $destination) {
                        if ($this->is_relative_media_reference((string) $destination)) {
                            $found = true;
                            break;
                        }
                    }
                }

                return $segment;
            }
        );

        return $found;
    }

    /**
     * Applies a transformation only to Markdown outside fenced code blocks and inline code spans.
     *
     * @param callable(string): string $transform
     */
    private function transform_non_code_markdown(string $markdown, callable $transform): string
    {
        $parts = preg_split('/(\r\n|\r|\n)/', $markdown, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($parts)) {
            return $this->transform_inline_code_segments($markdown, $transform);
        }

        $output = '';
        $buffer = '';
        $fence_char = '';
        $fence_length = 0;
        $count = count($parts);

        for ($index = 0; $index < $count; $index += 2) {
            $line = $parts[$index];
            $ending = $parts[$index + 1] ?? '';

            if ($fence_char === '') {
                if (preg_match('/^[ ]{0,3}(`{3,}|~{3,})(.*)$/', $line, $matches) === 1) {
                    $marker = $matches[1];
                    $info = $matches[2];
                    if ($marker[0] !== '`' || strpos($info, '`') === false) {
                        if ($buffer !== '') {
                            $output .= $this->transform_inline_code_segments($buffer, $transform);
                            $buffer = '';
                        }
                        $fence_char = $marker[0];
                        $fence_length = strlen($marker);
                        $output .= $line . $ending;
                        continue;
                    }
                }

                if (trim($line) === '') {
                    if ($buffer !== '') {
                        $output .= $this->transform_inline_code_segments($buffer, $transform);
                        $buffer = '';
                    }
                    $output .= $line . $ending;
                    continue;
                }

                $buffer .= $line . $ending;
                continue;
            }

            $output .= $line . $ending;
            if (preg_match('/^[ ]{0,3}' . preg_quote($fence_char, '/') . '{' . $fence_length . ',}[ \t]*$/', $line) === 1) {
                $fence_char = '';
                $fence_length = 0;
            }
        }

        if ($buffer !== '') {
            $output .= $this->transform_inline_code_segments($buffer, $transform);
        }

        return $output;
    }

    /**
     * @param callable(string): string $transform
     */
    private function transform_inline_code_segments(string $text, callable $transform): string
    {
        $offset = 0;
        $output = '';
        $length = strlen($text);

        if (preg_match_all('/(?<!`)(`+)(?!`).*?(?<!`)\1(?!`)/s', $text, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as $match) {
                $match_text = $match[0];
                $match_pos = $match[1];
                if ($match_pos > $offset) {
                    $output .= $transform(substr($text, $offset, $match_pos - $offset));
                }
                $output .= $match_text;
                $offset = $match_pos + strlen($match_text);
            }
        }

        if ($offset < $length) {
            $output .= $transform(substr($text, $offset));
        }

        return $output;
    }

    private function is_relative_media_reference(string $reference): bool
    {
        $reference = trim($reference);
        if ($reference === '') {
            return false;
        }

        return preg_match('#^(?:https?:)?//#i', $reference) !== 1
            && strpos($reference, 'data:') !== 0
            && strpos($reference, '#') !== 0;
    }

    private function is_safe_relative_media_path(string $reference): bool
    {
        $normalized_reference = str_replace('\\', '/', trim($reference));
        if (
            $normalized_reference === ''
            || strpos($normalized_reference, '/') === 0
            || preg_match('#^[a-z]:/#i', $normalized_reference) === 1
            || strpos($normalized_reference, '//') === 0
        ) {
            return false;
        }

        return !in_array('..', explode('/', $normalized_reference), true);
    }

    private function is_path_within_directory(string $path, string $directory): bool
    {
        $normalized_path = rtrim(wp_normalize_path($path), '/');
        $normalized_directory = rtrim(wp_normalize_path($directory), '/');
        if ($normalized_path === '' || $normalized_directory === '') {
            return false;
        }

        if (DIRECTORY_SEPARATOR === '\\') {
            $normalized_path = strtolower($normalized_path);
            $normalized_directory = strtolower($normalized_directory);
        }

        return strpos($normalized_path, $normalized_directory . '/') === 0;
    }

    private function is_fifu_available(): bool
    {
        if (array_key_exists('Marklane_test_fifu_available', $GLOBALS)) {
            return $GLOBALS['Marklane_test_fifu_available'] === true;
        }

        return function_exists('fifu_dev_set_image');
    }

    private function can_read_attachment(int $attachment_id): bool
    {
        try {
            $this->capability_guard->assert_can_read_attachment($attachment_id);
        } catch (RuntimeException $exception) {
            return false;
        }

        return true;
    }

    private function is_image_attachment(int $attachment_id): bool
    {
        return wp_attachment_is_image($attachment_id);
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
        $upload_url = $this->build_upload_url_for_path($path);
        if ($upload_url !== '') {
            $attachment_id = (int) attachment_url_to_postid($upload_url);
            if ($attachment_id > 0 && $this->can_read_attachment($attachment_id)) {
                $attachment_path = get_attached_file($attachment_id);
                if (
                    is_string($attachment_path)
                    && $attachment_path !== ''
                    && $this->normalize_filesystem_path($attachment_path) === $this->normalize_filesystem_path($path)
                ) {
                    return $attachment_id;
                }
            }
        }

        $normalized_path = $this->normalize_filesystem_path($path);
        $attachment_index = $this->get_attachment_index();

        return $attachment_index['by_path'][$normalized_path] ?? 0;
    }

    private function find_attachment_by_url(string $url): int
    {
        $attachment_id = (int) attachment_url_to_postid($url);
        if ($attachment_id > 0 && $this->can_read_attachment($attachment_id)) {
            return $attachment_id;
        }

        $attachment_index = $this->get_attachment_index();

        return $attachment_index['by_url'][$url] ?? 0;
    }

    private function find_attachment_by_basename(string $filename, string $preferred_directory = ''): int
    {
        if ($filename === '') {
            return 0;
        }

        $matches = array();
        $normalized_preferred_directory = $preferred_directory !== ''
            ? rtrim(str_replace('\\', '/', $preferred_directory), '/')
            : '';
        $candidate_filenames = $this->build_media_filename_candidates($filename);

        $meta_query = array('relation' => 'OR');
        foreach ($candidate_filenames as $candidate_filename) {
            $meta_query[] = array(
                'key' => '_wp_attached_file',
                'value' => $candidate_filename,
                'compare' => 'LIKE',
            );
        }

        $attachments = get_posts(
            array(
                'post_type' => 'attachment',
                'post_status' => 'inherit',
                'post_mime_type' => 'image',
                'posts_per_page' => -1,
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Restricts fallback lookup to a small set of candidate image filenames instead of loading every image attachment.
                'meta_query' => $meta_query,
            )
        );

        foreach ($attachments as $attachment) {
            if (!$attachment instanceof WP_Post) {
                continue;
            }

            $attachment_id = (int) $attachment->ID;
            if (!$this->can_read_attachment($attachment_id) || !$this->is_image_attachment($attachment_id)) {
                continue;
            }

            $attachment_path = get_attached_file($attachment_id);
            if (!is_string($attachment_path) || $attachment_path === '') {
                continue;
            }

            $normalized_path = str_replace('\\', '/', $attachment_path);
            $attachment_basename = strtolower(basename($normalized_path));
            $filename_rank = array_search($attachment_basename, $candidate_filenames, true);
            if ($filename_rank === false) {
                continue;
            }

            $directory = rtrim(str_replace('\\', '/', dirname($attachment_path)), '/');
            $score = $normalized_preferred_directory !== ''
                ? $this->calculate_directory_match_score($normalized_preferred_directory, $directory)
                : 0;

            $matches[] = array(
                'attachment_id' => $attachment_id,
                'score' => $score,
                'filename_rank' => (int) $filename_rank,
                'path' => $normalized_path,
            );
        }

        if (count($matches) === 0) {
            $attachment_index = $this->get_attachment_index();
            foreach ($candidate_filenames as $filename_rank => $candidate_filename) {
                foreach ($attachment_index['by_basename'][$candidate_filename] ?? array() as $attachment) {
                    $score = $normalized_preferred_directory !== ''
                        ? $this->calculate_directory_match_score($normalized_preferred_directory, $attachment['directory'])
                        : 0;

                    $matches[] = array(
                        'attachment_id' => $attachment['attachment_id'],
                        'score' => $score,
                        'filename_rank' => (int) $filename_rank,
                        'path' => $attachment['path'],
                    );
                }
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

    private function build_upload_url_for_path(string $path): string
    {
        $upload_dir = wp_upload_dir();
        $base_dir = isset($upload_dir['basedir']) ? (string) $upload_dir['basedir'] : '';
        $base_url = isset($upload_dir['baseurl']) ? (string) $upload_dir['baseurl'] : '';
        if ($base_dir === '' || $base_url === '') {
            return '';
        }

        $normalized_path = str_replace('\\', '/', $path);
        $normalized_base_dir = rtrim(str_replace('\\', '/', $base_dir), '/');
        if (strpos($normalized_path, $normalized_base_dir . '/') !== 0) {
            return '';
        }

        $relative_path = ltrim(substr($normalized_path, strlen($normalized_base_dir)), '/');
        if ($relative_path === '') {
            return '';
        }

        return rtrim($base_url, '/') . '/' . implode(
            '/',
            array_map('rawurlencode', explode('/', $relative_path))
        );
    }

    /**
     * @return array{by_path: array<string, int>, by_url: array<string, int>, by_basename: array<string, array<int, array{attachment_id: int, path: string, directory: string}>>}
     */
    private function get_attachment_index(): array
    {
        if ($this->attachment_index !== null) {
            return $this->attachment_index;
        }

        $attachments = get_posts(
            array(
                'post_type' => 'attachment',
                'post_status' => 'inherit',
                'post_mime_type' => 'image',
                'posts_per_page' => -1,
            )
        );
        $this->attachment_index = array(
            'by_path' => array(),
            'by_url' => array(),
            'by_basename' => array(),
        );
        foreach ($attachments as $attachment) {
            if (!$attachment instanceof WP_Post) {
                continue;
            }

            $attachment_id = (int) $attachment->ID;
            if (!$this->can_read_attachment($attachment_id)) {
                continue;
            }

            $attachment_url = wp_get_attachment_url($attachment_id);
            if (is_string($attachment_url) && $attachment_url !== '' && !isset($this->attachment_index['by_url'][$attachment_url])) {
                $this->attachment_index['by_url'][$attachment_url] = $attachment_id;
            }

            $attachment_path = get_attached_file($attachment_id);
            if (!is_string($attachment_path) || $attachment_path === '') {
                continue;
            }

            $normalized_filesystem_path = $this->normalize_filesystem_path($attachment_path);
            if (!isset($this->attachment_index['by_path'][$normalized_filesystem_path])) {
                $this->attachment_index['by_path'][$normalized_filesystem_path] = $attachment_id;
            }

            $canonical_url = $this->get_canonical_attachment_url($attachment_id);
            if ($canonical_url !== '' && !isset($this->attachment_index['by_url'][$canonical_url])) {
                $this->attachment_index['by_url'][$canonical_url] = $attachment_id;
            }

            $normalized_path = str_replace('\\', '/', $attachment_path);
            $basename = strtolower(basename($normalized_path));
            $this->attachment_index['by_basename'][$basename][] = array(
                'attachment_id' => $attachment_id,
                'path' => $normalized_path,
                'directory' => rtrim(str_replace('\\', '/', dirname($attachment_path)), '/'),
            );
        }

        return $this->attachment_index;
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
        $candidate_filenames = $this->build_media_filename_candidates($filename);
        $upload_file_index = $this->get_upload_file_index($base_dir);
        foreach ($candidate_filenames as $filename_rank => $candidate_filename) {
            foreach ($upload_file_index[$candidate_filename] ?? array() as $normalized_full_path) {
                $normalized_directory = rtrim(str_replace('\\', '/', dirname($normalized_full_path)), '/');
                $score = $normalized_preferred_directory !== ''
                    ? $this->calculate_directory_match_score($normalized_preferred_directory, $normalized_directory)
                    : 0;

                $matches[] = array(
                    'path' => $normalized_full_path,
                    'score' => $score,
                    'filename_rank' => (int) $filename_rank,
                );
            }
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
     * @return array<string, array<int, string>>
     */
    private function get_upload_file_index(string $base_dir): array
    {
        if ($this->upload_file_index !== null) {
            return $this->upload_file_index;
        }

        $this->upload_file_index = array();
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base_dir, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file_info) {
            if (!$file_info instanceof SplFileInfo || !$file_info->isFile()) {
                continue;
            }

            $full_path = $file_info->getRealPath();
            if (!is_string($full_path) || $full_path === '') {
                continue;
            }

            $filename = strtolower($file_info->getFilename());
            $this->upload_file_index[$filename][] = str_replace('\\', '/', $full_path);
        }

        return $this->upload_file_index;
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

            ++$score;
        }

        return $score;
    }

    private function get_canonical_attachment_url(int $attachment_id): string
    {
        if (!$this->can_read_attachment($attachment_id)) {
            return '';
        }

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
        if (strpos($normalized_path, $normalized_base_dir . '/') !== 0) {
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
