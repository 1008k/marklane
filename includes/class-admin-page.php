<?php

if (!defined('ABSPATH')) {
    exit;
}

final class MUI_Admin_Page
{
    private MUI_Importer $importer;
    private MUI_Admin_Upload_Helper $upload_helper;
    private MUI_Admin_Result_Renderer $result_renderer;
    /**
     * @var object|null
     */
    private $batch_importer;

    public function __construct(MUI_Importer $importer, $batch_importer = null)
    {
        $this->importer = $importer;
        $this->batch_importer = $batch_importer;
        $this->upload_helper = new MUI_Admin_Upload_Helper();
        $this->result_renderer = new MUI_Admin_Result_Renderer();
    }

    public function register(): void
    {
        add_action('admin_menu', array($this, 'register_page'));
        add_action('wp_ajax_mui_import_markdown', array($this, 'handle_ajax_import'));
    }

    public function register_page(): void
    {
        $page_title = $this->get_page_title();

        add_management_page(
            $page_title,
            $page_title,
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
        $cached_uploads = $this->upload_helper->get_cached_uploads();
        $cached_upload = $this->upload_helper->get_cached_markdown_upload($cached_uploads);
        $selected_attachments = array();

        if ($request->is_import_submission()) {
            check_admin_referer('mui_import_markdown', 'mui_nonce');
            $result = $this->process_import_request($request);
            $preferences = $this->get_form_preferences();
            $status_mode = $preferences['status_mode'];
            $date_mode = $preferences['date_mode'];
            $allow_update = $preferences['allow_update'];
            $recover_invalid_frontmatter = $preferences['recover_invalid_frontmatter'];
            $cached_uploads = $this->upload_helper->get_cached_uploads();
            $cached_upload = $this->upload_helper->get_cached_markdown_upload($cached_uploads);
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
            'mediaTitle' => __('Select Markdown and images', 'markdown-upload-importer'),
            'mediaButton' => $batch_import_enabled ? __('Use selected files', 'markdown-upload-importer') : __('Use selected file', 'markdown-upload-importer'),
            'invalidFileAlert' => __('Please include at least one `.md` file.', 'markdown-upload-importer'),
            'processing' => __('Processing import...', 'markdown-upload-importer'),
            'processingHint' => __('The preview and execution log will appear below when the import finishes.', 'markdown-upload-importer'),
            'requestFailed' => __('The import request failed. Please try again.', 'markdown-upload-importer'),
            'resultsHeading' => __('Results', 'markdown-upload-importer'),
        );
        ?>
        <div class="wrap">
            <h1><?php echo esc_html($this->get_page_title()); ?></h1>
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

                .mui-label-with-help {
                    display: inline-flex;
                    align-items: center;
                    gap: 6px;
                }

                .mui-help-tip {
                    position: relative;
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    width: 18px;
                    height: 18px;
                    padding: 0;
                    border: 0;
                    background: transparent;
                    color: #646970;
                    cursor: help;
                    vertical-align: middle;
                }

                .mui-help-tip:hover,
                .mui-help-tip:focus-visible {
                    color: #2271b1;
                    outline: none;
                }

                .mui-help-tip .dashicons {
                    width: 18px;
                    height: 18px;
                    font-size: 18px;
                }

                .mui-help-tip::after {
                    content: attr(data-tooltip);
                    position: absolute;
                    left: 50%;
                    bottom: calc(100% + 8px);
                    transform: translateX(-50%);
                    z-index: 20;
                    display: none;
                    min-width: 220px;
                    max-width: 320px;
                    padding: 8px 10px;
                    border-radius: 4px;
                    background: #1d2327;
                    color: #fff;
                    font-size: 12px;
                    line-height: 1.5;
                    text-align: left;
                    white-space: normal;
                    box-shadow: 0 3px 12px rgba(0, 0, 0, 0.18);
                }

                .mui-help-tip::before {
                    content: "";
                    position: absolute;
                    left: 50%;
                    bottom: 100%;
                    transform: translateX(-50%);
                    display: none;
                    border: 6px solid transparent;
                    border-top-color: #1d2327;
                }

                .mui-help-tip:hover::after,
                .mui-help-tip:hover::before,
                .mui-help-tip:focus-visible::after,
                .mui-help-tip:focus-visible::before {
                    display: block;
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
                            <th scope="row">
                                <span class="mui-label-with-help">
                                    <label for="mui_markdown_file"><?php echo esc_html__('Markdown and images', 'markdown-upload-importer'); ?></label>
                                    <?php
                                    $markdown_images_help_tip = $this->render_help_tip(
                                        __('Drag and drop one or more Markdown files together with related images. Supporting images are uploaded to Media Library as flat files, so folder paths such as images/foo.jpg are not preserved.', 'markdown-upload-importer')
                                    );
                                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Help tip markup is escaped in render_help_tip().
                                    echo $markdown_images_help_tip;
                                    ?>
                                </span>
                            </th>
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
                                        name="mui_markdown_file[]"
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
                                <label class="mui-label-with-help">
                                    <input type="checkbox" name="mui_allow_update" value="1" <?php checked($allow_update); ?>>
                                    <span><?php echo esc_html__('Enable overwrite', 'markdown-upload-importer'); ?></span>
                                    <?php
                                    $allow_update_help_tip = $this->render_help_tip(
                                        __('If a post with the same slug is found, update that post instead of stopping with an error.', 'markdown-upload-importer')
                                    );
                                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Help tip markup is escaped in render_help_tip().
                                    echo $allow_update_help_tip;
                                    ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__('Ignore invalid frontmatter', 'markdown-upload-importer'); ?></th>
                            <td>
                                <label class="mui-label-with-help">
                                    <input type="checkbox" name="mui_recover_invalid_frontmatter" value="1" <?php checked($recover_invalid_frontmatter); ?>>
                                    <span><?php echo esc_html__('Ignore invalid frontmatter values', 'markdown-upload-importer'); ?></span>
                                    <?php
                                    $recover_frontmatter_help_tip = $this->render_help_tip(
                                        __('If some frontmatter values are invalid, ignore only those keys and keep the valid ones. If the YAML block itself is invalid, import the Markdown body using the filename and first H1. Post status and date follow the selected import options.', 'markdown-upload-importer')
                                    );
                                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Help tip markup is escaped in render_help_tip().
                                    echo $recover_frontmatter_help_tip;
                                    ?>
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
                    echo $this->result_renderer->render_results_markup($result); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is escaped in render_results_markup().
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
                        multiple: batchImportEnabled ? 'add' : false,
                        library: {
                            type: ['text/plain', 'text/markdown', 'text/x-markdown', 'image'],
                        },
                    });

                    mediaFrame.on('select', () => {
                        const selection = mediaFrame.state().get('selection').toJSON();
                        const attachments = selection
                            .map((attachment) => ({
                                id: attachment.id,
                                name: attachment.filename || attachment.title || '',
                            }))
                            .filter((attachment) => attachment.name && /\.(md|jpe?g|png|gif|webp|avif|svg)$/i.test(attachment.name));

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
            $html = $this->result_renderer->render_results_markup($result);
            $unexpected_output = trim((string) ob_get_clean());

            if ($unexpected_output !== '') {
                $html = $this->result_renderer->render_results_markup(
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
                                'message' => $this->result_renderer->build_unexpected_output_message($unexpected_output),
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

        $cached_uploads = $this->upload_helper->get_cached_uploads();
        $selected_attachments = $this->get_requested_attachments($request->get_attachment_ids());
        $request_files = $request->get_uploaded_files();

        if (!empty($request_files)) {
            $this->upload_helper->cache_uploaded_files($request_files);
            $cached_uploads = $this->upload_helper->get_cached_uploads();
        }

        $uploaded_files = $this->resolve_uploaded_files($request_files, $cached_uploads, $selected_attachments);
        $split_files = $this->upload_helper->split_uploaded_files_by_role($uploaded_files);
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
                $temporary_asset_attachments = $this->upload_helper->stage_supporting_assets($asset_files);
            }

            if (count($markdown_files) <= 1) {
                $result = $this->importer->process(
                    !empty($markdown_files) ? $markdown_files[0] : array(),
                    $options
                );

                if (!empty($result['success']) && empty($result['dry_run'])) {
                    $this->upload_helper->clear_cached_uploads();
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
                $this->upload_helper->clear_cached_uploads();
            }

            return $result;
        } finally {
            if ($dry_run && !empty($temporary_asset_attachments)) {
                $this->upload_helper->cleanup_staged_supporting_assets($temporary_asset_attachments);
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

    private function get_page_title(): string
    {
        return function_exists('mui_is_pro_build') && mui_is_pro_build()
            ? 'Markdown Upload Importer Pro'
            : 'Markdown Upload Importer';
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

    private function render_help_tip(string $text): string
    {
        $safe_text = esc_attr($text);

        return sprintf(
            '<button type="button" class="mui-help-tip" aria-label="%1$s" data-tooltip="%1$s"><span class="dashicons dashicons-editor-help" aria-hidden="true"></span></button>',
            $safe_text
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

        $cached_upload = $this->upload_helper->get_cached_markdown_upload($cached_uploads);
        if (empty($cached_upload['path']) || !is_string($cached_upload['path']) || !file_exists($cached_upload['path'])) {
            $this->upload_helper->clear_cached_uploads();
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
        return $this->upload_helper->has_uploaded_file($uploaded_file);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function get_cached_uploads(): array
    {
        return $this->upload_helper->get_cached_uploads();
    }

    /**
     * @param array<int, array<string, mixed>> $cached_uploads
     * @return array<string, mixed>
     */
    private function get_cached_markdown_upload(array $cached_uploads): array
    {
        return $this->upload_helper->get_cached_markdown_upload($cached_uploads);
    }

    /**
     * @param array<int, array<string, mixed>> $uploaded_files
     */
    private function cache_uploaded_files(array $uploaded_files): void
    {
        $this->upload_helper->cache_uploaded_files($uploaded_files);
    }

    private function clear_cached_uploads(): void
    {
        $this->upload_helper->clear_cached_uploads();
    }

    /**
     * @param array<int, array<string, mixed>> $uploaded_files
     * @return array{markdown_files: array<int, array<string, mixed>>, asset_files: array<int, array<string, mixed>>}
     */
    private function split_uploaded_files_by_role(array $uploaded_files): array
    {
        return $this->upload_helper->split_uploaded_files_by_role($uploaded_files);
    }

    private function is_markdown_filename(string $filename): bool
    {
        return $this->upload_helper->is_markdown_filename($filename);
    }

    /**
     * @param array<int, array<string, mixed>> $asset_files
     * @return array<int, int>
     */
    private function stage_supporting_assets(array $asset_files): array
    {
        return $this->upload_helper->stage_supporting_assets($asset_files);
    }

    /**
     * @param array<int, int> $attachment_ids
     */
    private function cleanup_staged_supporting_assets(array $attachment_ids): void
    {
        $this->upload_helper->cleanup_staged_supporting_assets($attachment_ids);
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
        if (
            !$this->upload_helper->is_markdown_filename($name)
            && !$this->upload_helper->is_supporting_asset_filename($name)
        ) {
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
            /* translators: %s: selected attachment filenames from Media Library. */
            return sprintf(__('Selected from Media Library: %s', 'markdown-upload-importer'), implode(', ', $selected_attachment_names));
        }

        if ($cached_filename !== '') {
            $asset_count = 0;
            $asset_count = $this->upload_helper->count_supporting_assets($cached_uploads);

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

}
