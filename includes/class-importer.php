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
        $new_post_id = 0;
        $existing_post = null;
        $preview = array();

        try {
            $this->assert_uploaded_file($uploaded_file);

            $parsed = $this->parser->parse_file((string) $uploaded_file['tmp_name']);
            $source_hash = hash('sha256', $parsed['normalized_source']);
            $frontmatter = $this->validator->validate($parsed['frontmatter'], $this->whitelist, $logger);

            if (!post_type_exists($frontmatter['postType'])) {
                throw new RuntimeException(
                    sprintf('投稿タイプ `%s` が存在しません。', sanitize_key((string) $frontmatter['postType']))
                );
            }

            $conversion = $this->converter->convert($parsed['markdown']);
            foreach ($conversion['warnings'] as $warning) {
                $logger->warning($warning);
            }

            $mapping = $this->mapper->map($frontmatter, $status_mode);
            $mapping['post']['post_content'] = $conversion['html'];
            $resolved_terms = $this->mapper->resolve_terms($mapping['taxonomy_slugs'], $mapping['post']['post_type'], !$dry_run, $logger);
            $existing_post = $this->find_existing_post($mapping['post']['post_name'], $mapping['post']['post_type']);

            $preview = $this->build_preview($mapping, $resolved_terms, $existing_post, $allow_update);

            if ($existing_post instanceof WP_Post && !$allow_update) {
                if ($dry_run) {
                    $logger->warning('同一 slug の既存投稿が見つかりました。更新を実行するには「既存 slug が見つかった場合に更新する」を有効にしてください。');

                    return array(
                        'success' => true,
                        'action' => 'update_blocked',
                        'dry_run' => true,
                        'post_id' => (int) $existing_post->ID,
                        'attachment_id' => 0,
                        'preview' => $preview,
                        'logs' => $logger->all(),
                    );
                }

                throw new RuntimeException('同一 slug の既存投稿が見つかりました。上書きする場合は更新オプションを有効にしてください。');
            }

            if ($existing_post instanceof WP_Post) {
                $previous_hash = (string) get_post_meta($existing_post->ID, '_mui_markdown_source_hash', true);
                if ($previous_hash !== '' && hash_equals($previous_hash, $source_hash)) {
                    $logger->warning('`source_hash` が前回と同一のため、保存をスキップしました。');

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

            if ($dry_run) {
                $logger->info('Dry Run のため、実際の保存は行っていません。');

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
                $attachment_id = $this->store_attachment($uploaded_file);
                $created_attachment = true;
            }

            $new_post_id = $this->save_post($mapping, $resolved_terms, $attachment_id, $source_hash, $existing_post);

            $logger->success($existing_post instanceof WP_Post ? '既存投稿を更新しました。' : '新規投稿を作成しました。');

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
            throw new RuntimeException('Markdown ファイルを選択してください。');
        }

        $error_code = isset($uploaded_file['error']) ? (int) $uploaded_file['error'] : UPLOAD_ERR_OK;
        if ($error_code !== UPLOAD_ERR_OK) {
            throw new RuntimeException(sprintf('ファイルアップロードに失敗しました。エラーコード: %d', absint($error_code)));
        }

        if (strtolower((string) pathinfo((string) $uploaded_file['name'], PATHINFO_EXTENSION)) !== 'md') {
            throw new RuntimeException('.md ファイルのみアップロードできます。');
        }
    }

    private function find_existing_post(string $slug, string $post_type): ?WP_Post
    {
        $posts = get_posts(
            array(
                'name' => $slug,
                'post_type' => $post_type,
                'post_status' => 'any',
                'posts_per_page' => 2,
            )
        );

        if (count($posts) > 1) {
            throw new RuntimeException('同一 `slug + post_type` の投稿が複数存在するため、更新対象を特定できません。');
        }

        if (count($posts) === 1 && $posts[0] instanceof WP_Post) {
            return $posts[0];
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
            $message = is_array($upload) && isset($upload['error']) ? (string) $upload['error'] : 'Markdown ファイルの保存に失敗しました。';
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
            throw new RuntimeException('attachment の作成に失敗しました。');
        }

        return (int) $attachment_id;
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
            throw new RuntimeException('投稿の保存に失敗しました。');
        }

        foreach ($resolved_terms as $taxonomy => $term_ids) {
            $result = wp_set_object_terms($post_id, $term_ids, $taxonomy, false);
            if (is_wp_error($result)) {
                $safe_taxonomy = sanitize_key($taxonomy);
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is handled server-side and not rendered directly.
                throw new RuntimeException(sprintf('タクソノミー `%s` の保存に失敗しました。', $safe_taxonomy));
            }
        }

        foreach ($mapping['meta'] as $key => $value) {
            update_post_meta($post_id, $key, $value);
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
     * @return array<string, mixed>
     */
    private function build_preview(array $mapping, array $resolved_terms, ?WP_Post $existing_post, bool $allow_update): array
    {
        return array(
            'mode' => $existing_post instanceof WP_Post ? 'update' : 'create',
            'mode_label' => $existing_post instanceof WP_Post ? '既存投稿を更新' : '新規投稿を作成',
            'title' => $mapping['post']['post_title'],
            'slug' => $mapping['post']['post_name'],
            'post_type' => $mapping['post']['post_type'],
            'post_status' => $mapping['post']['post_status'],
            'update_enabled' => $allow_update,
            'existing_post_id' => $existing_post instanceof WP_Post ? (int) $existing_post->ID : 0,
            'existing_post_title' => $existing_post instanceof WP_Post ? (string) $existing_post->post_title : '',
            'existing_post_status' => $existing_post instanceof WP_Post ? (string) $existing_post->post_status : '',
            'existing_post_edit_link' => $existing_post instanceof WP_Post ? (string) get_edit_post_link($existing_post->ID, '') : '',
            'taxonomy_slugs' => $mapping['taxonomy_slugs'],
            'resolved_terms' => $resolved_terms,
            'meta' => $mapping['meta'],
        );
    }

}
