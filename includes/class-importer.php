<?php

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/functions-markdown-attachment.php';

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This file builds exception and logger strings for server-side handling, not direct output.
final class Marklane_Importer
{
    private const DEFAULT_MAX_MARKDOWN_BYTES = 5 * 1024 * 1024;

    private Marklane_Frontmatter_Parser $parser;
    private Marklane_Markdown_Converter $converter;
    private Marklane_Validator $validator;
    private Marklane_Post_Mapper $mapper;
    private Marklane_Media_Resolver $media_resolver;
    private Marklane_Capability_Guard $capability_guard;

    /**
     * @var array<string, mixed>
     */
    private array $whitelist;
    /**
     * @var callable|null
     */
    private $extra_data_persister;

    /**
     * @param array<string, mixed> $whitelist
     */
    public function __construct(
        Marklane_Frontmatter_Parser $parser,
        Marklane_Markdown_Converter $converter,
        Marklane_Validator $validator,
        Marklane_Post_Mapper $mapper,
        array $whitelist,
        ?Marklane_Media_Resolver $media_resolver = null,
        $extra_data_persister = null,
        ?Marklane_Capability_Guard $capability_guard = null
    ) {
        $this->parser = $parser;
        $this->converter = $converter;
        $this->validator = $validator;
        $this->mapper = $mapper;
        $this->whitelist = $whitelist;
        $this->extra_data_persister = is_callable($extra_data_persister) ? $extra_data_persister : null;
        $this->capability_guard = $capability_guard ?? new Marklane_Capability_Guard();
        $this->media_resolver = $media_resolver ?? new Marklane_Media_Resolver($this->capability_guard);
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
        $input = Marklane_Markdown_Input::from_uploaded_file($uploaded_file);
        $logger = new Marklane_Logger();
        $settings = $this->normalize_process_options($options);
        $dry_run = $settings['dry_run'];
        $attachment_id = 0;
        $new_post_id = 0;
        $existing_post = null;
        $existing_post_state = null;
        $preview = array();
        $created_terms = array();

        try {
            $parsed = $this->parse_markdown_input($input, $settings);
            $context = $this->prepare_import_context_with_recovery($input, $settings, $parsed, $logger);
            $settings = $context['settings'];
            $dry_run = $settings['dry_run'];
            $existing_post = $context['existing_post'];
            $context = $this->prepare_taxonomy_context_with_recovery($input, $context, $logger);
            $settings = $context['settings'];
            $existing_post = $context['existing_post'];
            $this->capability_guard->assert_can_save_post($context['mapping']['post'], $existing_post);
            $initial_preview = $this->build_initial_preview($context);

            if ($existing_post instanceof WP_Post && !$settings['allow_update']) {
                $this->write_lookup_debug_log($initial_preview);
                if ($dry_run) {
                    $logger->warning(__('An existing post with the same slug was found. Allow updates to update it.', 'marklane'));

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

                throw new RuntimeException(__('An existing post with the same slug was found. Allow updates to update it.', 'marklane'));
            }

            $content_resolution = $this->prepare_content_context_with_recovery(
                $input,
                $context,
                $logger,
                static function (int $term_id, string $taxonomy) use (&$created_terms): void {
                    $created_terms[] = array(
                        'term_id' => $term_id,
                        'taxonomy' => $taxonomy,
                    );
                }
            );
            $context = $content_resolution['context'];
            $settings = $context['settings'];
            $existing_post = $context['existing_post'];
            $content_context = $content_resolution['content_context'];
            $import_fingerprint = $this->build_import_fingerprint(
                $context['source_hash'],
                $settings,
                $context['polylang_available'],
                $content_context['mapping']['extra_data'],
                $content_context['translation_targets']
            );
            $attachment_id = !empty($input->to_uploaded_file()['is_existing_attachment'])
                ? (int) ($input->to_uploaded_file()['attachment_id'] ?? 0)
                : 0;

            if ($attachment_id > 0 && $content_context['should_refresh_from_attachment']) {
                $content_context = $this->refresh_content_context_from_attachment(
                    $content_context,
                    $attachment_id,
                    $context['parsed']['markdown'],
                    $existing_post instanceof WP_Post ? $existing_post->post_content : '',
                    $logger,
                    $existing_post instanceof WP_Post ? Marklane_Link_Cards::get_saved_metadata((int) $existing_post->ID) : array()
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
                $content_context['resolved_images'],
                $content_context['mapping']['featured_image'],
                array(),
                $content_context['mapping']['extra_data'],
                $settings['date_mode']
            );
            $this->write_lookup_debug_log($preview);

            if ($context['polylang_available']) {
                foreach ($content_context['translation_targets'] as $language => $target) {
                    if ($target['status'] === 'missing') {
                        $logger->missing_translation($language, $target['slug']);
                    }
                }
            }

            if (
                $existing_post instanceof WP_Post
                && $settings['date_mode'] !== 'current'
                && $created_terms === array()
                && !$content_context['has_pending_terms']
                && !$content_context['should_refresh_from_attachment']
                && $this->matches_saved_post($existing_post, $content_context, $attachment_id, $context['polylang_available'])
            ) {
                $logger->info(__('Skipped saving because there were no changes.', 'marklane'));

                return $this->build_process_result(
                    true,
                    'no_change',
                    $dry_run,
                    (int) $existing_post->ID,
                    $attachment_id,
                    $preview,
                    $logger
                );
            }

            if ($existing_post instanceof WP_Post) {
                $existing_post_state = $this->capture_existing_post_state(
                    $existing_post,
                    $content_context['resolved_terms'],
                    $content_context['mapping']
                );
            }

            $is_update = $existing_post instanceof WP_Post;
            if ($dry_run) {
                $translation_map = $context['polylang_available']
                    ? $this->build_translation_map($existing_post instanceof WP_Post ? (int) $existing_post->ID : 0, $content_context['translation_targets'])
                    : array();
                $preview['translation_map'] = $translation_map;
                if (count($translation_map) > 1) {
                    $logger->translation_targets(array_keys($translation_map));
                }
                $logger->info(__('Planned action', 'marklane') . ': ' . ($is_update ? __('Update', 'marklane') : __('Create', 'marklane')));
                $new_post_id = $existing_post instanceof WP_Post ? (int) $existing_post->ID : 0;
                $attachment_id = 0;
            } else {
                $this->save_post(
                    $content_context['mapping'],
                    $content_context['resolved_terms'],
                    $attachment_id,
                    $context['source_hash'],
                    $import_fingerprint,
                    $existing_post,
                    $new_post_id
                );
                if ($context['polylang_available']) {
                    $this->sync_polylang_translations($new_post_id, $content_context['mapping']['post']['post_type'], (string) $context['frontmatter']['lang'], $content_context['translation_targets'], $logger);
                }

                $logger->success($is_update
                    ? __('Existing post updated.', 'marklane')
                    : __('New post created.', 'marklane'));
            }

            return $this->build_process_result(
                true,
                $is_update ? 'update' : 'create',
                $dry_run,
                $new_post_id,
                $attachment_id,
                $preview,
                $logger
            );
        } catch (Throwable $throwable) {
            if (!$dry_run && $existing_post instanceof WP_Post && is_array($existing_post_state)) {
                try {
                    $this->restore_existing_post_state((int) $existing_post->ID, $existing_post_state);
                } catch (Throwable $restore_exception) {
                    $logger->error(__('The import failed and the previous post state could not be fully restored.', 'marklane'));
                }
            }

            if ($new_post_id > 0 && !($existing_post instanceof WP_Post)) {
                $deleted_post = wp_delete_post($new_post_id, true);
                if (!$deleted_post) {
                    $logger->error(__('The import failed and the newly created post could not be deleted.', 'marklane'));
                }
            }

            $this->rollback_created_terms($created_terms, $logger);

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
     * @param array<int, array{term_id: int, taxonomy: string}> $created_terms
     */
    private function rollback_created_terms(array $created_terms, Marklane_Logger $logger): void
    {
        foreach (array_reverse($created_terms) as $created_term) {
            $term_id = (int) ($created_term['term_id'] ?? 0);
            $taxonomy = sanitize_key((string) ($created_term['taxonomy'] ?? ''));
            if ($term_id <= 0 || $taxonomy === '') {
                continue;
            }

            $term = get_term($term_id, $taxonomy);
            if (!$term || is_wp_error($term)) {
                continue;
            }

            $term_name = sanitize_text_field((string) $term->name);
            $term_count = isset($term->count) ? (int) $term->count : 0;
            if ($term_count > 0) {
                $logger->warning(
                    sprintf(
                        /* translators: 1: term name, 2: taxonomy slug. */
                        __('Created term `%1$s` in taxonomy `%2$s` was kept because it is now in use.', 'marklane'),
                        $term_name,
                        $taxonomy
                    )
                );
                continue;
            }

            $deleted = wp_delete_term($term_id, $taxonomy);
            if (is_wp_error($deleted) || $deleted === false) {
                $logger->error(
                    sprintf(
                        /* translators: 1: term name, 2: taxonomy slug. */
                        __('The import failed and term `%1$s` in taxonomy `%2$s` could not be rolled back.', 'marklane'),
                        $term_name,
                        $taxonomy
                    )
                );
                continue;
            }

            $logger->info(
                sprintf(
                    /* translators: 1: term name, 2: taxonomy slug. */
                    __('Rolled back term `%1$s` in taxonomy `%2$s`.', 'marklane'),
                    $term_name,
                    $taxonomy
                )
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
     * @param Marklane_Markdown_Input $input
     * @param array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool} $settings
     * @return array{frontmatter: array<string, mixed>, markdown: string, normalized_source: string, frontmatter_recovery: bool}
     */
    private function parse_markdown_input(Marklane_Markdown_Input $input, array $settings): array
    {
        $this->assert_uploaded_file($input->to_uploaded_file());

        return $this->parser->parse_file($input->get_local_path(), $settings['recover_invalid_frontmatter']);
    }

    /**
     * @param Marklane_Markdown_Input $input
     * @param array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool} $settings
     * @param array{frontmatter: array<string, mixed>, markdown: string, normalized_source: string, frontmatter_recovery: bool} $parsed
     * @return array{settings: array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool}, parsed: array<string, mixed>, frontmatter: array<string, mixed>, source_hash: string, mapping: array<string, mixed>, polylang_available: bool, existing_post: ?WP_Post, frontmatter_recovery: bool}
     */
    private function prepare_import_context_with_recovery(Marklane_Markdown_Input $input, array $settings, array $parsed, Marklane_Logger $logger): array
    {
        if (!empty($parsed['frontmatter_recovery'])) {
            return $this->create_frontmatter_recovery_context($input, $settings, $parsed, $logger);
        }

        if ($settings['recover_invalid_frontmatter']) {
            return $this->prepare_import_context_with_partial_recovery($input, $settings, $parsed, $logger);
        }

        return $this->prepare_import_context($input, $settings, $parsed, $logger, false);
    }

    /**
     * @param Marklane_Markdown_Input $input
     * @param array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool} $settings
     * @param array{frontmatter: array<string, mixed>, markdown: string, normalized_source: string, frontmatter_recovery: bool} $parsed
     * @return array{settings: array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool}, parsed: array<string, mixed>, frontmatter: array<string, mixed>, source_hash: string, mapping: array<string, mixed>, polylang_available: bool, existing_post: ?WP_Post, frontmatter_recovery: bool}
     */
    private function prepare_import_context_with_partial_recovery(Marklane_Markdown_Input $input, array $settings, array $parsed, Marklane_Logger $logger): array
    {
        $working_parsed = $parsed;
        $requires_new_post = false;

        while (true) {
            try {
                return $this->prepare_import_context($input, $settings, $working_parsed, $logger, $requires_new_post);
            } catch (Marklane_Frontmatter_Exception $exception) {
                $removed_fields = $this->remove_recoverable_frontmatter_fields(
                    $working_parsed['frontmatter'],
                    $exception->get_fields()
                );

                if (empty($removed_fields)) {
                    throw $exception;
                }

                $requires_new_post = true;
                if ($requires_new_post) {
                    $settings['allow_update'] = false;
                }
                $this->log_partial_frontmatter_recovery($logger, $removed_fields, $requires_new_post);
            }
        }
    }

    /**
     * @param Marklane_Markdown_Input $input
     * @param array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool} $settings
     * @param array{frontmatter: array<string, mixed>, markdown: string, normalized_source: string, frontmatter_recovery: bool} $parsed
     * @return array{settings: array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool}, parsed: array<string, mixed>, frontmatter: array<string, mixed>, source_hash: string, mapping: array<string, mixed>, polylang_available: bool, existing_post: ?WP_Post, frontmatter_recovery: bool}
     */
    private function prepare_import_context(Marklane_Markdown_Input $input, array $settings, array $parsed, Marklane_Logger $logger, bool $frontmatter_recovery): array
    {
        $parsed['frontmatter'] = $this->apply_frontmatter_defaults(
            $parsed['frontmatter'],
            $parsed['markdown'],
            $input->get_name()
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
     * @param Marklane_Markdown_Input $input
     * @param array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool} $settings
     * @param array{frontmatter: array<string, mixed>, markdown: string, normalized_source: string, frontmatter_recovery: bool} $parsed
     * @return array{settings: array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool}, parsed: array<string, mixed>, frontmatter: array<string, mixed>, source_hash: string, mapping: array<string, mixed>, polylang_available: bool, existing_post: ?WP_Post, frontmatter_recovery: bool}
     */
    private function create_frontmatter_recovery_context(Marklane_Markdown_Input $input, array $settings, array $parsed, Marklane_Logger $logger): array
    {
        $settings['allow_update'] = false;
        $parsed['frontmatter'] = array();
        $logger->warning(
            __('Invalid frontmatter was ignored. The Markdown body will be imported using the filename and first H1 while keeping the selected post status and date options.', 'marklane')
        );

        return $this->prepare_import_context($input, $settings, $parsed, $logger, true);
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

        throw new Marklane_Frontmatter_Exception(
            /* translators: %s: requested WordPress post type slug. */
            sprintf(__('Post type `%s` does not exist.', 'marklane'), sanitize_key($post_type)),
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
            $context['mapping']['extra_data'],
            $context['settings']['date_mode']
        );
    }

    /**
     * Validate taxonomy references before checking the import fingerprint.
     * This pass never creates terms or updates posts.
     *
     * @param Marklane_Markdown_Input $input
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function prepare_taxonomy_context_with_recovery(
        Marklane_Markdown_Input $input,
        array $context,
        Marklane_Logger $logger
    ): array {
        while (true) {
            try {
                $this->mapper->resolve_terms(
                    $context['mapping']['taxonomy_slugs'],
                    (string) $context['mapping']['post']['post_type'],
                    false,
                    $logger
                );

                return $context;
            } catch (Marklane_Frontmatter_Exception $exception) {
                if (
                    !$context['settings']['recover_invalid_frontmatter']
                    || !empty($context['parsed']['frontmatter_recovery'])
                ) {
                    throw $exception;
                }

                $parsed = $context['parsed'];
                $removed_fields = $this->remove_recoverable_frontmatter_fields(
                    $parsed['frontmatter'],
                    $exception->get_fields()
                );
                if ($removed_fields === array()) {
                    throw $exception;
                }

                $requires_new_post = true;
                $settings = $context['settings'];
                if ($requires_new_post) {
                    $settings['allow_update'] = false;
                }
                $this->log_partial_frontmatter_recovery($logger, $removed_fields, $requires_new_post);
                $context = $this->prepare_import_context(
                    $input,
                    $settings,
                    $parsed,
                    $logger,
                    $requires_new_post
                );
            }
        }
    }

    /**
     * Compare only fields written by this import. Unknown or externally managed
     * save behavior must not cause an update to be skipped.
     *
     * @param array<string, mixed> $content_context
     */
    private function matches_saved_post(WP_Post $post, array $content_context, int $attachment_id, bool $polylang_available): bool
    {
        $mapping = $content_context['mapping'];
        $post_id = (int) $post->ID;

        foreach ($mapping['post'] as $field => $value) {
            if (!property_exists($post, $field) || (string) $post->{$field} !== (string) $value) {
                return false;
            }
        }

        if (Marklane_Link_Cards::get_saved_metadata($post_id) !== $mapping['link_cards']) {
            return false;
        }

        if ((int) get_post_meta($post_id, '_marklane_markdown_attachment_id', true) !== $attachment_id) {
            return false;
        }

        foreach ($content_context['resolved_terms'] as $taxonomy => $expected) {
            $actual = wp_get_object_terms($post_id, $taxonomy, array('fields' => 'ids'));
            if (is_wp_error($actual) || !is_array($actual)) {
                return false;
            }
            $actual = array_map('intval', $actual);
            sort($actual);
            sort($expected);
            if ($actual !== $expected) {
                return false;
            }
        }

        $image = $mapping['featured_image'];
        if (!empty($image['attachment_id'])) {
            if ((int) get_post_meta($post_id, '_thumbnail_id', true) !== (int) $image['attachment_id']) {
                return false;
            }
            $keys = apply_filters('marklane_fifu_meta_keys', array('fifu_image_url'), $post_id);
            if (!is_array($keys)) {
                return false;
            }
            foreach ($keys as $key) {
                if (is_string($key) && $key !== '' && metadata_exists('post', $post_id, $key)) {
                    return false;
                }
            }
        } elseif (!empty($image)) {
            // FIFU may write additional metadata outside Marklane's control.
            return false;
        }

        $extra = $mapping['extra_data'];
        if ($extra !== array() && $this->extra_data_persister !== null
            && !Marklane_Meta_Persister::matches_callback($this->extra_data_persister, $post_id, $extra)
        ) {
            return false;
        }

        if ($polylang_available && $this->should_use_polylang_for_post_type($post->post_type)) {
            $targets = $content_context['translation_targets'];
            if ($targets !== array()) {
                if (!function_exists('pll_get_post_translations')) {
                    return false;
                }
                foreach ($targets as $language => $target) {
                    if ($target['status'] === 'matched_current' && pll_get_post_language($post_id) !== $language) {
                        return false;
                    }
                    if ($target['post_id'] <= 0) {
                        return false;
                    }
                }
                $expected = $this->build_translation_map($post_id, $targets);
                if (count($expected) > 1) {
                    ksort($expected);
                    foreach ($expected as $linked_id) {
                        $actual = array_map('intval', pll_get_post_translations($linked_id));
                        ksort($actual);
                        if ($actual !== $expected) {
                            return false;
                        }
                    }
                }
            }
        }

        return true;
    }

    /**
     * @param array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool} $settings
     * @param array<string, array{slug: string, post_id: int, status: string}> $translation_targets
     */
    private function build_import_fingerprint(
        string $source_hash,
        array $settings,
        bool $polylang_available,
        array $extra_data,
        array $translation_targets
    ): string {
        $translation_sync_targets = array();
        foreach ($translation_targets as $language => $target) {
            $status = isset($target['status']) ? (string) $target['status'] : '';
            if (in_array($status, array('matched_current', 'current_pending'), true)) {
                continue;
            }

            $translation_sync_targets[(string) $language] = array(
                'slug' => isset($target['slug']) ? (string) $target['slug'] : '',
                'post_id' => isset($target['post_id']) ? (int) $target['post_id'] : 0,
                'status' => $status,
            );
        }
        ksort($translation_sync_targets);

        $fingerprint_context = array(
            'source_hash' => $source_hash,
            'extra_data' => $extra_data,
            'status_mode' => $settings['status_mode'],
            'date_mode' => $settings['date_mode'],
            'recover_invalid_frontmatter' => $settings['recover_invalid_frontmatter'],
            'extended_markdown' => class_exists(Marklane_Extended_Markdown_Integration::class)
                && Marklane_Extended_Markdown_Integration::is_enabled(),
            'link_cards' => Marklane_Link_Cards::is_enabled(),
            'math' => class_exists(Marklane_Math_Integration::class)
                && Marklane_Math_Integration::is_enabled(),
            'polylang_available' => $polylang_available,
            'translation_targets' => $translation_sync_targets,
            'fingerprint_version' => 2,
        );
        $filtered_context = apply_filters('marklane_import_fingerprint_context', $fingerprint_context, $settings);
        if (is_array($filtered_context)) {
            $fingerprint_context = $filtered_context;
        }
        ksort($fingerprint_context);
        $encoded_context = wp_json_encode(
            $fingerprint_context,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
        if (!is_string($encoded_context)) {
            throw new RuntimeException(__('Failed to build the import fingerprint.', 'marklane'));
        }

        return hash('sha256', $encoded_context);
    }

    /**
     * @param Marklane_Markdown_Input $input
     * @param array{parsed: array<string, mixed>, frontmatter: array<string, mixed>, mapping: array<string, mixed>, existing_post: ?WP_Post, settings: array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool}, source_hash: string, polylang_available: bool, frontmatter_recovery: bool} $context
     * @return array{context: array{settings: array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool}, parsed: array<string, mixed>, frontmatter: array<string, mixed>, source_hash: string, mapping: array<string, mixed>, polylang_available: bool, existing_post: ?WP_Post, frontmatter_recovery: bool}, content_context: array{mapping: array<string, mixed>, resolved_terms: array<string, array<int, int>>, has_pending_terms: bool, translation_targets: array<string, array{slug: string, post_id: int, status: string}>, resolved_images: array<int, array<string, scalar>>, source_context_path: string, featured_image_reference: string, featured_is_relative: bool, should_refresh_from_attachment: bool}}
     */
    private function prepare_content_context_with_recovery(
        Marklane_Markdown_Input $input,
        array $context,
        Marklane_Logger $logger,
        callable $on_term_created
    ): array {
        while (true) {
            try {
                return array(
                    'context' => $context,
                    'content_context' => $this->prepare_content_context(
                        $input,
                        $context,
                        $logger,
                        $on_term_created
                    ),
                );
            } catch (RuntimeException $exception) {
                if (
                    !$context['settings']['recover_invalid_frontmatter']
                    || !($exception instanceof Marklane_Frontmatter_Exception)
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
                $requires_new_post = true;
                if ($requires_new_post) {
                    $recovered_settings['allow_update'] = false;
                }
                $this->log_partial_frontmatter_recovery($logger, $removed_fields, $requires_new_post);

                $context = $this->prepare_import_context(
                    $input,
                    $recovered_settings,
                    $recovered_parsed,
                    $logger,
                    $requires_new_post
                );
            }
        }
    }

    /**
     * @param Marklane_Markdown_Input $input
     * @param array{parsed: array<string, mixed>, frontmatter: array<string, mixed>, mapping: array<string, mixed>, existing_post: ?WP_Post, settings: array{dry_run: bool, allow_update: bool, status_mode: string, date_mode: string, recover_invalid_frontmatter: bool}, source_hash: string, polylang_available: bool, frontmatter_recovery: bool} $context
     * @return array{mapping: array<string, mixed>, resolved_terms: array<string, array<int, int>>, has_pending_terms: bool, translation_targets: array<string, array{slug: string, post_id: int, status: string}>, resolved_images: array<int, array<string, scalar>>, source_context_path: string, featured_image_reference: string, featured_is_relative: bool, should_refresh_from_attachment: bool}
     */
    private function prepare_content_context(
        Marklane_Markdown_Input $input,
        array $context,
        Marklane_Logger $logger,
        callable $on_term_created
    ): array {
        $mapping = $context['mapping'];
        $this->capability_guard->assert_can_save_post($mapping['post'], $context['existing_post']);
        $source_context_path = $this->media_resolver->guess_markdown_source_path($input->to_uploaded_file(), $context['existing_post']);
        $featured_image_reference = $mapping['featured_image'];
        $featured_is_relative = Marklane_Media_Resolver::is_relative_media_reference($featured_image_reference);
        $existing_post = $context['existing_post'];
        $conversion = $this->converter->convert(
            $context['parsed']['markdown'],
            $existing_post instanceof WP_Post ? $existing_post->post_content : '',
            fn (string $reference): array => $this->media_resolver->resolve_inline_image($reference, $source_context_path, $logger),
            $existing_post instanceof WP_Post ? Marklane_Link_Cards::get_saved_metadata((int) $existing_post->ID) : array()
        );
        foreach ($conversion['warnings'] as $warning) {
            $logger->warning($warning);
        }

        $mapping['post']['post_content'] = $conversion['html'];
        $mapping['link_cards'] = $conversion['link_cards'];
        $mapping['featured_image'] = array();
        if ($source_context_path !== '' || !$featured_is_relative || $context['settings']['dry_run']) {
            $mapping['featured_image'] = $this->media_resolver->resolve_featured_image(
                $featured_image_reference,
                $source_context_path,
                $logger,
                $featured_is_relative
            );
        }

        $has_pending_terms = false;
        $resolved_terms = $this->mapper->resolve_terms(
                $mapping['taxonomy_slugs'],
                $mapping['post']['post_type'],
                !$context['settings']['dry_run'],
                $logger,
                $on_term_created,
                static function () use (&$has_pending_terms): void {
                    $has_pending_terms = true;
                }
            );

        return array(
            'mapping' => $mapping,
            'resolved_terms' => $resolved_terms,
            'has_pending_terms' => $has_pending_terms,
            'translation_targets' => $this->resolve_translation_targets(
                $mapping['post']['post_name'],
                $mapping['post']['post_type'],
                (string) $context['frontmatter']['lang'],
                $context['frontmatter']['translations'],
                $context['existing_post']
            ),
            'resolved_images' => $conversion['resolved_images'],
            'source_context_path' => $source_context_path,
            'featured_image_reference' => $featured_image_reference,
            'featured_is_relative' => $featured_is_relative,
            'should_refresh_from_attachment' => $source_context_path === '' && (!empty($conversion['resolved_images']) || $featured_is_relative),
        );
    }


    /**
     * @param array{mapping: array<string, mixed>, resolved_terms: array<string, array<int, int>>, has_pending_terms: bool, translation_targets: array<string, array{slug: string, post_id: int, status: string}>, resolved_images: array<int, array<string, scalar>>, source_context_path: string, featured_image_reference: string, featured_is_relative: bool, should_refresh_from_attachment: bool} $content_context
     * @return array{mapping: array<string, mixed>, resolved_terms: array<string, array<int, int>>, has_pending_terms: bool, translation_targets: array<string, array{slug: string, post_id: int, status: string}>, resolved_images: array<int, array<string, scalar>>, source_context_path: string, featured_image_reference: string, featured_is_relative: bool, should_refresh_from_attachment: bool}
     */
    private function refresh_content_context_from_attachment(array $content_context, int $attachment_id, string $markdown, string $saved_html, Marklane_Logger $logger, array $saved_link_cards): array
    {
        $source_context_path = (string) get_attached_file($attachment_id);
        $conversion = $this->converter->convert(
            $markdown,
            $saved_html,
            fn (string $reference): array => $this->media_resolver->resolve_inline_image($reference, $source_context_path, $logger),
            $saved_link_cards
        );
        foreach ($conversion['warnings'] as $warning) {
            $logger->warning($warning);
        }

        $content_context['source_context_path'] = $source_context_path;
        $content_context['resolved_images'] = $conversion['resolved_images'];
        $content_context['mapping']['post']['post_content'] = $conversion['html'];
        $content_context['mapping']['link_cards'] = $conversion['link_cards'];
        $content_context['mapping']['featured_image'] = $this->media_resolver->resolve_featured_image(
            $content_context['featured_image_reference'],
            $source_context_path,
            $logger,
            $content_context['featured_is_relative']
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
        Marklane_Logger $logger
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
            throw new RuntimeException(__('Select a Markdown file.', 'marklane'));
        }

        $error_code = isset($uploaded_file['error']) ? (int) $uploaded_file['error'] : UPLOAD_ERR_OK;
        if ($error_code !== UPLOAD_ERR_OK) {
            /* translators: %d: PHP upload error code. */
            throw new RuntimeException(
                /* translators: %d: PHP upload error code. */
                sprintf(__('File upload failed. Error code: %d', 'marklane'), absint($error_code))
            );
        }

        if (strtolower((string) pathinfo((string) $uploaded_file['name'], PATHINFO_EXTENSION)) !== 'md') {
            throw new RuntimeException(__('Only `.md` files can be uploaded.', 'marklane'));
        }

        $max_markdown_bytes = max(
            1,
            (int) apply_filters('marklane_max_markdown_bytes', self::DEFAULT_MAX_MARKDOWN_BYTES)
        );
        $tmp_name = (string) $uploaded_file['tmp_name'];
        $file_size = is_file($tmp_name) ? filesize($tmp_name) : false;
        if (is_int($file_size) && $file_size > $max_markdown_bytes) {
            throw new RuntimeException(__('The Markdown file exceeds the configured size limit.', 'marklane'));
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
        if ($fallback_title === '') {
            $fallback_title = trim(wp_strip_all_tags((string) $filename_base));
        }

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
                throw new RuntimeException(__('Multiple posts share the same `slug + post_type`, so the update target cannot be determined.', 'marklane'));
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
            throw new RuntimeException(__('Multiple posts share the same `slug + post_type`, so the update target cannot be determined.', 'marklane'));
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

        return $this->query_posts_by_exact_slug_fallback($slug, $post_type);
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
                'posts_per_page' => 2,
                'lang' => '',
            )
        );

        return $this->filter_posts_by_exact_slug($posts, $slug, $post_type);
    }

    /**
     * @return array<int, WP_Post>
     */
    private function query_posts_by_exact_slug_fallback(string $slug, string $post_type): array
    {
        $posts = get_posts(
            array(
                'post_name__in' => array($slug),
                'post_type' => $post_type,
                'post_status' => 'any',
                'posts_per_page' => 2,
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
    private function write_lookup_debug_log(array $preview): void
    {
        if (
            !defined('WP_DEBUG')
            || !WP_DEBUG
            || !apply_filters('marklane_debug_logging', false)
        ) {
            return;
        }

        $lookup_debug = isset($preview['lookup_debug']) && is_array($preview['lookup_debug'])
            ? $preview['lookup_debug']
            : array();

        if (empty($lookup_debug)) {
            return;
        }

        $candidates = isset($lookup_debug['candidates']) && is_array($lookup_debug['candidates'])
            ? $lookup_debug['candidates']
            : array();
        $candidate_summaries = array();

        foreach ($candidates as $candidate) {
            if (!is_array($candidate)) {
                continue;
            }

            $candidate_summaries[] = sprintf(
                '#%1$d slug=%2$s [%3$s] lang=%4$s name_query=%5$s match=%6$s',
                isset($candidate['post_id']) ? (int) $candidate['post_id'] : 0,
                sanitize_title((string) ($candidate['slug'] ?? '')),
                sanitize_key((string) ($candidate['status'] ?? '')),
                sanitize_key((string) ($candidate['lang'] ?? '')),
                !empty($candidate['returned_by_name_query']) ? 'yes' : 'no',
                !empty($candidate['matches_lookup']) ? 'yes' : 'no'
            );
        }

        $message = sprintf(
            '[Marklane] Update lookup: slug=%1$s, post_type=%2$s, lang=%3$s, language_filter=%4$s, matched_post_id=%5$d, candidates=%6$s',
            sanitize_title((string) ($lookup_debug['slug'] ?? '')),
            sanitize_key((string) ($lookup_debug['post_type'] ?? '')),
            sanitize_key((string) ($lookup_debug['lang'] ?? '')),
            !empty($lookup_debug['uses_language_filter']) ? 'enabled' : 'disabled',
            isset($lookup_debug['matched_post_id']) ? (int) $lookup_debug['matched_post_id'] : 0,
            empty($candidate_summaries) ? 'none' : implode('; ', $candidate_summaries)
        );

        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Explicit developer opt-in under WP_DEBUG.
        error_log($message);
    }

    /**
     * @param array<string, mixed> $uploaded_file
     */
    private function is_existing_attachment_payload(array $uploaded_file): bool
    {
        return !empty($uploaded_file['is_existing_attachment']) && !empty($uploaded_file['attachment_id']);
    }


    /**
     * @param array<string, mixed> $mapping
     * @param array<string, array<int, int>> $resolved_terms
     */
    private function save_post(
        array $mapping,
        array $resolved_terms,
        int $attachment_id,
        string $source_hash,
        string $import_fingerprint,
        ?WP_Post $existing_post,
        int &$post_id
    ): void {
        $post_id = $this->persist_post_record($mapping['post'], $existing_post);
        $this->persist_resolved_terms($post_id, $resolved_terms);
        $this->apply_featured_image_mapping($post_id, isset($mapping['featured_image']) && is_array($mapping['featured_image']) ? $mapping['featured_image'] : array());
        $this->sync_link_card_metadata($post_id, $mapping['link_cards']);
        $this->handle_post_import_actions(
            $post_id,
            $attachment_id,
            $source_hash,
            $import_fingerprint,
            isset($mapping['extra_data']) && is_array($mapping['extra_data']) ? $mapping['extra_data'] : array()
        );
    }

    /**
     * @param array<string, array<int, int>> $resolved_terms
     * @param array<string, mixed>           $mapping
     * @return array{post: array<string, mixed>, terms: array<string, array<int, int>>, meta: array<string, array{exists: bool, value: mixed}>, translations: array<int, array<string, int>>}
     */
    private function capture_existing_post_state(WP_Post $existing_post, array $resolved_terms, array $mapping): array
    {
        $post_data = array('ID' => (int) $existing_post->ID);
        foreach (array('post_name', 'post_type', 'post_title', 'post_status', 'post_content', 'post_excerpt', 'post_date', 'post_date_gmt') as $field) {
            if (property_exists($existing_post, $field)) {
                $post_data[$field] = $existing_post->{$field};
            }
        }

        $terms = array();
        foreach (array_keys($resolved_terms) as $taxonomy) {
            $existing_terms = wp_get_object_terms(
                (int) $existing_post->ID,
                (string) $taxonomy,
                array('fields' => 'ids')
            );
            $terms[(string) $taxonomy] = is_wp_error($existing_terms)
                ? array()
                : array_map('intval', (array) $existing_terms);
        }

        $meta_keys = array(
            '_thumbnail_id',
            Marklane_Link_Cards::META_KEY,
            '_marklane_markdown_attachment_id',
            '_marklane_markdown_source_hash',
            '_marklane_markdown_import_fingerprint',
            '_marklane_markdown_imported_at',
        );
        $fifu_meta_keys = apply_filters('marklane_fifu_meta_keys', array('fifu_image_url'), (int) $existing_post->ID);
        if (is_array($fifu_meta_keys)) {
            foreach ($fifu_meta_keys as $meta_key) {
                if (is_string($meta_key) && $meta_key !== '') {
                    $meta_keys[] = $meta_key;
                }
            }
        }

        $extra_meta = isset($mapping['extra_data']['meta']) && is_array($mapping['extra_data']['meta'])
            ? $mapping['extra_data']['meta']
            : array();
        foreach (array_keys($extra_meta) as $meta_key) {
            $meta_keys[] = sanitize_key((string) $meta_key);
        }

        $meta = array();
        foreach (array_values(array_unique($meta_keys)) as $meta_key) {
            if ($meta_key === '') {
                continue;
            }

            $value = get_post_meta((int) $existing_post->ID, $meta_key, true);
            if ($this->has_unsupported_meta_object($value)) {
                throw new RuntimeException(__('Cannot safely update a post with unsupported object metadata.', 'marklane'));
            }

            try {
                // Ensure rollback conversion works before changing the existing post.
                $restore_value = $this->slash_meta_value($value);
            } catch (Throwable $exception) {
                throw new RuntimeException(__('Cannot safely restore existing post metadata.', 'marklane'), 0, $exception);
            }

            $meta[$meta_key] = array(
                'exists' => metadata_exists('post', (int) $existing_post->ID, $meta_key),
                'value' => $value,
                'restore_value' => $restore_value,
            );
        }

        $translations = array();
        if (function_exists('pll_get_post_translations')) {
            $translation_ids = array((int) $existing_post->ID);
            $initial_translations = pll_get_post_translations((int) $existing_post->ID);
            if (is_array($initial_translations)) {
                $translation_ids = array_merge($translation_ids, array_map('intval', array_values($initial_translations)));
            }

            foreach (array_values(array_unique($translation_ids)) as $translation_id) {
                $translation_map = pll_get_post_translations($translation_id);
                if (is_array($translation_map)) {
                    $translations[$translation_id] = array_map('intval', $translation_map);
                }
            }
        }

        return array(
            'post' => $post_data,
            'terms' => $terms,
            'meta' => $meta,
            'translations' => $translations,
        );
    }

    /**
     * Existing object metadata is outside Marklane's supported import values.
     * Reject it before changing the post instead of attempting to reconstruct
     * arbitrary PHP object graphs.
     *
     * @param mixed $value
     */
    private function has_unsupported_meta_object($value, int $depth = 0): bool
    {
        if ($depth >= 32 || is_object($value)) {
            return true;
        }

        if (is_array($value)) {
            foreach ($value as $key => $item) {
                // Conversion cannot preserve PHP references between array entries.
                if (ReflectionReference::fromArrayElement($value, $key) !== null
                    || $this->has_unsupported_meta_object($item, $depth + 1)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param array{post: array<string, mixed>, terms: array<string, array<int, int>>, meta: array<string, array{exists: bool, value: mixed}>, translations: array<int, array<string, int>>} $state
     */
    private function restore_existing_post_state(int $post_id, array $state): void
    {
        $post_result = wp_update_post(wp_slash($state['post']), true, false);
        if (is_wp_error($post_result)) {
            throw new RuntimeException(__('Failed to restore the previous post record.', 'marklane'));
        }

        foreach ($state['terms'] as $taxonomy => $term_ids) {
            $terms_result = wp_set_object_terms($post_id, $term_ids, $taxonomy, false);
            if (is_wp_error($terms_result)) {
                throw new RuntimeException(__('Failed to restore the previous post terms.', 'marklane'));
            }
        }

        $restored_meta = array();
        foreach ($state['meta'] as $meta_key => $meta_state) {
            if ($meta_state['exists']) {
                $restored_meta[$meta_key] = array_key_exists('restore_value', $meta_state)
                    ? $meta_state['restore_value']
                    : $this->slash_meta_value($meta_state['value']);
            }
        }

        foreach ($state['meta'] as $meta_key => $meta_state) {
            delete_post_meta($post_id, $meta_key);
            if ($meta_state['exists']) {
                update_post_meta($post_id, $meta_key, $restored_meta[$meta_key]);
            }
        }

        if (function_exists('pll_save_post_translations')) {
            foreach ($state['translations'] as $translation_map) {
                if ($translation_map !== array()) {
                    pll_save_post_translations($translation_map);
                }
            }
        }
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    private function slash_meta_value($value, int $depth = 0)
    {
        if ($depth >= 32 || is_object($value)) {
            throw new RuntimeException(__('Cannot safely restore unsupported metadata.', 'marklane'));
        }

        if (is_array($value)) {
            return array_map(
                fn ($item) => $this->slash_meta_value($item, $depth + 1),
                $value
            );
        }

        return is_string($value) ? wp_slash($value) : $value;
    }

    /**
     * @param array<string, mixed> $post_data
     */
    private function persist_post_record(array $post_data, ?WP_Post $existing_post): int
    {
        if ($existing_post instanceof WP_Post) {
            $post_data['ID'] = (int) $existing_post->ID;
        }

        $post_id = wp_insert_post(wp_slash($post_data), true, false);
        if (is_wp_error($post_id)) {
            throw new RuntimeException(__('Failed to save the post.', 'marklane'));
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
                sprintf(__('Failed to save taxonomy `%s`.', 'marklane'), $safe_taxonomy)
            );
        }
    }

    /**
     * @param array<string, mixed> $featured_image
     */
    private function apply_featured_image_mapping(int $post_id, array $featured_image): void
    {
        if (!empty($featured_image['attachment_id'])) {
            $this->clear_external_featured_image_meta($post_id);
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
     * @param array<string, mixed> $extra_data
     */
    private function handle_post_import_actions(
        int $post_id,
        int $attachment_id,
        string $source_hash,
        string $import_fingerprint,
        array $extra_data
    ): void {
        if ($this->extra_data_persister !== null && !empty($extra_data)) {
            call_user_func($this->extra_data_persister, $post_id, $extra_data, $attachment_id);
        }

        $imported_at = current_time('mysql', true);
        $this->sync_source_attachment_meta($post_id, $attachment_id);
        update_post_meta($post_id, '_marklane_markdown_source_hash', $source_hash);
        update_post_meta($post_id, '_marklane_markdown_import_fingerprint', $import_fingerprint);
        update_post_meta($post_id, '_marklane_markdown_imported_at', $imported_at);
    }

    /**
     * @param array<string, array{title: string, description: string, image: string}> $cards
     */
    private function sync_link_card_metadata(int $post_id, array $cards): void
    {
        if ($cards === array()) {
            if (metadata_exists('post', $post_id, Marklane_Link_Cards::META_KEY)) {
                delete_post_meta($post_id, Marklane_Link_Cards::META_KEY);
            }
        } elseif (Marklane_Link_Cards::get_saved_metadata($post_id) !== $cards) {
            update_post_meta($post_id, Marklane_Link_Cards::META_KEY, wp_slash($cards));
        }

        if (Marklane_Link_Cards::get_saved_metadata($post_id) !== $cards) {
            throw new RuntimeException(__('Failed to save link card metadata.', 'marklane'));
        }
    }

    private function sync_source_attachment_meta(int $post_id, int $attachment_id): void
    {
        if ($attachment_id > 0) {
            update_post_meta($post_id, '_marklane_markdown_attachment_id', $attachment_id);
        } else {
            delete_post_meta($post_id, '_marklane_markdown_attachment_id');
        }
    }

    private function set_external_featured_image(int $post_id, string $image_url): void
    {
        if ($image_url === '' || !function_exists('fifu_dev_set_image')) {
            throw new RuntimeException(__('Failed to set the external featured image via FIFU.', 'marklane'));
        }

        delete_post_meta($post_id, '_thumbnail_id');

        fifu_dev_set_image($post_id, $image_url);
    }

    private function clear_external_featured_image_meta(int $post_id): void
    {
        $meta_keys = apply_filters('marklane_fifu_meta_keys', array('fifu_image_url'), $post_id);
        if (!is_array($meta_keys)) {
            return;
        }

        foreach ($meta_keys as $meta_key) {
            if (!is_string($meta_key) || $meta_key === '') {
                continue;
            }

            delete_post_meta($post_id, $meta_key);
        }
    }

    /**
     * @param array<string, mixed> $mapping
     * @param array<string, array<int, int>> $resolved_terms
     * @param array<string, string> $translations
     * @param array<string, array{slug: string, post_id: int, status: string}> $translation_targets
     * @param array<string, mixed> $lookup_debug
     * @param array<int, array<string, scalar>> $resolved_images
     * @param array<string, scalar> $featured_image
     * @param array<string, mixed> $extra_data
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
        array $extra_data,
        string $date_mode
    ): array {
        return array(
            'mode' => $existing_post instanceof WP_Post ? 'update' : 'create',
            'mode_label' => $existing_post instanceof WP_Post
                ? __('Update', 'marklane')
                : __('Create', 'marklane'),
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
            'extra_data' => $extra_data,
        );
    }

    /**
     * @param array<string, string> $translations
     */
    private function assert_polylang_configuration(string $post_type, string $language, array $translations, Marklane_Logger $logger): bool
    {
        if ($language === '' && empty($translations)) {
            return false;
        }

        if (!$this->is_polylang_available()) {
            $logger->warning(__('Polylang is not active. `lang` and `translations` were ignored.', 'marklane'));

            return false;
        }

        if (function_exists('pll_is_translated_post_type') && !pll_is_translated_post_type($post_type)) {
            /* translators: %s: WordPress post type slug. */
            throw new Marklane_Frontmatter_Exception(
                /* translators: %s: WordPress post type slug. */
                sprintf(__('Polylang does not manage post type `%s`.', 'marklane'), sanitize_key($post_type)),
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
            throw new Marklane_Frontmatter_Exception(
                /* translators: %s: Polylang language slug. */
                sprintf(__('Polylang language `%s` does not exist.', 'marklane'), sanitize_key($language)),
                array('lang', 'translations')
            );
        }

        foreach (array_keys($translations) as $translation_language) {
            if (!in_array($translation_language, $languages, true)) {
                /* translators: %s: Polylang language slug. */
                throw new Marklane_Frontmatter_Exception(
                    /* translators: %s: Polylang language slug. */
                    sprintf(__('Polylang language `%s` does not exist.', 'marklane'), sanitize_key($translation_language)),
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
        if (array_key_exists('Marklane_test_polylang_available', $GLOBALS) && $GLOBALS['Marklane_test_polylang_available'] === false) {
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
     * @param array<string, array{slug: string, post_id: int, status: string}> $targets
     */
    private function sync_polylang_translations(int $post_id, string $post_type, string $language, array $targets, Marklane_Logger $logger): void
    {
        if ($language === '' || !$this->should_use_polylang_for_post_type($post_type)) {
            return;
        }

        pll_set_post_language($post_id, $language);
        $translation_map = $this->build_translation_map($post_id, $targets);

        if (count($translation_map) <= 1) {
            return;
        }

        pll_save_post_translations($translation_map);
        /* translators: %s: comma-separated Polylang language slugs. */
        $logger->info(
            /* translators: %s: comma-separated Polylang language slugs. */
            sprintf(__('Linked translations for languages: %s', 'marklane'), implode(', ', array_keys($translation_map)))
        );
    }

    /**
     * @param array<string, array{slug: string, post_id: int, status: string}> $targets
     * @return array<string, int>
     */
    private function build_translation_map(int $post_id, array $targets): array
    {
        $translation_map = array();
        foreach ($targets as $language => $target) {
            if (in_array($target['status'], array('matched_current', 'current_pending'), true)) {
                $translation_map[$language] = $post_id;
            } elseif ($target['post_id'] > 0) {
                $translation_map[$language] = (int) $target['post_id'];
            }
        }

        if (function_exists('pll_get_post_translations')) {
            foreach (array_filter(array_values($translation_map)) as $translation_post_id) {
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

        return $translation_map;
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

            if (strpos($field, 'meta.') === 0) {
                $meta_key = substr($field, strlen('meta.'));
                if (
                    $meta_key !== ''
                    && isset($frontmatter['meta'])
                    && is_array($frontmatter['meta'])
                    && array_key_exists($meta_key, $frontmatter['meta'])
                ) {
                    unset($frontmatter['meta'][$meta_key]);
                    if ($frontmatter['meta'] === array()) {
                        unset($frontmatter['meta']);
                    }
                    $removed_fields[] = $field;
                }

                continue;
            }

            if (strpos($field, 'taxonomies.') === 0) {
                $taxonomy = substr($field, strlen('taxonomies.'));
                if ($taxonomy !== '' && isset($frontmatter['taxonomies']) && is_array($frontmatter['taxonomies'])) {
                    if (!array_key_exists($taxonomy, $frontmatter['taxonomies'])) {
                        foreach (array_keys($frontmatter['taxonomies']) as $raw_taxonomy) {
                            if (is_string($raw_taxonomy) && sanitize_key($raw_taxonomy) === $taxonomy) {
                                $taxonomy = $raw_taxonomy;
                                break;
                            }
                        }
                    }
                }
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
    private function log_partial_frontmatter_recovery(Marklane_Logger $logger, array $removed_fields, bool $updates_disabled): void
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
            $message = __('Invalid frontmatter fields were ignored: %s. Other valid frontmatter values will still be used. Existing post updates were disabled for this import.', 'marklane');
        } else {
            /* translators: %s: comma-separated frontmatter keys ignored during recovery. */
            $message = __('Invalid frontmatter fields were ignored: %s. Other valid frontmatter values will still be used.', 'marklane');
        }

        $logger->warning(
            sprintf(
                /* translators: %s: comma-separated frontmatter keys ignored during recovery. */
                $message,
                implode(', ', $formatted_fields)
            )
        );
    }
}
// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
