<?php

if (!defined('ABSPATH')) {
    exit;
}

final class MUI_Importer
{
    private MUI_Frontmatter_Parser $parser;
    private MUI_Markdown_Converter $converter;
    private MUI_Validator $validator;
    private MUI_Post_Mapper $mapper;

    /**
     * @var array{post_types: array<int, string>, meta_keys: array<int, string>, taxonomies: array<int, string>}
     */
    private array $whitelist;

    /**
     * @param array{post_types: array<int, string>, meta_keys: array<int, string>, taxonomies: array<int, string>} $whitelist
     */
    public function __construct(
        MUI_Frontmatter_Parser $parser,
        MUI_Markdown_Converter $converter,
        MUI_Validator $validator,
        MUI_Post_Mapper $mapper,
        array $whitelist
    ) {
        $this->parser = $parser;
        $this->converter = $converter;
        $this->validator = $validator;
        $this->mapper = $mapper;
        $this->whitelist = $whitelist;
    }

    /**
     * @return array<int, string>
     */
    public function get_missing_dependencies(): array
    {
        $missing = array();

        if (!class_exists('Symfony\Component\Yaml\Yaml')) {
            $missing[] = 'symfony/yaml';
        }

        if (!class_exists('League\CommonMark\GithubFlavoredMarkdownConverter')) {
            $missing[] = 'league/commonmark';
        }

        return $missing;
    }

