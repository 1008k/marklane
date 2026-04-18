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
        $settings = $this->normalize_process_options($options);
        $dry_run = $settings['dry_run'];
        $attachment_id = 0;
        $created_attachment = false;
        $replaced_attachment_id = 0;
        $replaced_attachment_backup_path = '';
        $new_post_id = 0;
        $existing_post = null;
        $preview = array();

        try {
            $parsed = $this->parse_uploaded_markdown($uploaded_file, $settings);
            $context = $this->prepare_import_context_with_recovery($uploaded_file, $settings, $parsed, $logger);
            $settings = $context['settings'];
            $dry_run = $settings['dry_run'];
            $existing_post = $context['existing_post'];
            $initial_preview = $this->build_initial_preview($context);

            if ($existing_post instanceof WP_Post && !$settings['allow_update']) {
                $this->append_lookup_debug_logs($logger, $initial_preview);
                if ($dry_run) {
                    $logger->warning(__('An existing post with the same slug was found. Enable overwrite to update it.', 'markdown-upload-importer'));

                    return $this->build_process_result(
                        true,
                        'update_blocked',
                        true,
                        (int) $existing_post->ID,
                        0,
                        $initial_preview,
                        $logger
                    );
                }

                throw new RuntimeException(__('An existing post with the same slug was found. Enable overwrite to replace it.', 'markdown-upload-importer'));
            }

            if ($existing_post instanceof WP_Post && $this->has_same_source_hash($existing_post, $context['source_hash'])) {
                $this->append_lookup_debug_logs($logger, $initial_preview);
                $logger->warning(__('`source_hash` matches the previous import. Saving was skipped.', 'markdown-upload-importer'));

                return $this->build_process_result(
                    true,
                    'no_change',
                    $dry_run,
                    (int) $existing_post->ID,
                    0,
                    $initial_preview,
                    $logger
                );
            }

            $content_resolution = $this->prepare_content_context_with_recovery($uploaded_file, $context, $logger);
            $context = $content_resolution['context'];
            $settings = $context['settings'];
            $existing_post = $context['existing_post'];
            $content_context = $content_resolution['content_context'];
            $preview = $this->build_preview(
                $content_context['mapping'],
                $content_context['resolved_terms'],
                $existing_post,
                $settings['allow_update'],
                (string) $context['frontmatter']['lang'],
                $context['frontmatter']['translations'],
                $content_context['translation_targets'],
                $this->build_lookup_debug(
                    (string) $content_context['mapping']['post']['post_name'],
                    (string) $content_context['mapping']['post']['post_type'],
                    (string) $context['frontmatter']['lang'],
                    $existing_post
                ),
                $content_context['converted_markdown']['resolved_images'],
                $content_context['mapping']['featured_image'],
                array(),
                $content_context['mapping']['meta'],
                $settings['date_mode']
            );
            $this->append_lookup_debug_logs($logger, $preview);

            if ($dry_run) {
                $logger->info(__('Dry run only. No content was saved.', 'markdown-upload-importer'));

                return $this->build_process_result(
                    true,
                    $existing_post instanceof WP_Post ? 'update' : 'create',
                    true,
                    $existing_post instanceof WP_Post ? (int) $existing_post->ID : 0,
                    0,
                    $preview,
                    $logger
                );
            }

            $attachment_context = $this->resolve_attachment_context($uploaded_file, $existing_post, $logger);
            $attachment_id = $attachment_context['attachment_id'];
            $created_attachment = $attachment_context['created_attachment'];
            $replaced_attachment_id = $attachment_context['replaced_attachment_id'];
            $replaced_attachment_backup_path = $attachment_context['replaced_attachment_backup_path'];

            if ($content_context['should_refresh_from_attachment']) {
                $content_context = $this->refresh_content_context_from_attachment(
                    $content_context,
                    $attachment_id,
                    $context['parsed']['markdown'],
                    $logger
                );
            }
            $preview = $this->build_preview(
                $content_context['mapping'],
                $content_context['resolved_terms'],
                $existing_post,
                $settings['allow_update'],
                (string) $context['frontmatter']['lang'],
                $context['frontmatter']['translations'],
                $content_context['translation_targets'],
                $this->build_lookup_debug(
                    (string) $content_context['mapping']['post']['post_name'],
                    (string) $content_context['mapping']['post']['post_type'],
                    (string) $context['frontmatter']['lang'],
                    $existing_post
                ),
                $content_context['converted_markdown']['resolved_images'],
                $content_context['mapping']['featured_image'],
                array(),
                $content_context['mapping']['meta'],
                $settings['date_mode']
            );
            $this->append_lookup_debug_logs($logger, $preview);

            $new_post_id = $this->save_post(
                $content_context['mapping'],
                $content_context['resolved_terms'],
                $attachment_id,
                $context['source_hash'],
                $existing_post
            );
            if ($context['polylang_available']) {
                $this->sync_polylang_translations($new_post_id, $content_context['mapping']['post']['post_type'], $context['frontmatter'], $logger);
            }

            $logger->success($existing_post instanceof WP_Post
                ? __('Existing post updated.', 'markdown-upload-importer')
                : __('New post created.', 'markdown-upload-importer'));

            $this->cleanup_attachment_backup($replaced_attachment_backup_path);

            return $this->build_process_result(
                true,
                $existing_post instanceof WP_Post ? 'update' : 'create',
                false,
                $new_post_id,
                $attachment_id,
                $preview,
                $logger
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

            return $this->build_process_result(
                false,
                'error',
                $dry_run,
                $existing_post instanceof WP_Post ? (int) $existing_post->ID : 0,
                0,
                $preview,
                $logger
            );
        }
    }

    /**
     * @param array{dry_run?: bool, allow_update?: bool, status_mode?: string, date_mode?: string, recover_invalid_frontmatter?: bool} $options
     * @return array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool}
     */
    private function normalize_process_options(array $options): array
    {
        return array(
            'dry_run' => !empty($options['dry_run']),
            'allow_update' => !empty($options['allow_update']),
            'status_mode' => isset($options['status_mode']) ? (string) $options['status_mode'] : 'frontmatter',
            'date_mode' => isset($options['date_mode']) ? (string) $options['date_mode'] : 'frontmatter',
            'recover_invalid_frontmatter' => !empty($options['recover_invalid_frontmatter']),
        );
    }

    /**
     * @param array<string, mixed> $uploaded_file
     * @param array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool} $settings
     * @return array{frontmatter: array<string, mixed>, markdown: string, normalized_source: string, frontmatter_recovery: bool}
     */
    private function parse_uploaded_markdown(array $uploaded_file, array $settings): array
    {
        $this->assert_uploaded_file($uploaded_file);

        return $this->parser->parse_file((string) $uploaded_file['tmp_name'], $settings['recover_invalid_frontmatter']);
    }

    /**
     * @param array<string, mixed> $uploaded_file
     * @param array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool} $settings
     * @param array{frontmatter: array<string, mixed>, markdown: string, normalized_source: string, frontmatter_recovery: bool} $parsed
     * @return array{settings: array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool}, parsed: array<string, mixed>, frontmatter: array<string, mixed>, source_hash: string, mapping: array<string, mixed>, polylang_available: bool, existing_post: ?WP_Post, frontmatter_recovery: bool}
     */
    private function prepare_import_context_with_recovery(array $uploaded_file, array $settings, array $parsed, MUI_Logger $logger): array
    {
        if (!empty($parsed['frontmatter_recovery'])) {
            return $this->create_frontmatter_recovery_context($uploaded_file, $settings, $parsed, $logger);
        }

        if ($settings['recover_invalid_frontmatter']) {
            return $this->prepare_import_context_with_partial_recovery($uploaded_file, $settings, $parsed, $logger);
        }

        return $this->prepare_import_context($uploaded_file, $settings, $parsed, $logger, false);
    }

    /**
     * @param array<string, mixed> $uploaded_file
     * @param array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool} $settings
     * @param array{frontmatter: array<string, mixed>, markdown: string, normalized_source: string, frontmatter_recovery: bool} $parsed
     * @return array{settings: array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool}, parsed: array<string, mixed>, frontmatter: array<string, mixed>, source_hash: string, mapping: array<string, mixed>, polylang_available: bool, existing_post: ?WP_Post, frontmatter_recovery: bool}
     */
    private function prepare_import_context_with_partial_recovery(array $uploaded_file, array $settings, array $parsed, MUI_Logger $logger): array
    {
        $working_parsed = $parsed;
        $requires_new_post = false;

        while (true) {
            try {
                return $this->prepare_import_context($uploaded_file, $settings, $working_parsed, $logger, $requires_new_post);
            } catch (MUI_Frontmatter_Exception $exception) {
                $removed_fields = $this->remove_recoverable_frontmatter_fields(
                    $working_parsed['frontmatter'],
                    $exception->get_fields()
                );

                if (empty($removed_fields)) {
                    throw $exception;
                }

                $requires_new_post = $requires_new_post || $this->removed_fields_require_new_post($removed_fields);
                if ($requires_new_post) {
                    $settings['allow_update'] = false;
                }
                $this->log_partial_frontmatter_recovery($logger, $removed_fields, $requires_new_post);
            }
        }
    }

    /**
     * @param array<string, mixed> $uploaded_file
     * @param array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool} $settings
     * @param array{frontmatter: array<string, mixed>, markdown: string, normalized_source: string, frontmatter_recovery: bool} $parsed
     * @return array{settings: array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool}, parsed: array<string, mixed>, frontmatter: array<string, mixed>, source_hash: string, mapping: array<string, mixed>, polylang_available: bool, existing_post: ?WP_Post, frontmatter_recovery: bool}
     */
    private function prepare_import_context(array $uploaded_file, array $settings, array $parsed, MUI_Logger $logger, bool $frontmatter_recovery): array
    {
        $parsed['frontmatter'] = $this->apply_frontmatter_defaults(
            $parsed['frontmatter'],
            $parsed['markdown'],
            isset($uploaded_file['name']) ? (string) $uploaded_file['name'] : ''
        );
        $source_hash = hash('sha256', $parsed['normalized_source']);
        $frontmatter = $this->validator->validate($parsed['frontmatter'], $this->whitelist, $logger);
        $mapping = $this->build_mapping($frontmatter, $settings['status_mode'], $settings['date_mode'], $frontmatter_recovery);
        $this->assert_post_type_exists((string) $mapping['post']['post_type']);
        $polylang_available = $this->assert_polylang_configuration(
            (string) $mapping['post']['post_type'],
            (string) $frontmatter['lang'],
            $frontmatter['translations'],
            $logger
        );
        $existing_post = null;
        if (!$frontmatter_recovery) {
            $existing_post = $this->resolve_existing_post(
                (string) $mapping['post']['post_name'],
                (string) $mapping['post']['post_type'],
                (string) $frontmatter['lang'],
                isset($frontmatter['translations']) && is_array($frontmatter['translations']) ? $frontmatter['translations'] : array()
            );
        }

        return array(
            'settings' => $settings,
            'parsed' => $parsed,
            'frontmatter' => $frontmatter,
            'source_hash' => $source_hash,
            'mapping' => $mapping,
            'polylang_available' => $polylang_available,
            'existing_post' => $existing_post,
            'frontmatter_recovery' => $frontmatter_recovery,
        );
    }

    /**
     * @param array<string, mixed> $uploaded_file
     * @param array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool} $settings
     * @param array{frontmatter: array<string, mixed>, markdown: string, normalized_source: string, frontmatter_recovery: bool} $parsed
     * @return array{settings: array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool}, parsed: array<string, mixed>, frontmatter: array<string, mixed>, source_hash: string, mapping: array<string, mixed>, polylang_available: bool, existing_post: ?WP_Post, frontmatter_recovery: bool}
     */
    private function create_frontmatter_recovery_context(array $uploaded_file, array $settings, array $parsed, MUI_Logger $logger): array
    {
        $settings['allow_update'] = false;
        $parsed['frontmatter'] = array();
        $logger->warning(
            __('Invalid frontmatter was ignored. The Markdown body will be imported using the filename and first H1 while keeping the selected post status and date options.', 'markdown-upload-importer')
        );

        return $this->prepare_import_context($uploaded_file, $settings, $parsed, $logger, true);
    }

    /**
     * @param array<string, mixed> $frontmatter
     * @return array<string, mixed>
     */
    private function build_mapping(array $frontmatter, string $status_mode, string $date_mode, bool $frontmatter_recovery): array
    {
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

        return $this->mapper->map($frontmatter, $status_mode, $date_mode, $date_context_post);
    }

    private function assert_post_type_exists(string $post_type): void
    {
        if (post_type_exists($post_type)) {
            return;
        }

        throw new MUI_Frontmatter_Exception(
            /* translators: %s: requested WordPress post type slug. */
            sprintf(__('Post type `%s` does not exist.', 'markdown-upload-importer'), sanitize_key($post_type)),
            array('postType')
        );
    }

    /**
     * @param array{settings: array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool}, frontmatter: array<string, mixed>, mapping: array<string, mixed>, existing_post: ?WP_Post} $context
     * @return array<string, mixed>
     */
    private function build_initial_preview(array $context): array
    {
        $slug = (string) $context['mapping']['post']['post_name'];
        $post_type = (string) $context['mapping']['post']['post_type'];
        $language = (string) $context['frontmatter']['lang'];

        return $this->build_preview(
            $context['mapping'],
            array(),
            $context['existing_post'],
            $context['settings']['allow_update'],
            $language,
            $context['frontmatter']['translations'],
            $this->resolve_translation_targets(
                $slug,
                $post_type,
                $language,
                $context['frontmatter']['translations'],
                $context['existing_post']
            ),
            $this->build_lookup_debug($slug, $post_type, $language, $context['existing_post']),
            array(),
            array(),
            array(),
            $context['mapping']['meta'],
            $context['settings']['date_mode']
        );
    }

    private function has_same_source_hash(WP_Post $existing_post, string $source_hash): bool
    {
        $previous_hash = (string) get_post_meta($existing_post->ID, '_mui_markdown_source_hash', true);

        return $previous_hash !== '' && hash_equals($previous_hash, $source_hash);
    }

    /**
     * @param array<string, mixed> $uploaded_file
     * @param array{parsed: array<string, mixed>, frontmatter: array<string, mixed>, mapping: array<string, mixed>, existing_post: ?WP_Post, settings: array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool}, source_hash: string, polylang_available: bool, frontmatter_recovery: bool} $context
     * @return array{context: array{settings: array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool}, parsed: array<string, mixed>, frontmatter: array<string, mixed>, source_hash: string, mapping: array<string, mixed>, polylang_available: bool, existing_post: ?WP_Post, frontmatter_recovery: bool}, content_context: array{mapping: array<string, mixed>, resolved_terms: array<string, array<int, int>>, translation_targets: array<string, array{slug: string, post_id: int, status: string}>, converted_markdown: array<string, mixed>, source_context_path: string, featured_image_reference: string, media_context: array<string, bool>, should_refresh_from_attachment: bool}}
     */
    private function prepare_content_context_with_recovery(array $uploaded_file, array $context, MUI_Logger $logger): array
    {
        while (true) {
            try {
                return array(
                    'context' => $context,
                    'content_context' => $this->prepare_content_context($uploaded_file, $context, $logger),
                );
            } catch (RuntimeException $exception) {
                if (
                    !$context['settings']['recover_invalid_frontmatter']
                    || !($exception instanceof MUI_Frontmatter_Exception)
                    || !empty($context['parsed']['frontmatter_recovery'])
                ) {
                    throw $exception;
                }

                $recovered_parsed = $context['parsed'];
                $removed_fields = $this->remove_recoverable_frontmatter_fields(
                    $recovered_parsed['frontmatter'],
                    $exception->get_fields()
                );

                if (empty($removed_fields)) {
                    throw $exception;
                }

                $recovered_settings = $context['settings'];
                $requires_new_post = $this->removed_fields_require_new_post($removed_fields);
                if ($requires_new_post) {
                    $recovered_settings['allow_update'] = false;
                }
                $this->log_partial_frontmatter_recovery($logger, $removed_fields, $requires_new_post);

                $context = $this->prepare_import_context(
                    $uploaded_file,
                    $recovered_settings,
                    $recovered_parsed,
                    $logger,
                    $requires_new_post
                );
            }
        }
    }

    /**
     * @param array<string, mixed> $uploaded_file
     * @param array{parsed: array<string, mixed>, frontmatter: array<string, mixed>, mapping: array<string, mixed>, existing_post: ?WP_Post, settings: array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool}, source_hash: string, polylang_available: bool, frontmatter_recovery: bool} $context
     * @return array{mapping: array<string, mixed>, resolved_terms: array<string, array<int, int>>, translation_targets: array<string, array{slug: string, post_id: int, status: string}>, converted_markdown: array<string, mixed>, source_context_path: string, featured_image_reference: string, media_context: array<string, bool>, should_refresh_from_attachment: bool}
     */
    private function prepare_content_context(array $uploaded_file, array $context, MUI_Logger $logger): array
    {
        $mapping = $context['mapping'];
        $source_context_path = $this->media_resolver->guess_markdown_source_path($uploaded_file, $context['existing_post']);
        $featured_image_reference = $mapping['featured_image'];
        $media_context = $this->media_resolver->resolve_media_context(
            $context['parsed']['markdown'],
            $featured_image_reference
        );
        $converted_markdown = $this->media_resolver->resolve_markdown_image_references(
            $context['parsed']['markdown'],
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
        if ($source_context_path !== '' || !$media_context['featured_is_relative'] || $context['settings']['dry_run']) {
            $mapping['featured_image'] = $this->media_resolver->resolve_featured_image(
                $featured_image_reference,
                $source_context_path,
                $logger,
                $media_context['featured_is_relative']
            );
        }

        return array(
            'mapping' => $mapping,
            'resolved_terms' => $this->mapper->resolve_terms(
                $mapping['taxonomy_slugs'],
                $mapping['post']['post_type'],
                !$context['settings']['dry_run'],
                $logger
            ),
            'translation_targets' => $this->resolve_translation_targets(
                $mapping['post']['post_name'],
                $mapping['post']['post_type'],
                (string) $context['frontmatter']['lang'],
                $context['frontmatter']['translations'],
                $context['existing_post']
            ),
            'converted_markdown' => $converted_markdown,
            'source_context_path' => $source_context_path,
            'featured_image_reference' => $featured_image_reference,
            'media_context' => $media_context,
            'should_refresh_from_attachment' => $source_context_path === '' && ($media_context['has_relative_images'] || $media_context['featured_is_relative']),
        );
    }

    /**
     * @param array<string, mixed> $uploaded_file
     * @return array{attachment_id: int, created_attachment: bool, replaced_attachment_id: int, replaced_attachment_backup_path: string}
     */
    private function resolve_attachment_context(array $uploaded_file, ?WP_Post $existing_post, MUI_Logger $logger): array
    {
        if ($this->is_existing_attachment_payload($uploaded_file)) {
            return array(
                'attachment_id' => (int) $uploaded_file['attachment_id'],
                'created_attachment' => false,
                'replaced_attachment_id' => 0,
                'replaced_attachment_backup_path' => '',
            );
        }

        $reused_attachment = $this->maybe_replace_existing_attachment($uploaded_file, $existing_post);
        if (empty($reused_attachment['attachment_id'])) {
            $reused_attachment = $this->maybe_replace_same_named_attachment($uploaded_file);
        }
        if (!empty($reused_attachment['attachment_id'])) {
            $attachment_id = (int) $reused_attachment['attachment_id'];
            $logger->info(__('Existing Markdown attachment was updated in place.', 'markdown-upload-importer'));

            return array(
                'attachment_id' => $attachment_id,
                'created_attachment' => false,
                'replaced_attachment_id' => $attachment_id,
                'replaced_attachment_backup_path' => isset($reused_attachment['backup_path']) ? (string) $reused_attachment['backup_path'] : '',
            );
        }

        $matching_attachment_id = $this->find_matching_attachment($uploaded_file);
        if ($matching_attachment_id > 0) {
            $logger->info(__('Matching Markdown attachment was reused from the Media Library.', 'markdown-upload-importer'));

            return array(
                'attachment_id' => $matching_attachment_id,
                'created_attachment' => false,
                'replaced_attachment_id' => 0,
                'replaced_attachment_backup_path' => '',
            );
        }

        return array(
            'attachment_id' => $this->store_attachment($uploaded_file),
            'created_attachment' => true,
            'replaced_attachment_id' => 0,
            'replaced_attachment_backup_path' => '',
        );
    }

    /**
     * @param array{mapping: array<string, mixed>, resolved_terms: array<string, array<int, int>>, translation_targets: array<string, array{slug: string, post_id: int, status: string}>, converted_markdown: array<string, mixed>, source_context_path: string, featured_image_reference: string, media_context: array<string, bool>, should_refresh_from_attachment: bool} $content_context
     * @return array{mapping: array<string, mixed>, resolved_terms: array<string, array<int, int>>, translation_targets: array<string, array{slug: string, post_id: int, status: string}>, converted_markdown: array<string, mixed>, source_context_path: string, featured_image_reference: string, media_context: array<string, bool>, should_refresh_from_attachment: bool}
     */
    private function refresh_content_context_from_attachment(array $content_context, int $attachment_id, string $markdown, MUI_Logger $logger): array
    {
        $source_context_path = (string) get_attached_file($attachment_id);
        $converted_markdown = $this->media_resolver->resolve_markdown_image_references(
            $markdown,
            $source_context_path,
            $logger,
            $content_context['media_context']['has_relative_images']
        );
        $conversion = $this->converter->convert($converted_markdown['markdown']);
        foreach ($conversion['warnings'] as $warning) {
            $logger->warning($warning);
        }

        $content_context['source_context_path'] = $source_context_path;
        $content_context['converted_markdown'] = $converted_markdown;
        $content_context['mapping']['post']['post_content'] = $conversion['html'];
        $content_context['mapping']['featured_image'] = $this->media_resolver->resolve_featured_image(
            $content_context['featured_image_reference'],
            $source_context_path,
            $logger,
            $content_context['media_context']['featured_is_relative']
        );
        $content_context['should_refresh_from_attachment'] = false;

        return $content_context;
    }

    /**
     * @param array<string, mixed> $preview
     * @return array<string, mixed>
     */
    private function build_process_result(
        bool $success,
        string $action,
        bool $dry_run,
        int $post_id,
        int $attachment_id,
        array $preview,
        MUI_Logger $logger
    ): array {
        return array(
            'success' => $success,
            'action' => $action,
            'dry_run' => $dry_run,
            'post_id' => $post_id,
            'attachment_id' => $attachment_id,
            'preview' => $preview,
            'logs' => $logger->all(),
        );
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
        $posts = $this->collect_lookup_candidates($slug, $post_type);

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
     * @param array<string, string> $translations
     */
    private function resolve_existing_post(string $slug, string $post_type, string $language, array $translations): ?WP_Post
    {
        $existing_post = $this->find_existing_post($slug, $post_type, $language);
        if ($existing_post instanceof WP_Post) {
            return $existing_post;
        }

        return $this->find_existing_post_via_translation_set($slug, $post_type, $language, $translations);
    }

    /**
     * @param array<string, string> $translations
     */
    private function find_existing_post_via_translation_set(string $slug, string $post_type, string $language, array $translations): ?WP_Post
    {
        if (
            $language === ''
            || empty($translations)
            || !$this->should_use_polylang_for_post_type($post_type)
            || !function_exists('pll_get_post_translations')
        ) {
            return null;
        }

        foreach ($translations as $reference_language => $reference_slug) {
            $reference_language = sanitize_key((string) $reference_language);
            $reference_slug = (string) $reference_slug;

            if ($reference_language === '' || $reference_language === $language || $reference_slug === '') {
                continue;
            }

            $reference_post = $this->find_existing_post($reference_slug, $post_type, $reference_language);
            if (!$reference_post instanceof WP_Post) {
                continue;
            }

            $translation_map = pll_get_post_translations($reference_post->ID);
            if (!is_array($translation_map) || empty($translation_map[$language])) {
                continue;
            }

            $candidate_post = get_post((int) $translation_map[$language]);
            if (!$candidate_post instanceof WP_Post) {
                continue;
            }

            if ($candidate_post->post_type !== $post_type) {
                continue;
            }

            if ((string) $candidate_post->post_name !== $slug) {
                continue;
            }

            return $candidate_post;
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function build_lookup_debug(string $slug, string $post_type, string $language, ?WP_Post $existing_post): array
    {
        $uses_language_filter = $language !== '' && $this->should_use_polylang_for_post_type($post_type);
        $query_matches = $this->query_posts_by_slug($slug, $post_type);
        $query_match_ids = array_map(
            static fn (WP_Post $post): int => (int) $post->ID,
            $query_matches
        );
        $posts = $this->collect_lookup_candidates($slug, $post_type);
        $candidates = array();

        foreach ($posts as $post) {
            if (!$post instanceof WP_Post) {
                continue;
            }

            $candidate_language = '';
            if ($this->should_use_polylang_for_post_type($post_type) && function_exists('pll_get_post_language')) {
                $candidate_language = (string) pll_get_post_language($post->ID, 'slug');
            }

            $candidates[] = array(
                'post_id' => (int) $post->ID,
                'slug' => (string) $post->post_name,
                'title' => (string) $post->post_title,
                'status' => (string) $post->post_status,
                'lang' => $candidate_language,
                'returned_by_name_query' => in_array((int) $post->ID, $query_match_ids, true),
                'matches_lookup' => !$uses_language_filter || $candidate_language === $language,
            );
        }

        return array(
            'slug' => $slug,
            'post_type' => $post_type,
            'lang' => $language,
            'uses_language_filter' => $uses_language_filter,
            'matched_post_id' => $existing_post instanceof WP_Post ? (int) $existing_post->ID : 0,
            'matched_via' => $this->resolve_lookup_match_mode($slug, $post_type, $language, $existing_post),
            'candidates' => $candidates,
        );
    }

    private function resolve_lookup_match_mode(string $slug, string $post_type, string $language, ?WP_Post $existing_post): string
    {
        if (!$existing_post instanceof WP_Post) {
            return 'none';
        }

        foreach ($this->collect_lookup_candidates($slug, $post_type) as $candidate) {
            if ($candidate instanceof WP_Post && $candidate->ID === $existing_post->ID) {
                return 'direct';
            }
        }

        if ($language !== '' && $this->should_use_polylang_for_post_type($post_type)) {
            return 'translation_set';
        }

        return 'unknown';
    }

    /**
     * @return array<int, WP_Post>
     */
    private function collect_lookup_candidates(string $slug, string $post_type): array
    {
        $posts = $this->query_posts_by_slug($slug, $post_type);
        if (!empty($posts)) {
            return $posts;
        }

        return $this->scan_posts_by_post_type_for_slug($slug, $post_type);
    }

    /**
     * @return array<int, WP_Post>
     */
    private function query_posts_by_slug(string $slug, string $post_type): array
    {
        $posts = get_posts(
            array(
                'name' => $slug,
                'post_type' => $post_type,
                'post_status' => 'any',
                'posts_per_page' => -1,
                'lang' => '',
            )
        );

        return $this->filter_posts_by_exact_slug($posts, $slug, $post_type);
    }

    /**
     * @return array<int, WP_Post>
     */
    private function scan_posts_by_post_type_for_slug(string $slug, string $post_type): array
    {
        $posts = get_posts(
            array(
                'post_type' => $post_type,
                'post_status' => 'any',
                'posts_per_page' => -1,
                'lang' => '',
            )
        );

        return $this->filter_posts_by_exact_slug($posts, $slug, $post_type);
    }

    /**
     * @param array<int, mixed> $posts
     * @return array<int, WP_Post>
     */
    private function filter_posts_by_exact_slug(array $posts, string $slug, string $post_type): array
    {
        $matches = array();

        foreach ($posts as $post) {
            if (!$post instanceof WP_Post) {
                continue;
            }

            if ($post->post_type !== $post_type) {
                continue;
            }

            if ((string) $post->post_name !== $slug) {
                continue;
            }

            $matches[] = $post;
        }

        return $matches;
    }

    /**
     * @param array<string, mixed> $preview
     */
    private function append_lookup_debug_logs(MUI_Logger $logger, array $preview): void
    {
        $lookup_debug = isset($preview['lookup_debug']) && is_array($preview['lookup_debug'])
            ? $preview['lookup_debug']
            : array();

        if (empty($lookup_debug)) {
            return;
        }

        $logger->info(
            sprintf(
                'Update lookup debug: slug=%1$s, post_type=%2$s, lang=%3$s, language_filter=%4$s, matched_post_id=%5$d',
                sanitize_title((string) ($lookup_debug['slug'] ?? '')),
                sanitize_key((string) ($lookup_debug['post_type'] ?? '')),
                sanitize_key((string) ($lookup_debug['lang'] ?? '')),
                !empty($lookup_debug['uses_language_filter']) ? 'enabled' : 'disabled',
                isset($lookup_debug['matched_post_id']) ? (int) $lookup_debug['matched_post_id'] : 0
            )
        );

        $candidates = isset($lookup_debug['candidates']) && is_array($lookup_debug['candidates'])
            ? $lookup_debug['candidates']
            : array();

        if (empty($candidates)) {
            $logger->info('Update lookup candidates: none');
            return;
        }

        $candidate_summaries = array();
        foreach ($candidates as $candidate) {
            if (!is_array($candidate)) {
                continue;
            }

            $candidate_summaries[] = sprintf(
                '#%1$d slug=%2$s %3$s [%4$s] lang=%5$s name_query=%6$s match=%7$s',
                isset($candidate['post_id']) ? (int) $candidate['post_id'] : 0,
                sanitize_title((string) ($candidate['slug'] ?? '')),
                sanitize_text_field((string) ($candidate['title'] ?? '')),
                sanitize_key((string) ($candidate['status'] ?? '')),
                sanitize_key((string) ($candidate['lang'] ?? '')),
                !empty($candidate['returned_by_name_query']) ? 'yes' : 'no',
                !empty($candidate['matches_lookup']) ? 'yes' : 'no'
            );
        }

        if (empty($candidate_summaries)) {
            $logger->info('Update lookup candidates: none');
            return;
        }

        $logger->info('Update lookup candidates: ' . implode('; ', $candidate_summaries));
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

        return $this->replace_attachment_file($attachment_id, $uploaded_file);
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
        $post_id = $this->persist_post_record($mapping['post'], $existing_post);
        $this->persist_resolved_terms($post_id, $resolved_terms);
        $this->apply_featured_image_mapping($post_id, isset($mapping['featured_image']) && is_array($mapping['featured_image']) ? $mapping['featured_image'] : array());
        $this->persist_import_meta(
            $post_id,
            $attachment_id,
            $source_hash,
            isset($mapping['meta']) && is_array($mapping['meta']) ? $mapping['meta'] : array()
        );

        return $post_id;
    }

    /**
     * @param array<string, mixed> $post_data
     */
    private function persist_post_record(array $post_data, ?WP_Post $existing_post): int
    {
        if ($existing_post instanceof WP_Post) {
            $post_data['ID'] = (int) $existing_post->ID;
        }

        $post_id = wp_insert_post($post_data, true, false);
        if (is_wp_error($post_id)) {
            throw new RuntimeException(__('Failed to save the post.', 'markdown-upload-importer'));
        }

        return (int) $post_id;
    }

    /**
     * @param array<string, array<int, int>> $resolved_terms
     */
    private function persist_resolved_terms(int $post_id, array $resolved_terms): void
    {
        foreach ($resolved_terms as $taxonomy => $term_ids) {
            $result = wp_set_object_terms($post_id, $term_ids, $taxonomy, false);
            if (!is_wp_error($result)) {
                continue;
            }

            $safe_taxonomy = sanitize_key($taxonomy);
            throw new RuntimeException(
                /* translators: %s: taxonomy slug that failed to save. */
                sprintf(__('Failed to save taxonomy `%s`.', 'markdown-upload-importer'), $safe_taxonomy)
            );
        }
    }

    /**
     * @param array<string, mixed> $featured_image
     */
    private function apply_featured_image_mapping(int $post_id, array $featured_image): void
    {
        if (!empty($featured_image['attachment_id'])) {
            set_post_thumbnail($post_id, (int) $featured_image['attachment_id']);
            return;
        }

        if (
            isset($featured_image['mode'], $featured_image['external_url'])
            && $featured_image['mode'] === 'external'
        ) {
            $this->set_external_featured_image($post_id, (string) $featured_image['external_url']);
        }
    }

    /**
     * @param array<string, mixed> $meta
     */
    private function persist_import_meta(int $post_id, int $attachment_id, string $source_hash, array $meta): void
    {
        $this->meta_persister->persist($post_id, $meta);

        $imported_at = current_time('mysql', true);
        update_post_meta($post_id, '_mui_markdown_attachment_id', $attachment_id);
        update_post_meta($post_id, '_mui_markdown_source_hash', $source_hash);
        update_post_meta($post_id, '_mui_markdown_imported_at', $imported_at);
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
     * @param array<string, mixed> $lookup_debug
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
        array $lookup_debug,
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
            'lookup_debug' => $lookup_debug,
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
            throw new MUI_Frontmatter_Exception(
                /* translators: %s: WordPress post type slug. */
                sprintf(__('Polylang does not manage post type `%s`.', 'markdown-upload-importer'), sanitize_key($post_type)),
                array('lang', 'translations')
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
            throw new MUI_Frontmatter_Exception(
                /* translators: %s: Polylang language slug. */
                sprintf(__('Polylang language `%s` does not exist.', 'markdown-upload-importer'), sanitize_key($language)),
                array('lang', 'translations')
            );
        }

        foreach (array_keys($translations) as $translation_language) {
            if (!in_array($translation_language, $languages, true)) {
                /* translators: %s: Polylang language slug. */
                throw new MUI_Frontmatter_Exception(
                    /* translators: %s: Polylang language slug. */
                    sprintf(__('Polylang language `%s` does not exist.', 'markdown-upload-importer'), sanitize_key($translation_language)),
                    array('translations')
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

    /**
     * @param array<string, mixed> $frontmatter
     * @param array<int, string> $fields
     * @return array<int, string>
     */
    private function remove_recoverable_frontmatter_fields(array &$frontmatter, array $fields): array
    {
        $removed_fields = array();

        foreach ($fields as $field) {
            if (!is_string($field) || $field === '') {
                continue;
            }

            if ($field === 'lang') {
                if (array_key_exists('lang', $frontmatter)) {
                    unset($frontmatter['lang']);
                    $removed_fields[] = 'lang';
                }

                if (array_key_exists('translations', $frontmatter)) {
                    unset($frontmatter['translations']);
                    $removed_fields[] = 'translations';
                }

                continue;
            }

            if ($field === 'translations') {
                if (array_key_exists('translations', $frontmatter)) {
                    unset($frontmatter['translations']);
                    $removed_fields[] = 'translations';
                }

                continue;
            }

            if (str_starts_with($field, 'taxonomies.')) {
                $taxonomy = sanitize_key(substr($field, strlen('taxonomies.')));
                if (
                    $taxonomy !== ''
                    && isset($frontmatter['taxonomies'])
                    && is_array($frontmatter['taxonomies'])
                    && array_key_exists($taxonomy, $frontmatter['taxonomies'])
                ) {
                    unset($frontmatter['taxonomies'][$taxonomy]);
                    if ($frontmatter['taxonomies'] === array()) {
                        unset($frontmatter['taxonomies']);
                    }
                    $removed_fields[] = 'taxonomies.' . $taxonomy;
                }

                continue;
            }

            if (array_key_exists($field, $frontmatter)) {
                unset($frontmatter[$field]);
                $removed_fields[] = $field;
            }
        }

        return array_values(array_unique($removed_fields));
    }

    /**
     * @param array<int, string> $removed_fields
     */
    private function log_partial_frontmatter_recovery(MUI_Logger $logger, array $removed_fields, bool $updates_disabled): void
    {
        if (empty($removed_fields)) {
            return;
        }

        $formatted_fields = array_map(
            static function (string $field): string {
                return '`' . sanitize_text_field($field) . '`';
            },
            $removed_fields
        );

        if ($updates_disabled) {
            /* translators: %s: comma-separated frontmatter keys ignored during recovery. */
            $message = __('Invalid frontmatter fields were ignored: %s. Other valid frontmatter values will still be used. Existing post updates were disabled for this import.', 'markdown-upload-importer');
        } else {
            /* translators: %s: comma-separated frontmatter keys ignored during recovery. */
            $message = __('Invalid frontmatter fields were ignored: %s. Other valid frontmatter values will still be used.', 'markdown-upload-importer');
        }

        $logger->warning(
            sprintf(
                /* translators: %s: comma-separated frontmatter keys ignored during recovery. */
                $message,
                implode(', ', $formatted_fields)
            )
        );
    }

    /**
     * @param array<int, string> $removed_fields
     */
    private function removed_fields_require_new_post(array $removed_fields): bool
    {
        foreach ($removed_fields as $field) {
            if (in_array($field, array('slug', 'postType', 'lang'), true)) {
                return true;
            }
        }

        return false;
    }

}
// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
