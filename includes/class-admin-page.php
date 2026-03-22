<?php

final class HMI_Admin_Page
{
    private HMI_Importer $importer;

    public function __construct(HMI_Importer $importer)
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
            'Markdown Importer',
            'Markdown Importer',
            'edit_others_posts',
            'hmi-markdown-importer',
            array($this, 'render_page')
        );
    }

    public function render_page(): void
    {
        if (!$this->current_user_can_import()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'hmi'));
        }

        $result = null;
        $status_mode = 'frontmatter';
        $cached_upload = $this->get_cached_upload();

        if ($this->is_form_submission()) {
            check_admin_referer('hmi_import_markdown', 'hmi_nonce');

            $status_mode = $this->read_status_mode();
            $uploaded_file = $this->resolve_uploaded_file($cached_upload);
            $result = $this->importer->process(
                $uploaded_file,
                array(
                    'dry_run' => !empty($_POST['hmi_dry_run']),
                    'allow_update' => !empty($_POST['hmi_allow_update']),
                    'status_mode' => $status_mode,
                )
            );

            if ($this->has_uploaded_file($uploaded_file)) {
                $this->cache_uploaded_file($uploaded_file);
                $cached_upload = $this->get_cached_upload();
            }

            if (is_array($result) && !empty($result['success']) && empty($result['dry_run'])) {
                $this->clear_cached_upload();
                $cached_upload = array();
            }
        }

        $missing_dependencies = $this->importer->get_missing_dependencies();
        $cached_filename = isset($cached_upload['name']) ? (string) $cached_upload['name'] : '';
        $dropzone_message = $cached_filename !== ''
            ? sprintf('前回読み込み: %s', $cached_filename)
            : 'またはボタンから選択';
        ?>
        <div class="wrap">
            <h1>Markdown Importer</h1>
            <p>Markdown と YAML frontmatter を既存の WordPress 投稿へ取り込みます。</p>

            <?php if (!empty($missing_dependencies)) : ?>
                <div class="notice notice-error">
                    <p><?php echo esc_html(sprintf('依存パッケージが不足しています: %s。プラグインディレクトリで `composer install` を実行してください。', implode(', ', $missing_dependencies))); ?></p>
                </div>
            <?php endif; ?>

            <?php if (is_array($result)) : ?>
                <?php $this->render_result($result); ?>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data">
                <?php wp_nonce_field('hmi_import_markdown', 'hmi_nonce'); ?>
                <table class="form-table" role="presentation">
                    <tbody>
                        <tr>
                            <th scope="row"><label for="hmi_markdown_file">Markdown ファイル</label></th>
                            <td>
                                <div id="hmi-dropzone" style="border:2px dashed #8c8f94; border-radius:8px; padding:24px; text-align:center; background:#fff; max-width:640px;">
                                    <p style="margin:0 0 8px; font-weight:600;">ここに `.md` ファイルをドラッグドロップ</p>
                                    <p id="hmi-dropzone-filename" data-default-message="<?php echo esc_attr($dropzone_message); ?>" style="margin:0 0 12px; color:#50575e;"><?php echo esc_html($dropzone_message); ?></p>
                                    <button type="button" class="button" id="hmi-select-file">ファイルを選択</button>
                                    <input
                                        type="file"
                                        id="hmi_markdown_file"
                                        name="hmi_markdown_file"
                                        accept=".md,text/markdown,text/plain"
                                        <?php echo $cached_filename === '' ? 'required' : ''; ?>
                                        style="position:absolute; left:-9999px; width:1px; height:1px; overflow:hidden;"
                                    >
                                </div>
                                <p class="description" style="max-width:640px;">
                                    <?php if ($cached_filename !== '') : ?>
                                        Dry Run の後もこのファイルを再利用できます。別のファイルに切り替える場合は、ドラッグドロップか「ファイルを選択」を使ってください。
                                    <?php else : ?>
                                        `.md` ファイルを 1 つ選択してください。
                                    <?php endif; ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="hmi_status_mode">投稿ステータス</label></th>
                            <td>
                                <select id="hmi_status_mode" name="hmi_status_mode">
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
                                    <input type="checkbox" name="hmi_allow_update" value="1" <?php checked(!empty($_POST['hmi_allow_update'])); ?>>
                                    既存 slug が見つかった場合に更新する
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Dry Run</th>
                            <td>
                                <label>
                                    <input type="checkbox" name="hmi_dry_run" value="1" <?php checked(!empty($_POST['hmi_dry_run'])); ?>>
                                    実際には保存せず、予定内容だけ確認する
                                </label>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <?php submit_button('実行', 'primary', 'hmi_submit_import'); ?>
            </form>
        </div>
        <script>
        (() => {
            const input = document.getElementById('hmi_markdown_file');
            const dropzone = document.getElementById('hmi-dropzone');
            const button = document.getElementById('hmi-select-file');
            const filename = document.getElementById('hmi-dropzone-filename');

            if (!input || !dropzone || !button || !filename) {
                return;
            }

            const updateFilename = () => {
                const file = input.files && input.files[0];
                filename.textContent = file ? `選択中: ${file.name}` : (filename.dataset.defaultMessage || 'またはボタンから選択');
            };

            button.addEventListener('click', () => input.click());
            input.addEventListener('change', updateFilename);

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
        $notice_class = !empty($result['success']) ? 'notice-success' : 'notice-error';
        if (($result['action'] ?? '') === 'no_change') {
            $notice_class = 'notice-warning';
        }

        $preview = isset($result['preview']) && is_array($result['preview']) ? $result['preview'] : array();
        ?>
        <div class="notice <?php echo esc_attr($notice_class); ?>">
            <p>
                <?php
                if (!empty($result['dry_run'])) {
                    echo esc_html__('Dry Run の結果を表示しています。', 'hmi');
                } elseif (($result['action'] ?? '') === 'update') {
                    echo esc_html__('投稿を更新しました。', 'hmi');
                } elseif (($result['action'] ?? '') === 'create') {
                    echo esc_html__('投稿を作成しました。', 'hmi');
                } elseif (($result['action'] ?? '') === 'no_change') {
                    echo esc_html__('変更がないため保存をスキップしました。', 'hmi');
                } else {
                    echo esc_html__('処理中にエラーが発生しました。', 'hmi');
                }
                ?>
            </p>
        </div>

        <?php if (!empty($preview)) : ?>
            <h2>プレビュー</h2>
            <table class="widefat striped">
                <tbody>
                    <tr>
                        <th>作成予定 / 更新予定</th>
                        <td><?php echo esc_html((string) ($preview['mode'] ?? '')); ?></td>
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

        <?php if (!empty($result['post_id'])) : ?>
            <p><a href="<?php echo esc_url(get_edit_post_link((int) $result['post_id'], '')); ?>">投稿を編集</a></p>
        <?php endif; ?>

        <?php if (!empty($result['logs']) && is_array($result['logs'])) : ?>
            <h2>実行ログ</h2>
            <ul>
                <?php foreach ($result['logs'] as $entry) : ?>
                    <li><strong><?php echo esc_html(strtoupper((string) ($entry['level'] ?? 'info'))); ?>:</strong> <?php echo esc_html((string) ($entry['message'] ?? '')); ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php
    }

    private function current_user_can_import(): bool
    {
        return current_user_can('edit_others_posts') && current_user_can('upload_files');
    }

    private function is_form_submission(): bool
    {
        return isset($_POST['hmi_submit_import']) && $_SERVER['REQUEST_METHOD'] === 'POST';
    }

    private function read_status_mode(): string
    {
        $status_mode = isset($_POST['hmi_status_mode']) ? sanitize_key(wp_unslash((string) $_POST['hmi_status_mode'])) : 'frontmatter';

        if (!in_array($status_mode, array('frontmatter', 'draft', 'publish'), true)) {
            return 'frontmatter';
        }

        return $status_mode;
    }

    /**
     * @param array<string, mixed> $cached_upload
     * @return array<string, mixed>
     */
    private function resolve_uploaded_file(array $cached_upload): array
    {
        $uploaded_file = isset($_FILES['hmi_markdown_file']) && is_array($_FILES['hmi_markdown_file'])
            ? $_FILES['hmi_markdown_file']
            : array();

        if ($this->has_uploaded_file($uploaded_file)) {
            return $uploaded_file;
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
        $cached_upload = get_user_meta(get_current_user_id(), 'hmi_cached_upload', true);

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

        $cache_dir = trailingslashit($upload_dir['basedir']) . 'hmi-pending';
        if (!wp_mkdir_p($cache_dir)) {
            return;
        }

        $filename = isset($uploaded_file['name']) ? sanitize_file_name((string) $uploaded_file['name']) : 'markdown-import.md';
        $cached_path = wp_normalize_path($cache_dir . '/' . wp_unique_filename($cache_dir, $filename));

        if (!copy((string) $uploaded_file['tmp_name'], $cached_path)) {
            return;
        }

        $previous = $this->get_cached_upload();
        if (!empty($previous['path']) && is_string($previous['path']) && file_exists($previous['path'])) {
            wp_delete_file($previous['path']);
        }

        update_user_meta(
            get_current_user_id(),
            'hmi_cached_upload',
            array(
                'name' => isset($uploaded_file['name']) ? (string) $uploaded_file['name'] : basename($cached_path),
                'path' => $cached_path,
                'updated_at' => current_time('mysql', true),
            )
        );
    }

    private function clear_cached_upload(): void
    {
        $cached_upload = get_user_meta(get_current_user_id(), 'hmi_cached_upload', true);
        if (is_array($cached_upload) && !empty($cached_upload['path']) && is_string($cached_upload['path']) && file_exists($cached_upload['path'])) {
            wp_delete_file($cached_upload['path']);
        }

        delete_user_meta(get_current_user_id(), 'hmi_cached_upload');
    }
}