    /**
     * @param array<string, mixed> $uploaded_file
     * @param array{dry_run?: bool, allow_update?: bool, status_mode?: string} $options
     * @return array<string, mixed>
     */
    public function process(array $uploaded_file, array $options): array
    {
        $logger = new MUI_Logger();
        $dry_run = !empty($options['dry_run']);
        $allow_update = !empty($options['allow_update']);
        $status_mode = isset($options['status_mode']) ? (string) $options['status_mode'] : 'frontmatter';
        $attachment_id = 0;
        $created_attachment = false;
        $replaced_attachment_id = 0;
        $replaced_attachment_backup_path = '';
        $new_post_id = 0;
        $existing_post = null;
        $preview = array();

        try {
            $this->assert_uploaded_file($uploaded_file);

            $parsed = $this->parser->parse_file((string) $uploaded_file['tmp_name']);
            $source_hash = hash('sha256', $parsed['normalized_source']);
            $frontmatter = $this->validator->validate($parsed['frontmatter'], $this->whitelist, $logger);
            $mapping = $this->mapper->map($frontmatter, $status_mode);

            if (!post_type_exists($mapping['post']['post_type'])) {
                throw new RuntimeException(
                    /* translators: %s: requested WordPress post type slug. */
                    mui_translatef('Post type `%s` does not exist.', sanitize_key((string) $mapping['post']['post_type']))
                );
            }

            $this->assert_polylang_configuration(
                (string) $mapping['post']['post_type'],
                (string) $frontmatter['lang'],
                $frontmatter['translations']
            );
            $existing_post = $this->find_existing_post(
                $mapping['post']['post_name'],
                $mapping['post']['post_type'],
                (string) $frontmatter['lang']
            );

            if ($existing_post instanceof WP_Post && !$allow_update) {
                $initial_preview = $this->build_preview(
                    $mapping,
                    array(),
                    $existing_post,
                    $allow_update,
                    (string) $frontmatter['lang'],
                    $frontmatter['translations'],
                    $this->resolve_translation_targets(
                        $mapping['post']['post_name'],
                        $mapping['post']['post_type'],
                        (string) $frontmatter['lang'],
                        $frontmatter['translations'],
                        $existing_post
                    ),
                    array(),
                    array(),
                    array()
                );
                if ($dry_run) {
                    $logger->warning(mui_translate('An existing post with the same slug was found. Enable the update option to run the update.'));

                    return array(
                        'success' => true,
                        'action' => 'update_blocked',
                        'dry_run' => true,
                        'post_id' => (int) $existing_post->ID,
                        'attachment_id' => 0,
                        'preview' => $initial_preview,
                        'logs' => $logger->all(),
                    );
                }

                throw new RuntimeException(mui_translate('An existing post with the same slug was found. Enable the update option to overwrite it.'));
            }

            if ($existing_post instanceof WP_Post) {
                $previous_hash = (string) get_post_meta($existing_post->ID, '_mui_markdown_source_hash', true);
                if ($previous_hash !== '' && hash_equals($previous_hash, $source_hash)) {
                    $logger->warning(mui_translate('`source_hash` matches the previous import. Saving was skipped.'));

                    return array(
                        'success' => true,
                        'action' => 'no_change',
                        'dry_run' => $dry_run,
                        'post_id' => (int) $existing_post->ID,
                        'attachment_id' => 0,
                        'preview' => $preview,
                        'logs' => $logger->all(),
                    );
                }
            }

            $source_context_path = $this->guess_markdown_source_path($uploaded_file, $existing_post);
            $featured_image_reference = $mapping['featured_image'];
            $media_context = $this->resolve_media_context(
                $parsed['markdown'],
                $featured_image_reference
            );
            $converted_markdown = $this->resolve_markdown_image_references(
                $parsed['markdown'],
                $source_context_path,
                $logger,
                $media_context['has_relative_images']
            );
            $conversion = $this->converter->convert($converted_markdown['markdown']);
            foreach ($conversion['warnings'] as $warning) {
                $logger->warning($warning);
            }

            $mapping['post']['post_content'] = $conversion['html'];
            $mapping['featured_image'] = array();
            if ($source_context_path !== '' || !$media_context['featured_is_relative'] || $dry_run) {
                $mapping['featured_image'] = $this->resolve_featured_image(
                    $featured_image_reference,
                    $source_context_path,
                    $logger,
                    $media_context['featured_is_relative']
                );
            }
            $resolved_terms = $this->mapper->resolve_terms($mapping['taxonomy_slugs'], $mapping['post']['post_type'], !$dry_run, $logger);
            $translation_targets = $this->resolve_translation_targets(
                $mapping['post']['post_name'],
                $mapping['post']['post_type'],
                (string) $frontmatter['lang'],
                $frontmatter['translations'],
                $existing_post
            );

            if ($dry_run) {
                $preview = $this->build_preview(
                    $mapping,
                    $resolved_terms,
                    $existing_post,
                    $allow_update,
                    (string) $frontmatter['lang'],
                    $frontmatter['translations'],
                    $translation_targets,
                    $converted_markdown['resolved_images'],
                    $mapping['featured_image'],
                    array()
                );
                $logger->info(mui_translate('Dry run only. No content was saved.'));

                return array(
                    'success' => true,
                    'action' => $existing_post instanceof WP_Post ? 'update' : 'create',
                    'dry_run' => true,
                    'post_id' => $existing_post instanceof WP_Post ? (int) $existing_post->ID : 0,
                    'attachment_id' => 0,
                    'preview' => $preview,
                    'logs' => $logger->all(),
                );
            }

            if ($this->is_existing_attachment_payload($uploaded_file)) {
                $attachment_id = (int) $uploaded_file['attachment_id'];
            } else {
                $reused_attachment = $this->maybe_replace_existing_attachment($uploaded_file, $existing_post);
                if (!empty($reused_attachment['attachment_id'])) {
                    $attachment_id = (int) $reused_attachment['attachment_id'];
                    $replaced_attachment_id = $attachment_id;
                    $replaced_attachment_backup_path = isset($reused_attachment['backup_path']) ? (string) $reused_attachment['backup_path'] : '';
                    $logger->info(mui_translate('Existing Markdown attachment was updated in place.'));
                } else {
                    $matching_attachment_id = $this->find_matching_attachment($uploaded_file);
                    if ($matching_attachment_id > 0) {
                        $attachment_id = $matching_attachment_id;
                        $logger->info(mui_translate('Matching Markdown attachment was reused from the Media Library.'));
                    } else {
                        $attachment_id = $this->store_attachment($uploaded_file);
                        $created_attachment = true;
                    }
                }
            }

            if ($source_context_path === '' && ($media_context['has_relative_images'] || $media_context['featured_is_relative'])) {
                $source_context_path = (string) get_attached_file($attachment_id);
                $converted_markdown = $this->resolve_markdown_image_references(
                    $parsed['markdown'],
                    $source_context_path,
                    $logger,
                    $media_context['has_relative_images']
                );
                $conversion = $this->converter->convert($converted_markdown['markdown']);
                foreach ($conversion['warnings'] as $warning) {
                    $logger->warning($warning);
                }

                $mapping['post']['post_content'] = $conversion['html'];
                $mapping['featured_image'] = $this->resolve_featured_image(
                    $featured_image_reference,
                    $source_context_path,
                    $logger,
                    $media_context['featured_is_relative']
                );
            }

            $preview = $this->build_preview(
                $mapping,
                $resolved_terms,
                $existing_post,
                $allow_update,
                (string) $frontmatter['lang'],
                $frontmatter['translations'],
                $translation_targets,
                $converted_markdown['resolved_images'],
                $mapping['featured_image'],
                array()
            );

            $new_post_id = $this->save_post($mapping, $resolved_terms, $attachment_id, $source_hash, $existing_post);
            $this->sync_polylang_translations($new_post_id, $mapping['post']['post_type'], $frontmatter, $logger);

            $logger->success($existing_post instanceof WP_Post
                ? mui_translate('Existing post updated.')
                : mui_translate('New post created.'));

            $this->cleanup_attachment_backup($replaced_attachment_backup_path);

            return array(
                'success' => true,
                'action' => $existing_post instanceof WP_Post ? 'update' : 'create',
                'dry_run' => false,
                'post_id' => $new_post_id,
                'attachment_id' => $attachment_id,
                'preview' => $preview,
                'logs' => $logger->all(),
            );
        } catch (Throwable $throwable) {
            if ($new_post_id > 0 && !($existing_post instanceof WP_Post)) {
                wp_delete_post($new_post_id, true);
            }

            if ($created_attachment && $attachment_id > 0) {
                wp_delete_attachment($attachment_id, true);
            }

            if ($replaced_attachment_id > 0) {
                $this->restore_attachment_backup($replaced_attachment_id, $replaced_attachment_backup_path);
            }

            $logger->error($throwable->getMessage());

            return array(
                'success' => false,
                'action' => 'error',
                'dry_run' => $dry_run,
                'post_id' => $existing_post instanceof WP_Post ? (int) $existing_post->ID : 0,
                'attachment_id' => 0,
                'preview' => $preview,
                'logs' => $logger->all(),
            );
        }
    }

