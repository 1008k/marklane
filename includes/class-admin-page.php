<?php

if (!defined('ABSPATH')) {
    exit;
}

final class MUI_Admin_Page
{
    private MUI_Importer $importer;

    public function __construct(MUI_Importer $importer)
    {
        $this->importer = $importer;
    }

    public function register(): void
    {
        add_action('admin_menu', array($this, 'register_page'));
    }

    public function register_page(): void
    {
        add_management_page(
            'Markdown Upload Importer',
            'Markdown Upload Importer',
            'edit_others_posts',
            'mui-markdown-upload-importer',
            array($this, 'render_page')
        );
    }

    public function render_page(): void
    {
        if (!$this->current_user_can_import()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'markdown-upload-importer'));
        }

        wp_enqueue_media();

        $result = null;
        $status_mode = 'frontmatter';
        $cached_upload = $this->get_cached_upload();
        $selected_attachment = $this->get_requested_attachment();

        if ($this->is_form_submission()) {
            check_admin_referer('mui_import_markdown', 'mui_nonce');

            $status_mode = $this->read_status_mode();
            $uploaded_file = $this->resolve_uploaded_file($cached_upload, $selected_attachment);
            if ($this->has_uploaded_file($uploaded_file)) {
                $this->cache_uploaded_file($uploaded_file);
                $cached_upload = $this->get_cached_upload();
                $selected_attachment = array();
            }

            $result = $this->importer->process(
                $uploaded_file,
                array(
                    'dry_run' => !empty($_POST['mui_dry_run']),
                    'allow_update' => !empty($_POST['mui_allow_update']),
                    'status_mode' => $status_mode,
                )
            );

            if (is_array($result) && !empty($result['success']) && empty($result['dry_run'])) {
                $this->clear_cached_upload();
                $cached_upload = array();
            }
        }

        $missing_dependencies = $this->importer->get_missing_dependencies();
        $selected_attachment_id = isset($selected_attachment['id']) ? (int) $selected_attachment['id'] : 0;
        $selected_attachment_name = isset($selected_attachment['name']) ? (string) $selected_attachment['name'] : '';
        $cached_filename = isset($cached_upload['name']) ? (string) $cached_upload['name'] : '';
        $dropzone_message = $this->build_selector_message($selected_attachment_name, $cached_filename);
        ?>
        <div class="wrap">
            <h1>Markdown Upload Importer</h1>
            <p>Markdown と YAML frontmatter を既存の WordPress 投稿へ取り込みます。</p>

            <?php if (!empty($missing_dependencies)) : ?>
                <div class="notice notice-error">
                    <p><?php echo esc_html(sprintf('依存パッケージが不足しています: %s。プラグインディレクトリで `composer install` を実行してください。', implode(', ', $missing_dependencies))); ?></p>
                </div>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data">
                <?php wp_nonce_field('mui_import_markdown', 'mui_nonce'); ?>
                <table class="form-table" role="presentation">
                    <tbody>
                        <tr>
                            <th scope="row"><label for="mui_markdown_file">Markdown ファイル</label></th>
                            <td>
                                <div id="mui-dropzone" style="border:2px dashed #8c8f94; border-radius:8px; padding:24px; text-align:center; background:#fff; max-width:640px;">
                                    <p style="margin:0 0 8px; font-weight:600;">ここに `.md` ファイルをドラッグドロップ</p>
                                    <p id="mui-dropzone-filename" data-default-message="<?php echo esc_attr($dropzone_message); ?>" style="margin:0 0 12px; color:#50575e;"><?php echo esc_html($dropzone_message); ?></p>
                                    <button type="button" class="button" id="mui-select-file">メディアライブラリを開く</button>
                                    <input type="hidden" id="mui_attachment_id" name="mui_attachment_id" value="<?php echo esc_attr((string) $selected_attachment_id); ?>">
                                    <input
                                        type="file"
                                        id="mui_markdown_file"
                                        name="mui_markdown_file"
                                        accept=".md,text/markdown,text/plain"
                                        style="position:absolute; left:-9999px; width:1px; height:1px; overflow:hidden;"
                                    >
                                </div>
                                <p class="description" style="max-width:640px;">
                                    <?php if ($selected_attachment_name !== '') : ?>
                                        メディアライブラリから選択した Markdown を使用します。別のファイルに切り替える場合は、再度ボタンを押すかドラッグドロップしてください。
                                    <?php elseif ($cached_filename !== '') : ?>
                                        Dry Run の後もこのファイルを再利用できます。別のファイルに切り替える場合は、ドラッグドロップか「ファイルを選択」を使ってください。
                                    <?php else : ?>
                                        メディアライブラリから既存 Markdown を選ぶか、`.md` ファイルをドラッグドロップしてください。
                                    <?php endif; ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="mui_status_mode">投稿ステータス</label></th>
                            <td>
                                <select id="mui_status_mode" name="mui_status_mode">
                                    <option value="frontmatter" <?php selected($status_mode, 'frontmatter'); ?>>frontmatter の値を使う</option>
                                    <option value="draft" <?php selected($status_mode, 'draft'); ?>>draft</option>
                                    <option value="publish" <?php selected($status_mode, 'publish'); ?>>publish</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">既存投稿の更新</th>
                            <td>
                                <label>
                                    <input type="checkbox" name="mui_allow_update" value="1" <?php checked(!empty($_POST['mui_allow_update'])); ?>>
                                    既存 slug が見つかった場合に更新する
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Dry Run</th>
                            <td>
                                <label>
                                    <input type="checkbox" name="mui_dry_run" value="1" <?php checked(!empty($_POST['mui_dry_run'])); ?>>
                                    実際には保存せず、予定内容だけ確認する
                                </label>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <?php submit_button('実行', 'primary', 'mui_submit_import'); ?>
            </form>

            <?php if (is_array($result)) : ?>
                <hr style="margin:24px 0;">
                <section aria-labelledby="mui-results-heading">
                    <h2 id="mui-results-heading">実行結果</h2>
                    <?php $this->render_result($result); ?>
                </section>
            <?php endif; ?>
        </div>
        <script>
        (() => {
            const input = document.getElementById('mui_markdown_file');
            const dropzone = document.getElementById('mui-dropzone');
            const button = document.getElementById('mui-select-file');
            const filename = document.getElementById('mui-dropzone-filename');
            const attachmentId = document.getElementById('mui_attachment_id');
            let mediaFrame = null;

            if (!input || !dropzone || !button || !filename || !attachmentId) {
                return;
            }

            const updateFilename = () => {
                const file = input.files && input.files[0];
                filename.textContent = file ? `選択中: ${file.name}` : (filename.dataset.defaultMessage || 'メディアライブラリを開くか、ドラッグドロップしてください');
            };

            const updateAttachmentSelection = (id, name) => {
                attachmentId.value = id ? String(id) : '';
                filename.dataset.defaultMessage = name ? `メディアライブラリ選択中: ${name}` : 'メディアライブラリを開くか、ドラッグドロップしてください';
                updateFilename();
            };

            button.addEventListener('click', () => {
                if (!window.wp || !window.wp.media) {
                    input.click();
                    return;
                }

                if (!mediaFrame) {
                    mediaFrame = window.wp.media({
                        title: 'Markdown を選択',
                        button: {
                            text: 'この Markdown を使う',
                        },
                        multiple: false,
                        library: {
                            type: ['text/plain', 'text/markdown', 'text/x-markdown'],
                        },
                    });

                    mediaFrame.on('select', () => {
                        const attachment = mediaFrame.state().get('selection').first().toJSON();
                        const selectedName = attachment.filename || attachment.title || '';

                        if (!selectedName || !/\.md$/i.test(selectedName)) {
                            window.alert('`.md` ファイルを選択してください。');
                            return;
                        }

                        input.value = '';
                        updateAttachmentSelection(attachment.id, selectedName);
                    });
                }

                mediaFrame.open();
            });

            input.addEventListener('change', () => {
                if (input.files && input.files.length > 0) {
                    updateAttachmentSelection('', '');
                }

                updateFilename();
            });

            ['dragenter', 'dragover'].forEach((eventName) => {
                dropzone.addEventListener(eventName, (event) => {
                    event.preventDefault();
                    dropzone.style.borderColor = '#2271b1';
                    dropzone.style.background = '#f0f6fc';
                });
            });

            ['dragleave', 'dragend', 'drop'].forEach((eventName) => {
                dropzone.addEventListener(eventName, (event) => {
                    event.preventDefault();
                    dropzone.style.borderColor = '#8c8f94';
                    dropzone.style.background = '#fff';
                });
            });

            dropzone.addEventListener('drop', (event) => {
                const files = event.dataTransfer && event.dataTransfer.files;
                if (!files || files.length === 0) {
                    return;
                }

                updateAttachmentSelection('', '');
                input.files = files;
                updateFilename();
            });

            updateFilename();
        })();
        </script>
        <?php
    }

    /**
     * @param array<string, mixed> $result
     */
    private function render_result(array $result): void
    {
        $preview = isset($result['preview']) && is_array($result['preview']) ? $result['preview'] : array();
        $summary_type = $this->resolve_summary_notice_type($result);
        $summary_message = $this->build_summary_message($result);
        $existing_post_id = isset($preview['existing_post_id']) ? (int) $preview['existing_post_id'] : 0;
        $existing_post_edit_link = isset($preview['existing_post_edit_link']) ? (string) $preview['existing_post_edit_link'] : '';
        $this->render_admin_notice($summary_message, $summary_type);
        ?>
        <?php if (!empty($preview)) : ?>
            <h2>プレビュー</h2>
            <table class="widefat striped">
                <tbody>
                    <tr>
                        <th>作成予定 / 更新予定</th>
                        <td><?php echo esc_html((string) ($preview['mode_label'] ?? $preview['mode'] ?? '')); ?></td>
                    </tr>
                    <tr>
                        <th>タイトル</th>
                        <td><?php echo esc_html((string) ($preview['title'] ?? '')); ?></td>
                    </tr>
                    <tr>
                        <th>slug</th>
                        <td><?php echo esc_html((string) ($preview['slug'] ?? '')); ?></td>
                    </tr>
                    <tr>
                        <th>投稿タイプ</th>
                        <td><?php echo esc_html((string) ($preview['post_type'] ?? '')); ?></td>
                    </tr>
                    <tr>
                        <th>投稿ステータス</th>
                        <td><?php echo esc_html((string) ($preview['post_status'] ?? '')); ?></td>
                    </tr>
                    <?php if ($existing_post_id > 0) : ?>
                        <tr>
                            <th>更新対象の既存投稿</th>
                            <td>
                                <?php echo esc_html(sprintf('#%d %s', $existing_post_id, (string) ($preview['existing_post_title'] ?? ''))); ?>
                                <?php if (!empty($preview['existing_post_status'])) : ?>
                                    <span>(<?php echo esc_html((string) $preview['existing_post_status']); ?>)</span>
                                <?php endif; ?>
                                <?php if ($existing_post_edit_link !== '') : ?>
                                    <a href="<?php echo esc_url($existing_post_edit_link); ?>"><?php echo esc_html__('投稿を開く', 'markdown-upload-importer'); ?></a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <th>更新オプション</th>
                            <td><?php echo !empty($preview['update_enabled']) ? esc_html__('有効', 'markdown-upload-importer') : esc_html__('無効', 'markdown-upload-importer'); ?></td>
                        </tr>
                    <?php endif; ?>
                    <tr>
                        <th>カテゴリ / タクソノミー</th>
                        <td><pre><?php echo esc_html(wp_json_encode($preview['taxonomy_slugs'] ?? array(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre></td>
                    </tr>
                    <tr>
                        <th>解決済みターム ID</th>
                        <td><pre><?php echo esc_html(wp_json_encode($preview['resolved_terms'] ?? array(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre></td>
                    </tr>
                    <tr>
                        <th>保存予定のメタ</th>
                        <td><pre><?php echo esc_html(wp_json_encode($preview['meta'] ?? array(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre></td>
                    </tr>
                </tbody>
            </table>
        <?php endif; ?>

        <?php if (!empty($result['logs']) && is_array($result['logs'])) : ?>
            <h2>実行ログ</h2>
            <?php foreach ($result['logs'] as $entry) : ?>
                <?php
                $level = isset($entry['level']) ? (string) $entry['level'] : 'info';
                $message = isset($entry['message']) ? (string) $entry['message'] : '';
                $this->render_admin_notice(
                    sprintf('<strong>%s:</strong> %s', esc_html(strtoupper($level)), esc_html($message)),
                    $this->map_log_level_to_notice_type($level),
                    array(
                        'additional_classes' => array('inline', 'notice-alt'),
                        'paragraph_wrap' => true,
                    )
                );
                ?>
            <?php endforeach; ?>
        <?php endif; ?>
        <?php
    }

    private function current_user_can_import(): bool
    {
        return current_user_can('edit_others_posts') && current_user_can('upload_files');
    }

    private function is_form_submission(): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Request method inspection does not mutate data.
        return isset($_POST['mui_submit_import'])
            && isset($_SERVER['REQUEST_METHOD'])
            && sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_METHOD'])) === 'POST';
    }

    private function read_status_mode(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in render_page() before this helper is called.
        $status_mode = isset($_POST['mui_status_mode']) ? sanitize_key(wp_unslash((string) $_POST['mui_status_mode'])) : 'frontmatter';

        if (!in_array($status_mode, array('frontmatter', 'draft', 'publish'), true)) {
            return 'frontmatter';
        }

        return $status_mode;
    }

    /**
     * @param array<string, mixed> $result
     */
    private function resolve_summary_notice_type(array $result): string
    {
        if (!empty($result['dry_run'])) {
            if (($result['action'] ?? '') === 'update_blocked') {
                return 'warning';
            }

            return 'info';
        }

        if (($result['action'] ?? '') === 'no_change') {
            return 'warning';
        }

        return !empty($result['success']) ? 'success' : 'error';
    }

    /**
     * @param array<string, mixed> $result
     */
    private function build_summary_message(array $result): string
    {
        if (!empty($result['dry_run'])) {
            if (($result['action'] ?? '') === 'update_blocked') {
                return esc_html__('Dry Run の結果、同一 slug の既存投稿が見つかりました。更新を実行するには更新オプションを有効にしてください。', 'markdown-upload-importer');
            }

            return esc_html__('Dry Run の結果を表示しています。', 'markdown-upload-importer');
        }

        if (($result['action'] ?? '') === 'update') {
            $message = esc_html__('投稿を更新しました。', 'markdown-upload-importer');
        } elseif (($result['action'] ?? '') === 'create') {
            $message = esc_html__('新規投稿を作成しました。', 'markdown-upload-importer');
        } elseif (($result['action'] ?? '') === 'no_change') {
            $message = esc_html__('変更がないため保存をスキップしました。', 'markdown-upload-importer');
        } else {
            $message = esc_html__('処理中にエラーが発生しました。', 'markdown-upload-importer');
        }

        if (empty($result['post_id'])) {
            return $message;
        }

        $edit_link = get_edit_post_link((int) $result['post_id'], '');
        if (!is_string($edit_link) || $edit_link === '') {
            return $message;
        }

        return sprintf(
            '%s <a href="%s">%s</a>',
            $message,
            esc_url($edit_link),
            esc_html__('投稿を開く', 'markdown-upload-importer')
        );
    }

    private function map_log_level_to_notice_type(string $level): string
    {
        if ($level === 'error') {
            return 'error';
        }

        if ($level === 'warning') {
            return 'warning';
        }

        if ($level === 'success') {
            return 'success';
        }

        return 'info';
    }

    /**
     * @param array{additional_classes?: array<int, string>, dismissible?: bool, id?: string, paragraph_wrap?: bool} $args
     */
    private function render_admin_notice(string $message, string $type, array $args = array()): void
    {
        $notice_args = array_merge(
            array(
                'type' => $type,
                'dismissible' => false,
                'paragraph_wrap' => true,
                'additional_classes' => array('inline'),
            ),
            $args
        );

        $classes = array_merge(
            array('notice', 'notice-' . $type),
            isset($notice_args['additional_classes']) && is_array($notice_args['additional_classes']) ? $notice_args['additional_classes'] : array()
        );

        if (!empty($notice_args['dismissible'])) {
            $classes[] = 'is-dismissible';
        }

        printf(
            '<div class="%s">%s</div>',
            esc_attr(implode(' ', array_unique($classes))),
            !empty($notice_args['paragraph_wrap']) ? '<p>' . wp_kses_post($message) . '</p>' : wp_kses_post($message)
        );
    }

    /**
     * @param array<string, mixed> $cached_upload
     * @return array<string, mixed>
     */
    private function resolve_uploaded_file(array $cached_upload, array $selected_attachment): array
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce is verified in render_page(); uploaded file array is validated in assert_uploaded_file().
        $uploaded_file = isset($_FILES['mui_markdown_file']) && is_array($_FILES['mui_markdown_file'])
            ? $_FILES['mui_markdown_file']
            : array();
        // phpcs:enable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

        if ($this->has_uploaded_file($uploaded_file)) {
            return $uploaded_file;
        }

        if (!empty($selected_attachment['path']) && is_string($selected_attachment['path']) && file_exists($selected_attachment['path'])) {
            return array(
                'name' => isset($selected_attachment['name']) ? (string) $selected_attachment['name'] : basename($selected_attachment['path']),
                'type' => 'text/markdown',
                'tmp_name' => $selected_attachment['path'],
                'error' => UPLOAD_ERR_OK,
                'size' => (int) filesize($selected_attachment['path']),
                'attachment_id' => isset($selected_attachment['id']) ? (int) $selected_attachment['id'] : 0,
                'is_existing_attachment' => true,
            );
        }

        if (empty($cached_upload['path']) || !is_string($cached_upload['path']) || !file_exists($cached_upload['path'])) {
            $this->clear_cached_upload();
            return array();
        }

        return array(
            'name' => isset($cached_upload['name']) ? (string) $cached_upload['name'] : basename($cached_upload['path']),
            'type' => 'text/markdown',
            'tmp_name' => $cached_upload['path'],
            'error' => UPLOAD_ERR_OK,
            'size' => (int) filesize($cached_upload['path']),
            'is_cached' => true,
        );
    }

    /**
     * @param array<string, mixed> $uploaded_file
     */
    private function has_uploaded_file(array $uploaded_file): bool
    {
        return isset($uploaded_file['tmp_name'], $uploaded_file['name'])
            && is_string($uploaded_file['tmp_name'])
            && $uploaded_file['tmp_name'] !== ''
            && empty($uploaded_file['is_cached'])
            && ((int) ($uploaded_file['error'] ?? UPLOAD_ERR_NO_FILE)) === UPLOAD_ERR_OK;
    }

    /**
     * @return array<string, mixed>
     */
    private function get_cached_upload(): array
    {
        $cached_upload = get_user_meta(get_current_user_id(), 'mui_cached_upload', true);

        if (!is_array($cached_upload)) {
            return array();
        }

        if (empty($cached_upload['path']) || !is_string($cached_upload['path']) || !file_exists($cached_upload['path'])) {
            $this->clear_cached_upload();
            return array();
        }

        return $cached_upload;
    }

    /**
     * @param array<string, mixed> $uploaded_file
     */
    private function cache_uploaded_file(array $uploaded_file): void
    {
        if (!$this->has_uploaded_file($uploaded_file)) {
            return;
        }

        $upload_dir = wp_upload_dir();
        if (!empty($upload_dir['error'])) {
            return;
        }

        $cache_dir = trailingslashit($upload_dir['basedir']) . 'mui-pending';
        if (!wp_mkdir_p($cache_dir)) {
            return;
        }

        $filename = isset($uploaded_file['name']) ? sanitize_file_name((string) $uploaded_file['name']) : 'markdown-import.md';
        $cached_path = wp_normalize_path($cache_dir . '/' . wp_unique_filename($cache_dir, $filename));

        if (!file_exists((string) $uploaded_file['tmp_name']) || !is_readable((string) $uploaded_file['tmp_name'])) {
            return;
        }

        if (!copy((string) $uploaded_file['tmp_name'], $cached_path)) {
            return;
        }

        $previous = $this->get_cached_upload();
        if (!empty($previous['path']) && is_string($previous['path']) && file_exists($previous['path'])) {
            wp_delete_file($previous['path']);
        }

        update_user_meta(
            get_current_user_id(),
            'mui_cached_upload',
            array(
                'name' => isset($uploaded_file['name']) ? (string) $uploaded_file['name'] : basename($cached_path),
                'path' => $cached_path,
                'updated_at' => current_time('mysql', true),
            )
        );
    }

    private function clear_cached_upload(): void
    {
        $cached_upload = get_user_meta(get_current_user_id(), 'mui_cached_upload', true);
        if (is_array($cached_upload) && !empty($cached_upload['path']) && is_string($cached_upload['path']) && file_exists($cached_upload['path'])) {
            wp_delete_file($cached_upload['path']);
        }

        delete_user_meta(get_current_user_id(), 'mui_cached_upload');
    }

    /**
     * @return array{id?: int, name?: string, path?: string}
     */
    private function get_requested_attachment(): array
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in render_page() before this helper is called.
        $attachment_id = isset($_POST['mui_attachment_id']) ? absint(wp_unslash((string) $_POST['mui_attachment_id'])) : 0;
        if ($attachment_id <= 0) {
            return array();
        }

        $attachment = get_post($attachment_id);
        if (!$attachment instanceof WP_Post || $attachment->post_type !== 'attachment') {
            return array();
        }

        $path = get_attached_file($attachment_id);
        if (!is_string($path) || $path === '' || !file_exists($path)) {
            return array();
        }

        $name = basename($path);
        if (strtolower((string) pathinfo($name, PATHINFO_EXTENSION)) !== 'md') {
            return array();
        }

        return array(
            'id' => $attachment_id,
            'name' => $name,
            'path' => $path,
        );
    }

    private function build_selector_message(string $selected_attachment_name, string $cached_filename): string
    {
        if ($selected_attachment_name !== '') {
            return sprintf('メディアライブラリ選択中: %s', $selected_attachment_name);
        }

        if ($cached_filename !== '') {
            return sprintf('前回読み込み: %s', $cached_filename);
        }

        return 'メディアライブラリを開くか、ドラッグドロップしてください';
    }
}
