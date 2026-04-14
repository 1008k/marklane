<?php

if (!defined('ABSPATH')) {
    exit;
}

final class MUI_Admin_Page
{
    private MUI_Importer $importer;
    /**
     * @var object|null
     */
    private $batch_importer;

    public function __construct(MUI_Importer $importer, $batch_importer = null)
    {
        $this->importer = $importer;
        $this->batch_importer = $batch_importer;
    }

    public function register(): void
    {
        add_action('admin_menu', array($this, 'register_page'));
        add_action('wp_ajax_mui_import_markdown', array($this, 'handle_ajax_import'));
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

        $request = new MUI_Admin_Request();
        $result = null;
        $preferences = $this->get_form_preferences();
        $status_mode = $preferences['status_mode'];
        $date_mode = $preferences['date_mode'];
        $allow_update = $preferences['allow_update'];
        $recover_invalid_frontmatter = $preferences['recover_invalid_frontmatter'];
        $cached_uploads = $this->get_cached_uploads();
        $cached_upload = $this->get_cached_markdown_upload($cached_uploads);
        $selected_attachments = array();

        if ($request->is_import_submission()) {
            check_admin_referer('mui_import_markdown', 'mui_nonce');
            $result = $this->process_import_request($request);
            $preferences = $this->get_form_preferences();
            $status_mode = $preferences['status_mode'];
            $date_mode = $preferences['date_mode'];
            $allow_update = $preferences['allow_update'];
            $recover_invalid_frontmatter = $preferences['recover_invalid_frontmatter'];
            $cached_uploads = $this->get_cached_uploads();
            $cached_upload = $this->get_cached_markdown_upload($cached_uploads);
            $selected_attachments = $this->get_requested_attachments($request->get_attachment_ids());
        }

        $missing_dependencies = $this->importer->get_missing_dependencies();
        $selected_attachment_ids = $this->extract_attachment_ids($selected_attachments);
        $selected_attachment_names = $this->extract_attachment_names($selected_attachments);
        $cached_filename = isset($cached_upload['name']) ? (string) $cached_upload['name'] : '';
        $dropzone_message = $this->build_selector_message($selected_attachment_names, $cached_filename, $cached_uploads);
        $batch_import_enabled = $this->supports_batch_import();
        $script_i18n = array(
            'selectPrompt' => __('Open Media Library or drag and drop Markdown and image files here', 'markdown-upload-importer'),
            'selectedLabel' => __('Selected:', 'markdown-upload-importer'),
            'selectedMediaLabel' => __('Selected from Media Library:', 'markdown-upload-importer'),
            'mediaTitle' => __('Select Markdown', 'markdown-upload-importer'),
            'mediaButton' => $batch_import_enabled ? __('Use selected Markdown files', 'markdown-upload-importer') : __('Use selected Markdown file', 'markdown-upload-importer'),
            'invalidFileAlert' => __('Please include at least one `.md` file.', 'markdown-upload-importer'),
            'processing' => __('Processing import...', 'markdown-upload-importer'),
            'processingHint' => __('The preview and execution log will appear below when the import finishes.', 'markdown-upload-importer'),
            'requestFailed' => __('The import request failed. Please try again.', 'markdown-upload-importer'),
            'resultsHeading' => __('Results', 'markdown-upload-importer'),
        );
        ?>
        <div class="wrap">
            <h1>Markdown Upload Importer</h1>
            <p><?php echo esc_html__('Import Markdown and YAML frontmatter into existing WordPress posts.', 'markdown-upload-importer'); ?></p>
            <style>
                .mui-accordion {
                    margin-top: 16px;
                    border: 1px solid #c3c4c7;
                    border-radius: 4px;
                    background: #fff;
                    border-left: 4px solid #72aee6;
                }

                .mui-accordion > summary {
                    display: block;
                    margin: 0;
                    padding: 12px 16px;
                    cursor: pointer;
                    font-weight: 600;
                    color: #1d2327;
                    background: #fff;
                }

                .mui-accordion > summary:hover {
                    background: #f6f7f7;
                }

                .mui-accordion > summary:focus {
                    outline: 2px solid #2271b1;
                    outline-offset: -2px;
                }

                .mui-accordion > summary::-webkit-details-marker {
                    display: none;
                }

                .mui-accordion > summary::before {
                    content: "\25B6";
                    display: inline-block;
                    margin-right: 8px;
                    font-size: 11px;
                    line-height: 1;
                    transition: transform 0.15s ease;
                }

                .mui-accordion[open] > summary::before {
                    transform: rotate(90deg);
                }

                .mui-accordion__body {
                    border-top: 1px solid #dcdcde;
                }

                .mui-accordion__body .widefat,
                .mui-accordion__body .notice.inline {
                    margin: 0;
                }

                .mui-accordion__body .widefat {
                    border: 0;
                    box-shadow: none;
                }

                .mui-accordion__body .notice.inline + .notice.inline {
                    margin-top: 12px;
                }
            </style>

            <?php if (!empty($missing_dependencies)) : ?>
                <div class="notice notice-error">
                    <p>
                        <?php
                        /* translators: %s: comma-separated missing PHP dependency list. */
                        echo esc_html(sprintf(__('Missing dependencies: %s. Run `composer install` in the plugin directory.', 'markdown-upload-importer'), implode(', ', $missing_dependencies)));
                        ?>
                    </p>
                </div>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data" id="mui-import-form">
                <?php wp_nonce_field('mui_import_markdown', 'mui_nonce'); ?>
                <table class="form-table" role="presentation">
                    <tbody>
                        <tr>
                            <th scope="row"><label for="mui_markdown_file"><?php echo esc_html__('Markdown and images', 'markdown-upload-importer'); ?></label></th>
                            <td>
                                <div id="mui-dropzone" style="border:2px dashed #8c8f94; border-radius:8px; padding:24px; text-align:center; background:#fff; max-width:640px;">
                                    <p style="margin:0 0 8px; font-weight:600;"><?php echo esc_html__('Drag and drop Markdown and image files here', 'markdown-upload-importer'); ?></p>
                                    <p id="mui-dropzone-filename" data-default-message="<?php echo esc_attr($dropzone_message); ?>" style="margin:0 0 12px; color:#50575e;"><?php echo esc_html($dropzone_message); ?></p>
                                    <button type="button" class="button" id="mui-select-file"><?php echo esc_html__('Open Media Library', 'markdown-upload-importer'); ?></button>
                                    <input type="hidden" id="mui_attachment_ids" name="mui_attachment_ids" value="<?php echo esc_attr(implode(',', array_map('strval', $selected_attachment_ids))); ?>">
                                    <input type="hidden" id="mui_execution_mode" name="mui_execution_mode" value="import">
                                    <input
                                        type="file"
                                        id="mui_markdown_file"
                                        name="mui_markdown_file"
                                        accept=".md,text/markdown,text/plain,image/*,.avif,.webp,.svg"
                                        multiple
                                        style="position:absolute; left:-9999px; width:1px; height:1px; overflow:hidden;"
                                    >
                                </div>
                                <p class="description" style="max-width:640px;">
                                    <?php if (!empty($selected_attachment_names)) : ?>
                                        <?php echo esc_html($batch_import_enabled
                                            ? __('Using the Markdown files selected from the Media Library. To switch files, click the button again or drag and drop new files.', 'markdown-upload-importer')
                                            : __('Using the Markdown file selected from the Media Library. To switch files, click the button again or drag and drop a new file.', 'markdown-upload-importer')); ?>
                                    <?php elseif ($cached_filename !== '') : ?>
                                        <?php echo esc_html__('You can reuse these files after a dry run. To switch files, drag and drop new files or choose another file.', 'markdown-upload-importer'); ?>
                                    <?php else : ?>
                                        <?php echo esc_html($batch_import_enabled
                                            ? __('Select existing Markdown files from the Media Library or drag and drop Markdown with related images.', 'markdown-upload-importer')
                                            : __('Select an existing Markdown file from the Media Library or drag and drop one Markdown file with related images.', 'markdown-upload-importer')); ?>
                                    <?php endif; ?>
                                    <br>
                                    <?php echo esc_html__('Uploaded supporting images are handled as flat files in Media Library. Folder structures such as `images/foo.jpg` are not preserved during drag and drop.', 'markdown-upload-importer'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="mui_status_mode"><?php echo esc_html__('Post status', 'markdown-upload-importer'); ?></label></th>
                            <td>
                                <select id="mui_status_mode" name="mui_status_mode">
                                    <option value="frontmatter" <?php selected($status_mode, 'frontmatter'); ?>><?php echo esc_html__('Use value from frontmatter', 'markdown-upload-importer'); ?></option>
                                    <option value="draft" <?php selected($status_mode, 'draft'); ?>>draft</option>
                                    <option value="publish" <?php selected($status_mode, 'publish'); ?>>publish</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="mui_date_mode"><?php echo esc_html__('Post date', 'markdown-upload-importer'); ?></label></th>
                            <td>
                                <select id="mui_date_mode" name="mui_date_mode">
                                    <option value="frontmatter" <?php selected($date_mode, 'frontmatter'); ?>><?php echo esc_html__('Use value from frontmatter', 'markdown-upload-importer'); ?></option>
                                    <option value="current" <?php selected($date_mode, 'current'); ?>><?php echo esc_html__('Use current time', 'markdown-upload-importer'); ?></option>
                                    <option value="keep_existing" <?php selected($date_mode, 'keep_existing'); ?>><?php echo esc_html__('Keep existing date on update', 'markdown-upload-importer'); ?></option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__('Overwrite existing post', 'markdown-upload-importer'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="mui_allow_update" value="1" <?php checked($allow_update); ?>>
                                    <?php echo esc_html__('Allow overwrite when an existing slug is found', 'markdown-upload-importer'); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__('Ignore invalid frontmatter', 'markdown-upload-importer'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="mui_recover_invalid_frontmatter" value="1" <?php checked($recover_invalid_frontmatter); ?>>
                                    <?php echo esc_html__('If YAML frontmatter is invalid, ignore it and import the Markdown body as a new draft.', 'markdown-upload-importer'); ?>
                                </label>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div style="display:flex; align-items:center; gap:12px;">
                    <?php submit_button(__('Dry Run', 'markdown-upload-importer'), 'secondary', 'mui_submit_dry_run', false); ?>
                    <?php submit_button(__('Import', 'markdown-upload-importer'), 'primary', 'mui_submit_import', false); ?>
                    <span id="mui-submit-spinner" class="spinner" aria-hidden="true"></span>
                    <span id="mui-submit-status" style="color:#50575e;"></span>
                </div>
            </form>

            <div id="mui-results-container" aria-live="polite">
                <?php
                if (is_array($result)) {
                    echo $this->render_results_markup($result); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is escaped in render_results_markup().
                }
                ?>
            </div>
        </div>
        <script>
        (() => {
            const i18n = <?php echo wp_json_encode($script_i18n, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
            const ajaxUrl = <?php echo wp_json_encode(admin_url('admin-ajax.php'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
            const batchImportEnabled = <?php echo wp_json_encode($batch_import_enabled); ?>;
            const input = document.getElementById('mui_markdown_file');
            const dropzone = document.getElementById('mui-dropzone');
            const button = document.getElementById('mui-select-file');
            const filename = document.getElementById('mui-dropzone-filename');
            const attachmentIds = document.getElementById('mui_attachment_ids');
            const form = document.getElementById('mui-import-form');
            const submitButtons = form ? Array.from(form.querySelectorAll('button[type="submit"], input[type="submit"]')) : [];
            const submitSpinner = document.getElementById('mui-submit-spinner');
            const submitStatus = document.getElementById('mui-submit-status');
            const resultsContainer = document.getElementById('mui-results-container');
            const executionMode = document.getElementById('mui_execution_mode');
            let mediaFrame = null;

            if (!input || !dropzone || !button || !filename || !attachmentIds || !form || submitButtons.length === 0 || !submitSpinner || !submitStatus || !resultsContainer || !executionMode) {
                return;
            }

            const formatLabel = (label, value) => `${label} ${value}`;
            const escapeHtml = (value) => String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
            const setSubmitting = (isSubmitting, message = '') => {
                submitButtons.forEach((submitButton) => {
                    submitButton.disabled = isSubmitting;
                });
                submitSpinner.classList.toggle('is-active', isSubmitting);
                submitStatus.textContent = message;
            };

            const renderRequestError = (message) => {
                resultsContainer.innerHTML = `
                    <hr style="margin:24px 0;">
                    <section aria-labelledby="mui-results-heading">
                        <h2 id="mui-results-heading">${escapeHtml(i18n.resultsHeading)}</h2>
                        <div class="notice notice-error inline"><p>${escapeHtml(message)}</p></div>
                    </section>
                `;
            };

            const updateFilename = () => {
                const files = input.files ? Array.from(input.files) : [];
                filename.textContent = files.length > 0
                    ? formatLabel(i18n.selectedLabel, files.map((file) => file.name).join(', '))
                    : (filename.dataset.defaultMessage || i18n.selectPrompt);
            };

            const updateAttachmentSelection = (attachments) => {
                const ids = attachments.map((attachment) => String(attachment.id || '')).filter(Boolean);
                const names = attachments.map((attachment) => attachment.name || '').filter(Boolean);
                attachmentIds.value = ids.join(',');
                filename.dataset.defaultMessage = names.length > 0
                    ? formatLabel(i18n.selectedMediaLabel, names.join(', '))
                    : i18n.selectPrompt;
                updateFilename();
            };

            button.addEventListener('click', () => {
                if (!window.wp || !window.wp.media) {
                    input.click();
                    return;
                }

                if (!mediaFrame) {
                    mediaFrame = window.wp.media({
                        title: i18n.mediaTitle,
                        button: {
                            text: i18n.mediaButton,
                        },
                        multiple: batchImportEnabled,
                        library: {
                            type: ['text/plain', 'text/markdown', 'text/x-markdown'],
                        },
                    });

                    mediaFrame.on('select', () => {
                        const selection = mediaFrame.state().get('selection').toJSON();
                        const attachments = selection
                            .map((attachment) => ({
                                id: attachment.id,
                                name: attachment.filename || attachment.title || '',
                            }))
                            .filter((attachment) => attachment.name && /\.md$/i.test(attachment.name));

                        if (!batchImportEnabled && attachments.length > 1) {
                            attachments.splice(1);
                        }

                        if (attachments.length === 0) {
                            window.alert(i18n.invalidFileAlert);
                            return;
                        }

                        input.value = '';
                        updateAttachmentSelection(attachments);
                    });
                }

                mediaFrame.open();
            });

            input.addEventListener('change', () => {
                if (input.files && input.files.length > 0) {
                    updateAttachmentSelection([]);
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

                updateAttachmentSelection([]);
                if (batchImportEnabled || files.length === 1) {
                    input.files = files;
                } else {
                    const singleFileList = new DataTransfer();
                    singleFileList.items.add(files[0]);
                    input.files = singleFileList.files;
                }
                updateFilename();
            });

            updateFilename();

            form.addEventListener('submit', async (event) => {
                event.preventDefault();

                const submitter = event.submitter;
                const requestedMode = submitter && submitter.getAttribute('name') === 'mui_submit_dry_run'
                    ? 'dry_run'
                    : 'import';
                executionMode.value = requestedMode;

                const formData = new FormData(form);
                formData.append('action', 'mui_import_markdown');

                setSubmitting(true, i18n.processing);
                resultsContainer.innerHTML = `
                    <hr style="margin:24px 0;">
                    <section aria-labelledby="mui-results-heading">
                        <h2 id="mui-results-heading">${escapeHtml(i18n.resultsHeading)}</h2>
                        <div class="notice notice-info inline"><p>${escapeHtml(i18n.processing)}</p><p>${escapeHtml(i18n.processingHint)}</p></div>
                    </section>
                `;

                try {
                    const response = await window.fetch(ajaxUrl, {
                        method: 'POST',
                        body: formData,
                        credentials: 'same-origin',
                    });
                    const responseText = await response.text();
                    let payload = null;

                    try {
                        payload = JSON.parse(responseText);
                    } catch (parseError) {
                        const strippedResponse = responseText
                            .replace(/<[^>]+>/g, ' ')
                            .replace(/\s+/g, ' ')
                            .trim();
                        const fallbackMessage = strippedResponse || i18n.requestFailed;
                        throw new Error(fallbackMessage);
                    }

                    if (!response.ok || !payload || !payload.success || !payload.data || !payload.data.html) {
                        throw new Error((payload && payload.data && payload.data.message) || i18n.requestFailed);
                    }

                    resultsContainer.innerHTML = payload.data.html;
                } catch (error) {
                    const message = error instanceof Error ? error.message : i18n.requestFailed;
                    renderRequestError(message);
                } finally {
                    setSubmitting(false, '');
                }
            });
        })();
        </script>
        <?php
    }

    public function handle_ajax_import(): void
    {
        ob_start();

        if (!$this->current_user_can_import()) {
            ob_end_clean();
            wp_send_json_error(
                array(
                    'message' => __('You do not have permission to run the import.', 'markdown-upload-importer'),
                ),
                403
            );
        }

        $request = new MUI_Admin_Request();
        if (!$request->is_import_submission()) {
            ob_end_clean();
            wp_send_json_error(
                array(
                    'message' => __('Invalid import request.', 'markdown-upload-importer'),
                ),
                400
            );
        }

        try {
            check_ajax_referer('mui_import_markdown', 'mui_nonce');

            $result = $this->process_import_request($request);
            $html = $this->render_results_markup($result);
            $unexpected_output = trim((string) ob_get_clean());

            if ($unexpected_output !== '') {
                $html = $this->render_results_markup(
                    array(
                        'success' => false,
                        'action' => 'error',
                        'dry_run' => !empty($result['dry_run']),
                        'post_id' => 0,
                        'attachment_id' => 0,
                        'preview' => array(),
                        'logs' => array(
                            array(
                                'level' => 'error',
                                'message' => $this->build_unexpected_output_message($unexpected_output),
                            ),
                        ),
                    )
                );
            }

            wp_send_json_success(
                array(
                    'html' => $html,
                )
            );
        } catch (Throwable $throwable) {
            ob_end_clean();
            wp_send_json_error(
                array(
                    'message' => sanitize_text_field($throwable->getMessage()),
                ),
                500
            );
        }
    }

    /**
     * @param array<string, mixed> $result
     */
    private function render_result(array $result): void
    {
        if (isset($result['results']) && is_array($result['results'])) {
            $this->render_batch_result($result);
            return;
        }

        $preview = isset($result['preview']) && is_array($result['preview']) ? $result['preview'] : array();
        $summary_type = $this->resolve_summary_notice_type($result);
        $summary_message = $this->build_summary_message($result);
        $existing_post_id = isset($preview['existing_post_id']) ? (int) $preview['existing_post_id'] : 0;
        $existing_post_edit_link = isset($preview['existing_post_edit_link']) ? (string) $preview['existing_post_edit_link'] : '';
        $language = isset($preview['lang']) ? (string) $preview['lang'] : '';
        $translation_targets = isset($preview['translation_targets']) && is_array($preview['translation_targets'])
            ? $preview['translation_targets']
            : array();
        $resolved_images = isset($preview['resolved_images']) && is_array($preview['resolved_images'])
            ? $preview['resolved_images']
            : array();
        $featured_image = isset($preview['featured_image']) && is_array($preview['featured_image'])
            ? $preview['featured_image']
            : array();
        $meta = isset($preview['meta']) && is_array($preview['meta'])
            ? $preview['meta']
            : array();
        $this->render_admin_notice($summary_message, $summary_type);
        ?>
        <?php if (!empty($preview)) : ?>
            <details class="mui-accordion" open>
                <summary><?php echo esc_html__('Preview', 'markdown-upload-importer'); ?></summary>
                <div class="mui-accordion__body">
                    <table class="widefat striped">
                        <tbody>
                            <tr>
                                <th><?php echo esc_html__('Planned action', 'markdown-upload-importer'); ?></th>
                                <td><?php echo esc_html((string) ($preview['mode_label'] ?? $preview['mode'] ?? '')); ?></td>
                            </tr>
                            <tr>
                                <th><?php echo esc_html__('Title', 'markdown-upload-importer'); ?></th>
                                <td><?php echo esc_html((string) ($preview['title'] ?? '')); ?></td>
                            </tr>
                            <tr>
                                <th>slug</th>
                                <td><?php echo esc_html((string) ($preview['slug'] ?? '')); ?></td>
                            </tr>
                            <tr>
                                <th><?php echo esc_html__('Post type', 'markdown-upload-importer'); ?></th>
                                <td><?php echo esc_html((string) ($preview['post_type'] ?? '')); ?></td>
                            </tr>
                            <tr>
                                <th><?php echo esc_html__('Post status', 'markdown-upload-importer'); ?></th>
                                <td><?php echo esc_html((string) ($preview['post_status'] ?? '')); ?></td>
                            </tr>
                            <?php if (!empty($preview['post_date'])) : ?>
                                <tr>
                                    <th><?php echo esc_html__('Post date', 'markdown-upload-importer'); ?></th>
                                    <td><?php echo esc_html((string) $preview['post_date']); ?></td>
                                </tr>
                            <?php endif; ?>
                            <?php if ($language !== '') : ?>
                                <tr>
                                    <th><?php echo esc_html__('Language', 'markdown-upload-importer'); ?></th>
                                    <td><?php echo esc_html($language); ?></td>
                                </tr>
                            <?php endif; ?>
                            <?php if ($existing_post_id > 0) : ?>
                                <tr>
                                    <th><?php echo esc_html__('Matched existing post', 'markdown-upload-importer'); ?></th>
                                    <td>
                                        <?php echo esc_html(sprintf('#%d %s', $existing_post_id, (string) ($preview['existing_post_title'] ?? ''))); ?>
                                        <?php if (!empty($preview['existing_post_status'])) : ?>
                                            <span>(<?php echo esc_html((string) $preview['existing_post_status']); ?>)</span>
                                        <?php endif; ?>
                                        <?php if ($existing_post_edit_link !== '') : ?>
                                            <a href="<?php echo esc_url($existing_post_edit_link); ?>"><?php echo esc_html__('Open post', 'markdown-upload-importer'); ?></a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr>
                                    <th><?php echo esc_html__('Update option', 'markdown-upload-importer'); ?></th>
                                    <td><?php echo !empty($preview['update_enabled']) ? esc_html__('Enabled', 'markdown-upload-importer') : esc_html__('Disabled', 'markdown-upload-importer'); ?></td>
                                </tr>
                            <?php endif; ?>
                            <?php if (!empty($translation_targets)) : ?>
                                <tr>
                                    <th><?php echo esc_html__('Translation targets', 'markdown-upload-importer'); ?></th>
                                    <td><pre><?php echo esc_html($this->format_translation_targets($translation_targets)); ?></pre></td>
                                </tr>
                            <?php endif; ?>
                            <tr>
                                <th><?php echo esc_html__('Categories / Taxonomies', 'markdown-upload-importer'); ?></th>
                                <td><pre><?php echo esc_html(wp_json_encode($preview['taxonomy_slugs'] ?? array(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre></td>
                            </tr>
                            <tr>
                                <th><?php echo esc_html__('Resolved term IDs', 'markdown-upload-importer'); ?></th>
                                <td><pre><?php echo esc_html(wp_json_encode($preview['resolved_terms'] ?? array(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre></td>
                            </tr>
                            <?php if (!empty($resolved_images)) : ?>
                                <tr>
                                    <th><?php echo esc_html__('Resolved images', 'markdown-upload-importer'); ?></th>
                                    <td><pre><?php echo esc_html(wp_json_encode($resolved_images, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre></td>
                                </tr>
                            <?php endif; ?>
                            <?php if (!empty($featured_image)) : ?>
                                <tr>
                                    <th><?php echo esc_html__('Featured image', 'markdown-upload-importer'); ?></th>
                                    <td><pre><?php echo esc_html(wp_json_encode($featured_image, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre></td>
                                </tr>
                            <?php endif; ?>
                            <?php if (!empty($meta)) : ?>
                                <tr>
                                    <th><?php echo esc_html__('Custom fields', 'markdown-upload-importer'); ?></th>
                                    <td><pre><?php echo esc_html(wp_json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre></td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </details>
        <?php endif; ?>

        <?php if (!empty($result['logs']) && is_array($result['logs'])) : ?>
            <h2><?php echo esc_html__('Execution log', 'markdown-upload-importer'); ?></h2>
            <?php $this->render_log_entries($result['logs']); ?>
        <?php endif; ?>
        <?php
    }

    /**
     * @param array<string, mixed> $result
     */
    private function render_batch_result(array $result): void
    {
        $summary_type = !empty($result['success']) ? 'success' : (!empty($result['error_count']) ? 'warning' : 'info');
        $summary_message = sprintf(
            /* translators: 1: processed item count, 2: success count, 3: error count, 4: warning count. */
            __('Batch processed %1$d items. Success: %2$d, Errors: %3$d, Warnings: %4$d.', 'markdown-upload-importer'),
            (int) ($result['processed_count'] ?? 0),
            (int) ($result['success_count'] ?? 0),
            (int) ($result['error_count'] ?? 0),
            (int) ($result['warning_count'] ?? 0)
        );

        if (!empty($result['stopped_on_error'])) {
            $summary_message .= ' ' . esc_html__('Processing stopped after the first error.', 'markdown-upload-importer');
        }

        $this->render_admin_notice($summary_message, $summary_type);
        ?>
        <details class="mui-accordion" open>
            <summary><?php echo esc_html__('Batch results', 'markdown-upload-importer'); ?></summary>
            <div class="mui-accordion__body">
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th><?php echo esc_html__('Source', 'markdown-upload-importer'); ?></th>
                            <th><?php echo esc_html__('Result', 'markdown-upload-importer'); ?></th>
                            <th><?php echo esc_html__('Action', 'markdown-upload-importer'); ?></th>
                            <th>slug</th>
                            <th><?php echo esc_html__('Post type', 'markdown-upload-importer'); ?></th>
                            <th><?php echo esc_html__('Attachment ID', 'markdown-upload-importer'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($result['results'] as $entry) : ?>
                            <?php
                            if (!is_array($entry)) {
                                continue;
                            }
                            $row_type = !empty($entry['success']) ? 'success' : 'error';
                            ?>
                            <tr>
                                <td><?php echo esc_html((string) ($entry['source_name'] ?? '')); ?></td>
                                <td><?php echo esc_html($row_type === 'success' ? __('Success', 'markdown-upload-importer') : __('Error', 'markdown-upload-importer')); ?></td>
                                <td><?php echo esc_html((string) ($entry['action'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($entry['slug'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($entry['post_type'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($entry['attachment_id'] ?? 0)); ?></td>
                            </tr>
                            <?php if (!empty($entry['logs']) && is_array($entry['logs'])) : ?>
                                <tr>
                                    <td colspan="6">
                                        <?php $this->render_log_entries($entry['logs']); ?>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
        <?php
    }

    /**
     * @param array<string, mixed> $result
     */
    private function render_results_markup(array $result): string
    {
        ob_start();
        ?>
        <hr style="margin:24px 0;">
        <section aria-labelledby="mui-results-heading">
            <h2 id="mui-results-heading"><?php echo esc_html__('Results', 'markdown-upload-importer'); ?></h2>
            <?php $this->render_result($result); ?>
        </section>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * @return array<string, mixed>
     */
    private function process_import_request(MUI_Admin_Request $request): array
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in the caller before request values are read.
        $status_mode = $request->get_status_mode();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in the caller before request values are read.
        $date_mode = $request->get_date_mode();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in the caller before request values are read.
        $allow_update = $request->allow_update();
        $recover_invalid_frontmatter = $request->recover_invalid_frontmatter();
        $dry_run = $request->dry_run();

        $this->save_form_preferences(
            array(
                'status_mode' => $status_mode,
                'date_mode' => $date_mode,
                'allow_update' => $allow_update,
                'recover_invalid_frontmatter' => $recover_invalid_frontmatter,
            )
        );

        $cached_uploads = $this->get_cached_uploads();
        $selected_attachments = $this->get_requested_attachments($request->get_attachment_ids());
        $request_files = $request->get_uploaded_files();

        if (!empty($request_files)) {
            $this->cache_uploaded_files($request_files);
            $cached_uploads = $this->get_cached_uploads();
        }

        $uploaded_files = $this->resolve_uploaded_files($request_files, $cached_uploads, $selected_attachments);
        $split_files = $this->split_uploaded_files_by_role($uploaded_files);
        $markdown_files = $split_files['markdown_files'];
        $asset_files = $split_files['asset_files'];
        $options = array(
            'dry_run' => $dry_run,
            'allow_update' => $allow_update,
            'status_mode' => $status_mode,
            'date_mode' => $date_mode,
            'recover_invalid_frontmatter' => $recover_invalid_frontmatter,
        );
        $temporary_asset_attachments = array();

        try {
            if (empty($selected_attachments) && empty($markdown_files)) {
                return $this->importer->process(array(), $options);
            }

            if (!empty($asset_files)) {
                $temporary_asset_attachments = $this->stage_supporting_assets($asset_files);
            }

            if (count($markdown_files) <= 1) {
                $result = $this->importer->process(
                    !empty($markdown_files) ? $markdown_files[0] : array(),
                    $options
                );

                if (!empty($result['success']) && empty($result['dry_run'])) {
                    $this->clear_cached_uploads();
                }

                return $result;
            }

            if (!$this->supports_batch_import()) {
                $markdown_files = array_slice($markdown_files, 0, 1);

                return $this->importer->process(
                    $markdown_files[0],
                    $options
                );
            }

            $result = $this->batch_importer->process($markdown_files, $options);
            if (!empty($result['success']) && empty($dry_run)) {
                $this->clear_cached_uploads();
            }

            return $result;
        } finally {
            if ($dry_run && !empty($temporary_asset_attachments)) {
                $this->cleanup_staged_supporting_assets($temporary_asset_attachments);
            }
        }
    }

    private function supports_batch_import(): bool
    {
        return is_object($this->batch_importer) && method_exists($this->batch_importer, 'process');
    }

    private function current_user_can_import(): bool
    {
        return current_user_can('edit_others_posts') && current_user_can('upload_files');
    }

    private function sanitize_status_mode(string $status_mode): string
    {
        if (!in_array($status_mode, array('frontmatter', 'draft', 'publish'), true)) {
            return 'frontmatter';
        }

        return $status_mode;
    }

    private function sanitize_date_mode(string $date_mode): string
    {
        if (!in_array($date_mode, array('frontmatter', 'current', 'keep_existing'), true)) {
            return 'frontmatter';
        }

        return $date_mode;
    }

    /**
     * @return array{status_mode: string, date_mode: string, allow_update: bool, recover_invalid_frontmatter: bool}
     */
    private function get_form_preferences(): array
    {
        $defaults = array(
            'status_mode' => 'frontmatter',
            'date_mode' => 'frontmatter',
            'allow_update' => false,
            'recover_invalid_frontmatter' => false,
        );

        $preferences = get_user_meta(get_current_user_id(), 'mui_form_preferences', true);
        if (!is_array($preferences)) {
            return $defaults;
        }

        return array(
            'status_mode' => $this->sanitize_status_mode(isset($preferences['status_mode']) ? (string) $preferences['status_mode'] : $defaults['status_mode']),
            'date_mode' => $this->sanitize_date_mode(isset($preferences['date_mode']) ? (string) $preferences['date_mode'] : $defaults['date_mode']),
            'allow_update' => !empty($preferences['allow_update']),
            'recover_invalid_frontmatter' => !empty($preferences['recover_invalid_frontmatter']),
        );
    }

    /**
     * @param array{status_mode: string, date_mode: string, allow_update: bool, recover_invalid_frontmatter: bool} $preferences
     */
    private function save_form_preferences(array $preferences): void
    {
        update_user_meta(
            get_current_user_id(),
            'mui_form_preferences',
            array(
                'status_mode' => $this->sanitize_status_mode($preferences['status_mode']),
                'date_mode' => $this->sanitize_date_mode($preferences['date_mode']),
                'allow_update' => !empty($preferences['allow_update']),
                'recover_invalid_frontmatter' => !empty($preferences['recover_invalid_frontmatter']),
            )
        );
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
                return esc_html__('Dry run found an existing post with the same slug. Enable overwrite to apply changes.', 'markdown-upload-importer');
            }

            return esc_html__('Showing dry run results.', 'markdown-upload-importer');
        }

        if (($result['action'] ?? '') === 'update') {
            $message = esc_html__('Post updated.', 'markdown-upload-importer');
        } elseif (($result['action'] ?? '') === 'create') {
            $message = esc_html__('New post created.', 'markdown-upload-importer');
        } elseif (($result['action'] ?? '') === 'no_change') {
            $message = esc_html__('Skipped saving because there were no changes.', 'markdown-upload-importer');
        } else {
            $message = esc_html__('An error occurred while processing.', 'markdown-upload-importer');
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
            esc_html__('Open post', 'markdown-upload-importer')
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
     * @param array<int, array<string, mixed>> $entries
     */
    private function render_log_entries(array $entries): void
    {
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $level = isset($entry['level']) ? (string) $entry['level'] : 'info';
            $message = isset($entry['message']) ? (string) $entry['message'] : '';
            if ($message === '') {
                continue;
            }

            $label = ucfirst($level);
            $this->render_admin_notice(
                sprintf('<strong>%s:</strong> %s', esc_html($label), esc_html($message)),
                $this->map_log_level_to_notice_type($level),
                array(
                    'additional_classes' => array('inline', 'notice-alt'),
                    'paragraph_wrap' => true,
                )
            );
        }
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
     * @param array<string, mixed> $request_file
     * @param array<int, array<string, mixed>> $cached_uploads
     * @return array<string, mixed>
     */
    private function resolve_uploaded_file(array $request_file, array $cached_uploads, array $selected_attachment): array
    {
        if ($this->has_uploaded_file($request_file)) {
            return $request_file;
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

        $cached_upload = $this->get_cached_markdown_upload($cached_uploads);
        if (empty($cached_upload['path']) || !is_string($cached_upload['path']) || !file_exists($cached_upload['path'])) {
            $this->clear_cached_uploads();
            return array();
        }

        $attachment_id = isset($cached_upload['attachment_id']) ? (int) $cached_upload['attachment_id'] : 0;

        return array(
            'name' => isset($cached_upload['name']) ? (string) $cached_upload['name'] : basename($cached_upload['path']),
            'type' => 'text/markdown',
            'tmp_name' => $cached_upload['path'],
            'error' => UPLOAD_ERR_OK,
            'size' => (int) filesize($cached_upload['path']),
            'is_cached' => true,
            'attachment_id' => $attachment_id,
            'is_existing_attachment' => $attachment_id > 0,
        );
    }

    /**
     * @param array<int, array<string, mixed>> $request_files
     * @param array<int, array<string, mixed>> $cached_uploads
     * @param array<int, array{id?: int, name?: string, path?: string}> $selected_attachments
     * @return array<int, array<string, mixed>>
     */
    private function resolve_uploaded_files(array $request_files, array $cached_uploads, array $selected_attachments): array
    {
        $uploaded_files = array();
        foreach ($request_files as $request_file) {
            if ($this->has_uploaded_file($request_file)) {
                $uploaded_files[] = $request_file;
            }
        }

        if (!empty($uploaded_files)) {
            return $uploaded_files;
        }

        if (!empty($selected_attachments)) {
            $resolved = array();
            foreach ($selected_attachments as $selected_attachment) {
                $resolved_file = $this->resolve_uploaded_file(array(), array(), $selected_attachment);
                if (!empty($resolved_file)) {
                    $resolved[] = $resolved_file;
                }
            }

            return $resolved;
        }

        if (!empty($cached_uploads)) {
            return $cached_uploads;
        }

        $resolved_file = $this->resolve_uploaded_file(array(), array(), array());
        return !empty($resolved_file) ? array($resolved_file) : array();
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
     * @return array<int, array<string, mixed>>
     */
    private function get_cached_uploads(): array
    {
        $cached_uploads = get_user_meta(get_current_user_id(), 'mui_cached_uploads', true);
        if (is_array($cached_uploads) && isset($cached_uploads['files']) && is_array($cached_uploads['files'])) {
            $valid_files = array();
            foreach ($cached_uploads['files'] as $cached_upload) {
                if (
                    is_array($cached_upload)
                    && !empty($cached_upload['path'])
                    && is_string($cached_upload['path'])
                    && file_exists($cached_upload['path'])
                ) {
                    $valid_files[] = $cached_upload;
                }
            }

            if (!empty($valid_files)) {
                return $valid_files;
            }

            delete_user_meta(get_current_user_id(), 'mui_cached_uploads');
            return array();
        }

        $legacy_cached_upload = get_user_meta(get_current_user_id(), 'mui_cached_upload', true);
        if (!is_array($legacy_cached_upload)) {
            return array();
        }

        if (empty($legacy_cached_upload['path']) || !is_string($legacy_cached_upload['path']) || !file_exists($legacy_cached_upload['path'])) {
            delete_user_meta(get_current_user_id(), 'mui_cached_upload');
            return array();
        }

        return array($legacy_cached_upload);
    }

    /**
     * @param array<int, array<string, mixed>> $cached_uploads
     * @return array<string, mixed>
     */
    private function get_cached_markdown_upload(array $cached_uploads): array
    {
        foreach ($cached_uploads as $cached_upload) {
            if (
                is_array($cached_upload)
                && !empty($cached_upload['name'])
                && is_string($cached_upload['name'])
                && $this->is_markdown_filename($cached_upload['name'])
            ) {
                return $cached_upload;
            }
        }

        return array();
    }

    /**
     * @param array<int, array<string, mixed>> $uploaded_files
     */
    private function cache_uploaded_files(array $uploaded_files): void
    {
        $files_to_cache = array();
        foreach ($uploaded_files as $uploaded_file) {
            if ($this->has_uploaded_file($uploaded_file)) {
                $files_to_cache[] = $uploaded_file;
            }
        }

        if (empty($files_to_cache)) {
            return;
        }

        $upload_dir = wp_upload_dir();
        if (!empty($upload_dir['error'])) {
            return;
        }

        $cache_dir = trailingslashit($upload_dir['basedir']) . 'mui-pending/' . wp_generate_password(12, false, false);
        if (!wp_mkdir_p($cache_dir)) {
            return;
        }

        $cached_files = array();
        foreach ($files_to_cache as $uploaded_file) {
            $filename = isset($uploaded_file['name']) ? sanitize_file_name((string) $uploaded_file['name']) : 'upload.bin';
            $cached_path = wp_normalize_path($cache_dir . '/' . wp_unique_filename($cache_dir, $filename));

            if (!file_exists((string) $uploaded_file['tmp_name']) || !is_readable((string) $uploaded_file['tmp_name'])) {
                continue;
            }

            if (!copy((string) $uploaded_file['tmp_name'], $cached_path)) {
                continue;
            }

            $cached_files[] = array(
                'name' => isset($uploaded_file['name']) ? (string) $uploaded_file['name'] : basename($cached_path),
                'type' => isset($uploaded_file['type']) ? (string) $uploaded_file['type'] : '',
                'tmp_name' => $cached_path,
                'path' => $cached_path,
                'error' => UPLOAD_ERR_OK,
                'size' => (int) filesize($cached_path),
                'is_cached' => true,
                'attachment_id' => isset($uploaded_file['attachment_id']) ? (int) $uploaded_file['attachment_id'] : 0,
                'is_existing_attachment' => !empty($uploaded_file['attachment_id']),
            );
        }

        if (empty($cached_files)) {
            return;
        }

        $this->clear_cached_uploads();

        update_user_meta(
            get_current_user_id(),
            'mui_cached_uploads',
            array(
                'files' => $cached_files,
                'updated_at' => current_time('mysql', true),
            )
        );
    }

    private function clear_cached_uploads(): void
    {
        $cached_uploads = array();
        $raw_cached_uploads = get_user_meta(get_current_user_id(), 'mui_cached_uploads', true);
        if (is_array($raw_cached_uploads) && isset($raw_cached_uploads['files']) && is_array($raw_cached_uploads['files'])) {
            $cached_uploads = $raw_cached_uploads['files'];
        } else {
            $legacy_cached_upload = get_user_meta(get_current_user_id(), 'mui_cached_upload', true);
            if (is_array($legacy_cached_upload)) {
                $cached_uploads = array($legacy_cached_upload);
            }
        }

        foreach ($cached_uploads as $cached_upload) {
            if (is_array($cached_upload) && !empty($cached_upload['path']) && is_string($cached_upload['path']) && file_exists($cached_upload['path'])) {
                wp_delete_file($cached_upload['path']);
            }
        }

        delete_user_meta(get_current_user_id(), 'mui_cached_uploads');
        delete_user_meta(get_current_user_id(), 'mui_cached_upload');
    }

    /**
     * @param array<int, array<string, mixed>> $uploaded_files
     * @return array{markdown_files: array<int, array<string, mixed>>, asset_files: array<int, array<string, mixed>>}
     */
    private function split_uploaded_files_by_role(array $uploaded_files): array
    {
        $markdown_files = array();
        $asset_files = array();

        foreach ($uploaded_files as $uploaded_file) {
            $name = isset($uploaded_file['name']) ? (string) $uploaded_file['name'] : '';
            if ($name === '') {
                continue;
            }

            if ($this->is_markdown_filename($name)) {
                $markdown_files[] = $uploaded_file;
                continue;
            }

            if ($this->is_supporting_asset_filename($name)) {
                $asset_files[] = $uploaded_file;
            }
        }

        return array(
            'markdown_files' => $markdown_files,
            'asset_files' => $asset_files,
        );
    }

    private function is_markdown_filename(string $filename): bool
    {
        return strtolower((string) pathinfo($filename, PATHINFO_EXTENSION)) === 'md';
    }

    private function is_supporting_asset_filename(string $filename): bool
    {
        return in_array(
            strtolower((string) pathinfo($filename, PATHINFO_EXTENSION)),
            array('jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg'),
            true
        );
    }

    /**
     * @param array<int, array<string, mixed>> $asset_files
     * @return array<int, int>
     */
    private function stage_supporting_assets(array $asset_files): array
    {
        $attachment_ids = array();

        foreach ($asset_files as $asset_file) {
            $attachment_id = $this->store_supporting_asset($asset_file);
            if ($attachment_id > 0) {
                $attachment_ids[] = $attachment_id;
            }
        }

        return $attachment_ids;
    }

    private function store_supporting_asset(array $asset_file): int
    {
        $tmp_name = isset($asset_file['tmp_name']) ? (string) $asset_file['tmp_name'] : '';
        $name = isset($asset_file['name']) ? (string) $asset_file['name'] : '';
        if ($tmp_name === '' || $name === '' || !$this->is_supporting_asset_filename($name)) {
            return 0;
        }

        if (!file_exists($tmp_name) || !is_readable($tmp_name)) {
            return 0;
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';

        $upload_handler = !empty($asset_file['is_cached']) ? 'wp_handle_sideload' : 'wp_handle_upload';
        $upload = $upload_handler(
            $asset_file,
            array(
                'test_form' => false,
                'test_type' => false,
            )
        );

        if (!is_array($upload) || isset($upload['error']) || empty($upload['file'])) {
            return 0;
        }

        $attachment_id = wp_insert_attachment(
            array(
                'post_mime_type' => isset($upload['type']) ? (string) $upload['type'] : '',
                'post_title' => sanitize_text_field(pathinfo($name, PATHINFO_FILENAME)),
                'post_status' => 'inherit',
            ),
            (string) $upload['file']
        );

        if (is_wp_error($attachment_id) || !$attachment_id) {
            return 0;
        }

        if (function_exists('update_attached_file')) {
            update_attached_file((int) $attachment_id, (string) $upload['file']);
        }

        if (function_exists('wp_generate_attachment_metadata') && function_exists('wp_update_attachment_metadata')) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
            $metadata = wp_generate_attachment_metadata((int) $attachment_id, (string) $upload['file']);
            if (!is_wp_error($metadata) && is_array($metadata)) {
                wp_update_attachment_metadata((int) $attachment_id, $metadata);
            }
        }

        return (int) $attachment_id;
    }

    /**
     * @param array<int, int> $attachment_ids
     */
    private function cleanup_staged_supporting_assets(array $attachment_ids): void
    {
        foreach ($attachment_ids as $attachment_id) {
            if ($attachment_id > 0) {
                wp_delete_attachment($attachment_id, true);
            }
        }
    }

    /**
     * @return array{id?: int, name?: string, path?: string}
     */
    private function get_requested_attachment(int $attachment_id): array
    {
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

    /**
     * @param array<int, int> $attachment_ids
     * @return array<int, array{id?: int, name?: string, path?: string}>
     */
    private function get_requested_attachments(array $attachment_ids): array
    {
        $attachments = array();
        foreach ($attachment_ids as $attachment_id) {
            $attachment = $this->get_requested_attachment($attachment_id);
            if (!empty($attachment)) {
                $attachments[] = $attachment;
            }
        }

        return $attachments;
    }

    /**
     * @param array<int, string> $selected_attachment_names
     */
    private function build_selector_message(array $selected_attachment_names, string $cached_filename, array $cached_uploads = array()): string
    {
        if (!empty($selected_attachment_names)) {
            /* translators: %s: selected Markdown attachment filenames. */
            return sprintf(__('Selected from Media Library: %s', 'markdown-upload-importer'), implode(', ', $selected_attachment_names));
        }

        if ($cached_filename !== '') {
            $asset_count = 0;
            foreach ($cached_uploads as $cached_upload) {
                if (!is_array($cached_upload) || empty($cached_upload['name']) || !is_string($cached_upload['name'])) {
                    continue;
                }

                if (!$this->is_markdown_filename((string) $cached_upload['name'])) {
                    ++$asset_count;
                }
            }

            if ($asset_count > 0) {
                /* translators: 1: cached Markdown filename, 2: number of cached image files. */
                return sprintf(__('Previously loaded: %1$s (+%2$d images)', 'markdown-upload-importer'), $cached_filename, $asset_count);
            }

            /* translators: %s: previously uploaded Markdown filename cached for reuse. */
            return sprintf(__('Previously loaded: %s', 'markdown-upload-importer'), $cached_filename);
        }

        return esc_html__('Open Media Library or drag and drop Markdown and image files here', 'markdown-upload-importer');
    }

    /**
     * @param array<int, array{id?: int, name?: string, path?: string}> $attachments
     * @return array<int, int>
     */
    private function extract_attachment_ids(array $attachments): array
    {
        $ids = array();
        foreach ($attachments as $attachment) {
            if (!empty($attachment['id'])) {
                $ids[] = (int) $attachment['id'];
            }
        }

        return $ids;
    }

    /**
     * @param array<int, array{id?: int, name?: string, path?: string}> $attachments
     * @return array<int, string>
     */
    private function extract_attachment_names(array $attachments): array
    {
        $names = array();
        foreach ($attachments as $attachment) {
            if (!empty($attachment['name'])) {
                $names[] = (string) $attachment['name'];
            }
        }

        return $names;
    }

    /**
     * @param array<string, array{slug?: string, post_id?: int, status?: string}> $translation_targets
     */
    private function format_translation_targets(array $translation_targets): string
    {
        $lines = array();

        foreach ($translation_targets as $language => $target) {
            $slug = isset($target['slug']) ? (string) $target['slug'] : '';
            $post_id = isset($target['post_id']) ? (int) $target['post_id'] : 0;
            $status = isset($target['status']) ? (string) $target['status'] : '';

            if ($status === 'matched_current' && $post_id > 0) {
                /* translators: %d: existing WordPress post ID for the current language. */
                $status_label = sprintf(__('Current language matches existing post #%d', 'markdown-upload-importer'), $post_id);
            } elseif ($status === 'current_pending') {
                $status_label = esc_html__('Current language will be linked after save', 'markdown-upload-importer');
            } elseif ($status === 'matched' && $post_id > 0) {
                /* translators: %d: existing WordPress post ID for a translation target. */
                $status_label = sprintf(__('Existing translation found: post #%d', 'markdown-upload-importer'), $post_id);
            } else {
                $status_label = esc_html__('No matching translation was found yet', 'markdown-upload-importer');
            }

            $lines[] = sprintf('%1$s: %2$s (%3$s)', sanitize_key((string) $language), $slug, $status_label);
        }

        return implode("\n", $lines);
    }

    private function build_unexpected_output_message(string $unexpected_output): string
    {
        $normalized = wp_strip_all_tags($unexpected_output);
        $normalized = preg_replace('/\s+/', ' ', $normalized);
        $normalized = is_string($normalized) ? trim($normalized) : '';

        if ($normalized === '') {
            return __('The server returned unexpected output during import.', 'markdown-upload-importer');
        }

        if (function_exists('mb_substr')) {
            $normalized = mb_substr($normalized, 0, 300);
        } else {
            $normalized = substr($normalized, 0, 300);
        }

        /* translators: %s: sanitized unexpected server output snippet. */
        return sprintf(__('The server returned unexpected output during import: %s', 'markdown-upload-importer'), $normalized);
    }
}