    /**
     * @param array<string, mixed> $uploaded_file
     */
    private function assert_uploaded_file(array $uploaded_file): void
    {
        if (empty($uploaded_file) || !isset($uploaded_file['name'], $uploaded_file['tmp_name'])) {
            throw new RuntimeException(mui_translate('Select a Markdown file.'));
        }

        $error_code = isset($uploaded_file['error']) ? (int) $uploaded_file['error'] : UPLOAD_ERR_OK;
        if ($error_code !== UPLOAD_ERR_OK) {
            /* translators: %d: PHP upload error code. */
            throw new RuntimeException(
                /* translators: %d: PHP upload error code. */
                mui_translatef('File upload failed. Error code: %d', absint($error_code))
            );
        }

        if (strtolower((string) pathinfo((string) $uploaded_file['name'], PATHINFO_EXTENSION)) !== 'md') {
            throw new RuntimeException(mui_translate('Only `.md` files can be uploaded.'));
        }
    }

    private function find_existing_post(string $slug, string $post_type, string $language = ''): ?WP_Post
    {
        $posts = get_posts(
            array(
                'name' => $slug,
                'post_type' => $post_type,
                'post_status' => 'any',
                'posts_per_page' => -1,
            )
        );

        if ($language === '' || !$this->should_use_polylang_for_post_type($post_type)) {
            if (count($posts) > 1) {
                throw new RuntimeException(mui_translate('Multiple posts share the same `slug + post_type`, so the update target cannot be determined.'));
            }

            if (count($posts) === 1 && $posts[0] instanceof WP_Post) {
                return $posts[0];
            }

            return null;
        }

        $matching_posts = array();
        foreach ($posts as $post) {
            if (!$post instanceof WP_Post) {
                continue;
            }

            $post_language = pll_get_post_language($post->ID, 'slug');
            if ($post_language === $language) {
                $matching_posts[] = $post;
            }
        }

        if (count($matching_posts) > 1) {
            throw new RuntimeException(mui_translate('Multiple posts share the same `slug + post_type`, so the update target cannot be determined.'));
        }

        if (count($matching_posts) === 1 && $matching_posts[0] instanceof WP_Post) {
            return $matching_posts[0];
        }

        return null;
    }

