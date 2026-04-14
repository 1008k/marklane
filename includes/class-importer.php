<?php

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This file builds exception and logger strings for server-side handling, not direct output.
final class MUI_Importer
{
    private MUI_Frontmatter_Parser $parser;
    private MUI_Markdown_Converter $converter;
    private MUI_Validator $validator;
    private MUI_Post_Mapper $mapper;
    private MUI_Media_Resolver $media_resolver;
    private MUI_Meta_Persister $meta_persister;

    /**
     * @var array<string, mixed>
     */
    private array $whitelist;

    /**
     * @param array<string, mixed> $whitelist
     */
    public function __construct(
        MUI_Frontmatter_Parser $parser,
        MUI_Markdown_Converter $converter,
        MUI_Validator $validator,
        MUI_Post_Mapper $mapper,
        array $whitelist,
        ?MUI_Media_Resolver $media_resolver = null,
        ?MUI_Meta_Persister $meta_persister = null
    ) {
        $this->parser = $parser;
        $this->converter = $converter;
        $this->validator = $validator;
        $this->mapper = $mapper;
        $this->whitelist = $whitelist;
        $this->media_resolver = $media_resolver ?? new MUI_Media_Resolver();
        $this->meta_persister = $meta_persister ?? new MUI_Meta_Persister();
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
     * @param array{dry_run?: bool, allow_update?: bool, status_mode?: string, date_mode?: string, recover_invalid_frontmatter?: bool} $options
     * @return array<string, mixed>
     */
    public function process(array $uploaded_file, array $options): array
    {
        $logger = new MUI_Logger();
        $dry_run = !empty($options['dry_run']);
        $allow_update = !empty($options['allow_update']);
        $status_mode = isset($options['status_mode']) ? (string) $options['status_mode'] : 'frontmatter';
        $date_mode = isset($options['date_mode']) ? (string) $options['date_mode'] : 'frontmatter';
        $recover_invalid_frontmatter = !empty($options['recover_invalid_frontmatter']);
        $attachment_id = 0;
        $created_attachment = false;
        $replaced_attachment_id = 0;
        $replaced_attachment_backup_path = '';
        $new_post_id = 0;
        $existing_post = null;
        $preview = array();
        $frontmatter_recovery = false;

        try {
            $this->assert_uploaded_file($uploaded_file);

            $parsed = $this->parser->parse_file((string) $uploaded_file['tmp_name'], $recover_invalid_frontmatter);
            $frontmatter_recovery = !empty($parsed['frontmatter_recovery']);
            if ($frontmatter_recovery) {
                $allow_update = false;
                $status_mode = 'frontmatter';
                $date_mode = 'frontmatter';
                $logger->warning(
                    __('Invalid frontmatter was ignored. The Markdown body will be imported as a new draft using the filename and first H1.', 'markdown-upload-importer')
                );
            }

            $parsed['frontmatter'] = $this->apply_frontmatter_defaults(
                $parsed['frontmatter'],
                $parsed['markdown'],
                isset($uploaded_file['name']) ? (string) $uploaded_file['name'] : ''
            );
            $source_hash = hash('sha256', $parsed['normalized_source']);
            $frontmatter = $this->validator->validate($parsed['frontmatter'], $this->whitelist, $logger);
            $date_context_post = null;
            if (!$frontmatter_recovery && $date_mode === 'keep_existing') {
                try {
                    $date_context_post = $this->find_existing_post(
                        (string) $frontmatter['slug'],
                        (string) $frontmatter['postType'],
                        (string) $frontmatter['lang']
                    );
                } catch (RuntimeException $exception) {
                    $date_context_post = null;
                }
            }

            $mapping = $this->mapper->map($frontmatter, $status_mode, $date_mode, $date_context_post);

            if (!post_type_exists($mapping['post']['post_type'])) {
                throw new RuntimeException(
                    /* translators: %s: requested WordPress post type slug. */
                    sprintf(__('Post type `%s` does not exist.', 'markdown-upload-importer'), sanitize_key((string) $mapping['post']['post_type']))
                );
            }

            $polylang_available = $this->assert_polylang_configuration(
                (string) $mapping['post']['post_type'],
                (string) $frontmatter['lang'],
                $frontmatter['translations'],
                $logger
            );
            if (!$frontmatter_recovery) {
                $existing_post = $this->find_existing_post(
                    $mapping['post']['post_name'],
                    $mapping['post']['post_type'],
                    (string) $frontmatter['lang']
                );
            }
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
                    array(),
                    $mapping['meta'],
                    $date_mode
                );
                if ($dry_run) {
                    $logger->warning(__('An existing post with the same slug was found. Enable overwrite to update it.', 'markdown-upload-importer'));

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

                throw new RuntimeException(__('An existing post with the same slug was found. Enable overwrite to replace it.', 'markdown-upload-importer'));
            }

            if ($existing_post instanceof WP_Post) {
                $previous_hash = (string) get_post_meta($existing_post->ID, '_mui_markdown_source_hash', true);
                if ($previous_hash !== '' && hash_equals($previous_hash, $source_hash)) {
                    $logger->warning(__('`source_hash` matches the previous import. Saving was skipped.', 'markdown-upload-importer'));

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

            $source_context_path = $this->media_resolver->guess_markdown_source_path($uploaded_file, $existing_post);
            $featured_image_reference = $mapping['featured_image'];
            $media_context = $this->media_resolver->resolve_media_context(
                $parsed['markdown'],
                $featured_image_reference
            );
            $converted_markdown = $this->media_resolver->resolve_markdown_image_references(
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
                $mapping['featured_image'] = $this->media_resolver->resolve_featured_image(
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
                    array(),
                    $mapping['meta'],
                    $date_mode
                );
                $logger->info(__('Dry run only. No content was saved.', 'markdown-upload-importer'));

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
                if (empty($reused_attachment['attachment_id'])) {
                    $reused_attachment = $this->maybe_replace_same_named_attachment($uploaded_file);
                }
                if (!empty($reused_attachment['attachment_id'])) {
                    $attachment_id = (int) $reused_attachment['attachment_id'];
                    $replaced_attachment_id = $attachment_id;
                    $replaced_attachment_backup_path = isset($reused_attachment['backup_path']) ? (string) $reused_attachment['backup_path'] : '';
                    $logger->info(__('Existing Markdown attachment was updated in place.', 'markdown-upload-importer'));
                } else {
                    $matching_attachment_id = $this->find_matching_attachment($uploaded_file);
                    if ($matching_attachment_id > 0) {
                        $attachment_id = $matching_attachment_id;
                        $logger->info(__('Matching Markdown attachment was reused from the Media Library.', 'markdown-upload-importer'));
                    } else {
                        $attachment_id = $this->store_attachment($uploaded_file);
                        $created_attachment = true;
                    }
                }
            }

            if ($source_context_path === '' && ($media_context['has_relative_images'] || $media_context['featured_is_relative'])) {
                $source_context_path = (string) get_attached_file($attachment_id);
                $converted_markdown = $this->media_resolver->resolve_markdown_image_references(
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
                $mapping['featured_image'] = $this->media_resolver->resolve_featured_image(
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
                array(),
                $mapping['meta'],
                $date_mode
            );

            $new_post_id = $this->save_post($mapping, $resolved_terms, $attachment_id, $source_hash, $existing_post);
            if ($polylang_available) {
                $this->sync_polylang_translations($new_post_id, $mapping['post']['post_type'], $frontmatter, $logger);
            }

            $logger->success($existing_post instanceof WP_Post
                ? __('Existing post updated.', 'markdown-upload-importer')
                : __('New post created.', 'markdown-upload-importer'));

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
            throw new RuntimeException(__('Select a Markdown file.', 'markdown-upload-importer'));
        }

        $error_code = isset($uploaded_file['error']) ? (int) $uploaded_file['error'] : UPLOAD_ERR_OK;
        if ($error_code !== UPLOAD_ERR_OK) {
            /* translators: %d: PHP upload error code. */
            throw new RuntimeException(
                /* translators: %d: PHP upload error code. */
                sprintf(__('File upload failed. Error code: %d', 'markdown-upload-importer'), absint($error_code))
            );
        }

        if (strtolower((string) pathinfo((string) $uploaded_file['name'], PATHINFO_EXTENSION)) !== 'md') {
            throw new RuntimeException(__('Only `.md` files can be uploaded.', 'markdown-upload-importer'));
        }
    }

    /**
     * @param array<string, mixed> $frontmatter
     * @return array<string, mixed>
     */
    private function apply_frontmatter_defaults(array $frontmatter, string $markdown, string $uploaded_name): array
    {
        if (
            isset($frontmatter['title'])
            && is_string($frontmatter['title'])
            && trim($frontmatter['title']) !== ''
            && isset($frontmatter['slug'])
            && is_string($frontmatter['slug'])
            && trim($frontmatter['slug']) !== ''
        ) {
            return $frontmatter;
        }

        $filename_base = pathinfo($uploaded_name, PATHINFO_FILENAME);
        $fallback_slug = sanitize_title((string) $filename_base);
        $fallback_title = $this->extract_title_from_markdown($markdown);

        if (
            (!isset($frontmatter['title']) || !is_string($frontmatter['title']) || trim($frontmatter['title']) === '')
            && $fallback_title !== ''
        ) {
            $frontmatter['title'] = $fallback_title;
        }

        if (
            (!isset($frontmatter['slug']) || !is_string($frontmatter['slug']) || trim($frontmatter['slug']) === '')
            && $fallback_slug !== ''
        ) {
            $frontmatter['slug'] = $fallback_slug;
        }

        return $frontmatter;
    }

    private function extract_title_from_markdown(string $markdown): string
    {
        if (preg_match('/^\#\s+(.+)$/m', $markdown, $matches) === 1) {
            return trim(wp_strip_all_tags($matches[1]));
        }

        return '';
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
                throw new RuntimeException(__('Multiple posts share the same `slug + post_type`, so the update target cannot be determined.', 'markdown-upload-importer'));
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
            throw new RuntimeException(__('Multiple posts share the same `slug + post_type`, so the update target cannot be determined.', 'markdown-upload-importer'));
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
     * @return array{attachment_id?: int, backup_path?: string}
     */
    private function maybe_replace_same_named_attachment(array $uploaded_file): array
    {
        $uploaded_name = isset($uploaded_file['name']) ? basename((string) $uploaded_file['name']) : '';
        if ($uploaded_name === '' || strtolower((string) pathinfo($uploaded_name, PATHINFO_EXTENSION)) !== 'md') {
            return array();
        }

        $attachment_id = $this->find_unambiguous_markdown_attachment_by_filename($uploaded_name);
        if ($attachment_id <= 0) {
            return array();
        }

        return $this->replace_attachment_file($attachment_id, $uploaded_file);
    }

    /**
     * @param array<string, mixed> $uploaded_file
     * @return array{attachment_id?: int, backup_path?: string}
     */
    private function replace_attachment_file(int $attachment_id, array $uploaded_file): array
    {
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

    private function find_unambiguous_markdown_attachment_by_filename(string $filename): int
    {
        $attachments = get_posts(
            array(
                'post_type' => 'attachment',
                'post_status' => 'inherit',
                'posts_per_page' => -1,
            )
        );

        $matches = array();
        foreach ($attachments as $attachment) {
            if (!$attachment instanceof WP_Post) {
                continue;
            }

            $attachment_path = get_attached_file($attachment->ID);
            if (!is_string($attachment_path) || $attachment_path === '') {
                continue;
            }

            if (strtolower((string) pathinfo($attachment_path, PATHINFO_EXTENSION)) !== 'md') {
                continue;
            }

            if (basename($attachment_path) !== $filename) {
                continue;
            }

            $matches[] = (int) $attachment->ID;
            if (count($matches) > 1) {
                return 0;
            }
        }

        return isset($matches[0]) ? (int) $matches[0] : 0;
    }

    /**
     * @param array<string, mixed> $uploaded_file
     */
    private function find_matching_attachment(array $uploaded_file): int
    {
        $uploaded_tmp_name = isset($uploaded_file['tmp_name']) ? (string) $uploaded_file['tmp_name'] : '';
        if ($uploaded_tmp_name === '' || !file_exists($uploaded_tmp_name)) {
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
                : __('Failed to save the Markdown file.', 'markdown-upload-importer');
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
            throw new RuntimeException(__('Failed to create the attachment.', 'markdown-upload-importer'));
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
            throw new RuntimeException(__('Failed to save the post.', 'markdown-upload-importer'));
        }

        foreach ($resolved_terms as $taxonomy => $term_ids) {
            $result = wp_set_object_terms($post_id, $term_ids, $taxonomy, false);
            if (is_wp_error($result)) {
                $safe_taxonomy = sanitize_key($taxonomy);
                /* translators: %s: taxonomy slug that failed to save. */
                throw new RuntimeException(
                    /* translators: %s: taxonomy slug that failed to save. */
                    sprintf(__('Failed to save taxonomy `%s`.', 'markdown-upload-importer'), $safe_taxonomy)
                );
            }
        }

        if (!empty($mapping['featured_image']['attachment_id'])) {
            set_post_thumbnail($post_id, (int) $mapping['featured_image']['attachment_id']);
        } elseif (
            isset($mapping['featured_image']['mode'], $mapping['featured_image']['external_url'])
            && $mapping['featured_image']['mode'] === 'external'
        ) {
            $this->set_external_featured_image($post_id, (string) $mapping['featured_image']['external_url']);
        }

        $this->meta_persister->persist((int) $post_id, isset($mapping['meta']) && is_array($mapping['meta']) ? $mapping['meta'] : array());

        $imported_at = current_time('mysql', true);
        update_post_meta($post_id, '_mui_markdown_attachment_id', $attachment_id);
        update_post_meta($post_id, '_mui_markdown_source_hash', $source_hash);
        update_post_meta($post_id, '_mui_markdown_imported_at', $imported_at);

        return (int) $post_id;
    }

    private function set_external_featured_image(int $post_id, string $image_url): void
    {
        if ($image_url === '' || !function_exists('fifu_dev_set_image')) {
            throw new RuntimeException(__('Failed to set the external featured image via FIFU.', 'markdown-upload-importer'));
        }

        if (function_exists('delete_post_meta')) {
            delete_post_meta($post_id, '_thumbnail_id');
        }

        fifu_dev_set_image($post_id, $image_url);
    }

    /**
     * @param array<string, mixed> $mapping
     * @param array<string, array<int, int>> $resolved_terms
     * @param array<string, string> $translations
     * @param array<string, array{slug: string, post_id: int, status: string}> $translation_targets
     * @param array<int, array<string, scalar>> $resolved_images
     * @param array<string, scalar> $featured_image
     * @param array<string, mixed> $meta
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
        array $image_warnings,
        array $meta,
        string $date_mode
    ): array
    {
        return array(
            'mode' => $existing_post instanceof WP_Post ? 'update' : 'create',
            'mode_label' => $existing_post instanceof WP_Post
                ? __('Overwrite existing post', 'markdown-upload-importer')
                : __('Create new post', 'markdown-upload-importer'),
            'date_mode' => $date_mode,
            'post_date' => isset($mapping['post']['post_date']) ? (string) $mapping['post']['post_date'] : '',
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
            'resolved_images' => $resolved_images,
            'featured_image' => $featured_image,
            'image_warnings' => $image_warnings,
            'meta' => $meta,
        );
    }

    /**
     * @param array<string, string> $translations
     */
    private function assert_polylang_configuration(string $post_type, string $language, array $translations, MUI_Logger $logger): bool
    {
        if ($language === '' && empty($translations)) {
            return false;
        }

        if (!$this->is_polylang_available()) {
            $logger->warning(__('Polylang is not active. `lang` and `translations` were ignored.', 'markdown-upload-importer'));

            return false;
        }

        if (function_exists('pll_is_translated_post_type') && !pll_is_translated_post_type($post_type)) {
            /* translators: %s: WordPress post type slug. */
            throw new RuntimeException(
                /* translators: %s: WordPress post type slug. */
                sprintf(__('Polylang does not manage post type `%s`.', 'markdown-upload-importer'), sanitize_key($post_type))
            );
        }

        if (!function_exists('pll_languages_list')) {
            return true;
        }

        $languages = pll_languages_list(array('fields' => 'slug'));
        if (!is_array($languages) || empty($languages)) {
            return true;
        }

        if ($language !== '' && !in_array($language, $languages, true)) {
            /* translators: %s: Polylang language slug. */
            throw new RuntimeException(
                /* translators: %s: Polylang language slug. */
                sprintf(__('Polylang language `%s` does not exist.', 'markdown-upload-importer'), sanitize_key($language))
            );
        }

        foreach (array_keys($translations) as $translation_language) {
            if (!in_array($translation_language, $languages, true)) {
                /* translators: %s: Polylang language slug. */
                throw new RuntimeException(
                    /* translators: %s: Polylang language slug. */
                    sprintf(__('Polylang language `%s` does not exist.', 'markdown-upload-importer'), sanitize_key($translation_language))
                );
            }
        }

        return true;
    }

    private function should_use_polylang_for_post_type(string $post_type): bool
    {
        return $this->is_polylang_available()
            && (!function_exists('pll_is_translated_post_type') || pll_is_translated_post_type($post_type));
    }

    private function is_polylang_available(): bool
    {
        if (array_key_exists('mui_test_polylang_available', $GLOBALS) && $GLOBALS['mui_test_polylang_available'] === false) {
            return false;
        }

        return function_exists('pll_set_post_language')
            && function_exists('pll_get_post_language')
            && function_exists('pll_save_post_translations');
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
                    sprintf(
                        /* translators: 1: Polylang language slug, 2: post slug. */
                        __('Translation target for language `%1$s` with slug `%2$s` was not found.', 'markdown-upload-importer'),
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
            sprintf(__('Linked translations for languages: %s', 'markdown-upload-importer'), implode(', ', array_keys($translation_map)))
        );
    }

}
// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