    /**
     * @param array<string, mixed> $uploaded_file
     */
    private function is_existing_attachment_payload(array $uploaded_file): bool
    {
        return !empty($uploaded_file['is_existing_attachment']) && !empty($uploaded_file['attachment_id']);
    }

    /**
     * @param array<string, mixed> $uploaded_file
     * @param array<string, scalar>
     * @return array{attachment_id?: int, backup_path?: string}
     */
    private function maybe_replace_existing_attachment(array $uploaded_file, ?WP_Post $existing_post): array
    {
        if (!$existing_post instanceof WP_Post) {
            return array();
        }

        $attachment_id = (int) get_post_meta($existing_post->ID, '_mui_markdown_attachment_id', true);
        if ($attachment_id <= 0) {
            return array();
        }

        $existing_path = get_attached_file($attachment_id);
        $uploaded_tmp_name = isset($uploaded_file['tmp_name']) ? (string) $uploaded_file['tmp_name'] : '';
        if ($uploaded_tmp_name === '' || !file_exists($uploaded_tmp_name) || !is_string($existing_path) || $existing_path === '') {
            return array();
        }

        $existing_dir = dirname($existing_path);
        if (!is_dir($existing_dir) || !wp_is_writable($existing_dir)) {
            return array();
        }

        if (file_exists($existing_path) && !wp_is_writable($existing_path)) {
            return array();
        }

        $backup_path = '';
        if (file_exists($existing_path)) {
            $backup_path = $existing_path . '.mui-backup-' . uniqid('', true);
            if (!copy($existing_path, $backup_path)) {
                return array();
            }
        }

        if (!copy($uploaded_tmp_name, $existing_path)) {
            $this->restore_attachment_backup($attachment_id, $backup_path);
            return array();
        }

        return array(
            'attachment_id' => $attachment_id,
            'backup_path' => $backup_path,
        );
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
     * @param array<string, mixed> $uploaded_file
     */
    private function store_attachment(array $uploaded_file): int
    {
        require_once ABSPATH . 'wp-admin/includes/file.php';

        $upload_handler = !empty($uploaded_file['is_cached']) ? 'wp_handle_sideload' : 'wp_handle_upload';
        $upload = $upload_handler(
            $uploaded_file,
            array(
                'test_form' => false,
                'test_type' => false,
                'mimes' => array('md' => 'text/plain|text/markdown|text/x-markdown'),
            )
        );

        if (!is_array($upload) || isset($upload['error'])) {
            $message = is_array($upload) && isset($upload['error'])
                ? (string) $upload['error']
                : mui_translate('Failed to save the Markdown file.');
            $safe_message = sanitize_text_field($message);
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is handled server-side and not rendered directly.
            throw new RuntimeException($safe_message);
        }

        $attachment_id = wp_insert_attachment(
            array(
                'post_mime_type' => isset($upload['type']) && $upload['type'] !== '' ? $upload['type'] : 'text/markdown',
                'post_title' => sanitize_text_field(pathinfo((string) $uploaded_file['name'], PATHINFO_FILENAME)),
                'post_status' => 'inherit',
            ),
            $upload['file']
        );

        if (is_wp_error($attachment_id) || !$attachment_id) {
            throw new RuntimeException(mui_translate('Failed to create the attachment.'));
        }

        return (int) $attachment_id;
    }

    private function cleanup_attachment_backup(string $backup_path): void
    {
        if ($backup_path !== '' && file_exists($backup_path)) {
            wp_delete_file($backup_path);
        }
    }

    private function restore_attachment_backup(int $attachment_id, string $backup_path): void
    {
        if ($backup_path === '' || !file_exists($backup_path)) {
            return;
        }

        $existing_path = get_attached_file($attachment_id);
        if (is_string($existing_path) && $existing_path !== '') {
            copy($backup_path, $existing_path);
        }

        wp_delete_file($backup_path);
    }

    /**
     * @return array{has_relative_images: bool, featured_is_relative: bool}
     */
    private function resolve_media_context(string $markdown, string $featured_image): array
    {
        return array(
            'has_relative_images' => $this->markdown_contains_relative_images($markdown),
            'featured_is_relative' => $this->is_relative_media_reference($featured_image),
        );
    }

    /**
     * @param array<string, mixed> $uploaded_file
     */
    private function guess_markdown_source_path(array $uploaded_file, ?WP_Post $existing_post): string
    {
        if ($this->is_existing_attachment_payload($uploaded_file)) {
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
     * @return array{markdown: string, resolved_images: array<int, array<string, scalar>>}
     */
    private function resolve_markdown_image_references(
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
                        $logger->warning(mui_translate('Relative images require a Markdown attachment path in uploads or a matching Media Library image.'));
                    } elseif (($resolution['status'] ?? '') === 'missing') {
                        /* translators: %s: relative image path from the Markdown file. */
                        $logger->warning(
                            /* translators: %s: relative image path from the Markdown file. */
                            mui_translatef('Relative image `%s` was not found in uploads or matching Media Library entries.', sanitize_text_field($destination))
                        );
                    } elseif (($resolution['status'] ?? '') === 'unregistered') {
                        /* translators: %s: relative image path from the Markdown file. */
                        $logger->warning(
                            /* translators: %s: relative image path from the Markdown file. */
                            mui_translatef('Relative image `%s` exists in uploads but is not registered in the Media Library.', sanitize_text_field($destination))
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
    private function resolve_featured_image(string $featured_image, string $source_path, MUI_Logger $logger, bool $is_relative): array
    {
        if ($featured_image === '') {
            return array();
        }

        $resolution = $this->resolve_media_reference($featured_image, $source_path);
        if (($resolution['status'] ?? '') === 'resolved') {
            return $resolution;
        }

        if (!$is_relative) {
            throw new RuntimeException(mui_translate('`featuredImage` must reference an existing Media Library image attachment.'));
        }

        if (($resolution['status'] ?? '') === 'source_unavailable') {
            throw new RuntimeException(mui_translate('`featuredImage` requires a Markdown attachment path in uploads or a matching Media Library image.'));
        }

        if (($resolution['status'] ?? '') === 'missing') {
            /* translators: %s: featured image path from frontmatter. */
            throw new RuntimeException(
                /* translators: %s: featured image path from frontmatter. */
                mui_translatef('`featuredImage` `%s` was not found in uploads or matching Media Library entries.', sanitize_text_field($featured_image))
            );
        }

        /* translators: %s: featured image path from frontmatter. */
        $logger->warning(
            /* translators: %s: featured image path from frontmatter. */
            mui_translatef('`featuredImage` `%s` exists in uploads but is not registered in the Media Library.', sanitize_text_field($featured_image))
        );

        throw new RuntimeException(mui_translate('`featuredImage` must reference an existing Media Library image attachment.'));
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
                return array(
                    'reference' => $reference,
                    'status' => 'unregistered',
                );
            }

            return array(
                'reference' => $reference,
                'status' => 'resolved',
                'attachment_id' => $attachment_id,
                'url' => $reference,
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

    /**
     * @param array<string, mixed> $mapping
     * @param array<string, array<int, int>> $resolved_terms
     */
    private function save_post(array $mapping, array $resolved_terms, int $attachment_id, string $source_hash, ?WP_Post $existing_post): int
    {
        $post_data = $mapping['post'];
        if ($existing_post instanceof WP_Post) {
            $post_data['ID'] = (int) $existing_post->ID;
        }

        $post_id = wp_insert_post($post_data, true, false);
        if (is_wp_error($post_id)) {
            throw new RuntimeException(mui_translate('Failed to save the post.'));
        }

        foreach ($resolved_terms as $taxonomy => $term_ids) {
            $result = wp_set_object_terms($post_id, $term_ids, $taxonomy, false);
            if (is_wp_error($result)) {
                $safe_taxonomy = sanitize_key($taxonomy);
                /* translators: %s: taxonomy slug that failed to save. */
                throw new RuntimeException(
                    /* translators: %s: taxonomy slug that failed to save. */
                    mui_translatef('Failed to save taxonomy `%s`.', $safe_taxonomy)
                );
            }
        }

        foreach ($mapping['meta'] as $key => $value) {
            update_post_meta($post_id, $key, $value);
        }

        if (!empty($mapping['featured_image']['attachment_id'])) {
            set_post_thumbnail($post_id, (int) $mapping['featured_image']['attachment_id']);
        }

        $imported_at = current_time('mysql', true);
        update_post_meta($post_id, '_mui_markdown_attachment_id', $attachment_id);
        update_post_meta($post_id, '_mui_markdown_source_hash', $source_hash);
        update_post_meta($post_id, '_mui_markdown_imported_at', $imported_at);

        return (int) $post_id;
    }

    /**
     * @param array<string, mixed> $mapping
     * @param array<string, array<int, int>> $resolved_terms
     * @param array<string, string> $translations
     * @param array<string, array{slug: string, post_id: int, status: string}> $translation_targets
     * @param array<int, array<string, scalar>> $resolved_images
     * @param array<string, scalar> $featured_image
     * @return array<string, mixed>
     */
    private function build_preview(
        array $mapping,
        array $resolved_terms,
        ?WP_Post $existing_post,
        bool $allow_update,
        string $language,
        array $translations,
        array $translation_targets,
        array $resolved_images,
        array $featured_image,
        array $image_warnings
    ): array
    {
        return array(
            'mode' => $existing_post instanceof WP_Post ? 'update' : 'create',
            'mode_label' => $existing_post instanceof WP_Post
                ? mui_translate('Update existing post')
                : mui_translate('Create new post'),
            'lang' => $language,
            'title' => $mapping['post']['post_title'],
            'slug' => $mapping['post']['post_name'],
            'post_type' => $mapping['post']['post_type'],
            'post_status' => $mapping['post']['post_status'],
            'update_enabled' => $allow_update,
            'existing_post_id' => $existing_post instanceof WP_Post ? (int) $existing_post->ID : 0,
            'existing_post_title' => $existing_post instanceof WP_Post ? (string) $existing_post->post_title : '',
            'existing_post_status' => $existing_post instanceof WP_Post ? (string) $existing_post->post_status : '',
            'existing_post_edit_link' => $existing_post instanceof WP_Post ? (string) get_edit_post_link($existing_post->ID, '') : '',
            'translations' => $translations,
            'translation_targets' => $translation_targets,
            'taxonomy_slugs' => $mapping['taxonomy_slugs'],
            'resolved_terms' => $resolved_terms,
            'meta' => $mapping['meta'],
            'resolved_images' => $resolved_images,
            'featured_image' => $featured_image,
            'image_warnings' => $image_warnings,
        );
    }

    /**
     * @param array<string, string> $translations
     */
    private function assert_polylang_configuration(string $post_type, string $language, array $translations): void
    {
        if ($language === '' && empty($translations)) {
            return;
        }

        if (
            !function_exists('pll_set_post_language')
            || !function_exists('pll_get_post_language')
            || !function_exists('pll_save_post_translations')
        ) {
            throw new RuntimeException(mui_translate('Polylang is required when `lang` or `translations` is provided.'));
        }

        if (function_exists('pll_is_translated_post_type') && !pll_is_translated_post_type($post_type)) {
            /* translators: %s: WordPress post type slug. */
            throw new RuntimeException(
                /* translators: %s: WordPress post type slug. */
                mui_translatef('Polylang does not manage post type `%s`.', sanitize_key($post_type))
            );
        }

        if (!function_exists('pll_languages_list')) {
            return;
        }

        $languages = pll_languages_list(array('fields' => 'slug'));
        if (!is_array($languages) || empty($languages)) {
            return;
        }

        if ($language !== '' && !in_array($language, $languages, true)) {
            /* translators: %s: Polylang language slug. */
            throw new RuntimeException(
                /* translators: %s: Polylang language slug. */
                mui_translatef('Polylang language `%s` does not exist.', sanitize_key($language))
            );
        }

        foreach (array_keys($translations) as $translation_language) {
            if (!in_array($translation_language, $languages, true)) {
                /* translators: %s: Polylang language slug. */
                throw new RuntimeException(
                    /* translators: %s: Polylang language slug. */
                    mui_translatef('Polylang language `%s` does not exist.', sanitize_key($translation_language))
                );
            }
        }
    }

    private function should_use_polylang_for_post_type(string $post_type): bool
    {
        return function_exists('pll_get_post_language')
            && (!function_exists('pll_is_translated_post_type') || pll_is_translated_post_type($post_type));
    }

    /**
     * @param array<string, string> $translations
     * @return array<string, array{slug: string, post_id: int, status: string}>
     */
    private function resolve_translation_targets(
        string $current_slug,
        string $post_type,
        string $language,
        array $translations,
        ?WP_Post $existing_post
    ): array {
        if ($language === '') {
            return array();
        }

        $targets = array(
            $language => array(
                'slug' => $current_slug,
                'post_id' => $existing_post instanceof WP_Post ? (int) $existing_post->ID : 0,
                'status' => $existing_post instanceof WP_Post ? 'matched_current' : 'current_pending',
            ),
        );

        foreach ($translations as $translation_language => $translation_slug) {
            if ($translation_language === $language) {
                continue;
            }

            $translation_post = $this->find_existing_post($translation_slug, $post_type, $translation_language);
            $targets[$translation_language] = array(
                'slug' => $translation_slug,
                'post_id' => $translation_post instanceof WP_Post ? (int) $translation_post->ID : 0,
                'status' => $translation_post instanceof WP_Post ? 'matched' : 'missing',
            );
        }

        return $targets;
    }

    /**
     * @param array<string, mixed> $frontmatter
     */
    private function sync_polylang_translations(int $post_id, string $post_type, array $frontmatter, MUI_Logger $logger): void
    {
        $language = isset($frontmatter['lang']) ? (string) $frontmatter['lang'] : '';
        if ($language === '' || !$this->should_use_polylang_for_post_type($post_type)) {
            return;
        }

        pll_set_post_language($post_id, $language);

        $translation_map = array($language => $post_id);
        $translations = isset($frontmatter['translations']) && is_array($frontmatter['translations'])
            ? $frontmatter['translations']
            : array();

        foreach ($translations as $translation_language => $translation_slug) {
            if ($translation_language === $language) {
                continue;
            }

            $translation_post = $this->find_existing_post((string) $translation_slug, $post_type, (string) $translation_language);
            if (!$translation_post instanceof WP_Post) {
                /* translators: 1: Polylang language slug, 2: post slug. */
                $logger->warning(
                    /* translators: 1: Polylang language slug, 2: post slug. */
                    mui_translatef(
                        'Translation target for language `%1$s` with slug `%2$s` was not found.',
                        sanitize_key((string) $translation_language),
                        sanitize_title((string) $translation_slug)
                    )
                );
                continue;
            }

            $translation_map[(string) $translation_language] = (int) $translation_post->ID;
        }

        if (function_exists('pll_get_post_translations')) {
            foreach (array_values($translation_map) as $translation_post_id) {
                $existing_translations = pll_get_post_translations($translation_post_id);
                if (!is_array($existing_translations)) {
                    continue;
                }

                foreach ($existing_translations as $existing_language => $existing_post_id) {
                    $existing_language = sanitize_key((string) $existing_language);
                    $existing_post_id = (int) $existing_post_id;
                    if ($existing_language === '' || $existing_post_id <= 0 || isset($translation_map[$existing_language])) {
                        continue;
                    }

                    $translation_map[$existing_language] = $existing_post_id;
                }
            }
        }

        if (count($translation_map) <= 1) {
            return;
        }

        pll_save_post_translations($translation_map);
        /* translators: %s: comma-separated Polylang language slugs. */
        $logger->info(
            /* translators: %s: comma-separated Polylang language slugs. */
            mui_translatef('Linked translations for languages: %s', implode(', ', array_keys($translation_map)))
        );
    }

}
