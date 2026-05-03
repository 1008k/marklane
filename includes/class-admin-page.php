<?php

if (!defined('ABSPATH')) {
    exit;
}

class Marklane_Admin_Page
{
    private const PAGE_SLUG = 'marklane';
    private const PAGE_HOOK_SUFFIX = 'tools_page_marklane';
    private const STYLE_HANDLE = 'marklane-admin-page';
    private const SCRIPT_HANDLE = 'marklane-admin-page';

    protected Marklane_Importer $importer;
    private Marklane_Admin_Upload_Helper $upload_helper;
    private Marklane_Admin_Result_Renderer $result_renderer;

    public function __construct(Marklane_Importer $importer)
    {
        $this->importer = $importer;
        $this->upload_helper = new Marklane_Admin_Upload_Helper();
        $this->result_renderer = new Marklane_Admin_Result_Renderer();
    }

    public function register(): void
    {
        add_action('admin_menu', array($this, 'register_page'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('wp_ajax_' . $this->get_ajax_action(), array($this, 'handle_ajax_import'));
    }

    public function register_page(): void
    {
        $page_title = $this->get_page_title();

        add_management_page(
            $page_title,
            $page_title,
            'edit_others_posts',
            self::PAGE_SLUG,
            array($this, 'render_page')
        );
    }

    public function enqueue_assets(string $hook_suffix): void
    {
        if ($hook_suffix !== self::PAGE_HOOK_SUFFIX) {
            return;
        }

        $style_path = MARKLANE_PLUGIN_PATH . 'assets/admin-page.css';
        $script_path = MARKLANE_PLUGIN_PATH . 'assets/admin-page.js';

        wp_enqueue_style(
            self::STYLE_HANDLE,
            MARKLANE_PLUGIN_URL . 'assets/admin-page.css',
            array('dashicons'),
            file_exists($style_path) ? (string) filemtime($style_path) : false
        );

        wp_enqueue_script(
            self::SCRIPT_HANDLE,
            MARKLANE_PLUGIN_URL . 'assets/admin-page.js',
            array(),
            file_exists($script_path) ? (string) filemtime($script_path) : false,
            true
        );
    }

    public function render_page(): void
    {
        if (!$this->current_user_can_import()) {
            wp_die($this->translate_and_escape_html('You do not have permission to access this page.'));
        }

        wp_enqueue_media();
        $is_custom_processor_active = $this->is_custom_processor_active();

        $request = new Marklane_Admin_Request();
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
            check_admin_referer($this->get_nonce_action(), 'marklane_nonce');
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
        $script_i18n = array(
            'selectPrompt' => $is_custom_processor_active
                ? $this->translate('Open Media Library or drag and drop Markdown files with related images here')
                : $this->translate('Open Media Library or drag and drop one Markdown file with related images here'),
            'selectedLabel' => $this->translate('Selected:'),
            'selectedMediaLabel' => $this->translate('Selected from Media Library:'),
            'mediaTitle' => $is_custom_processor_active
                ? $this->translate('Select Markdown files and images')
                : $this->translate('Select Markdown and images'),
            'mediaButton' => $is_custom_processor_active
                ? $this->translate('Use selected files')
                : $this->translate('Use selected file'),
            'invalidFileAlert' => $this->translate('Please include at least one `.md` file.'),
            'processing' => $this->translate('Processing import...'),
            'processingHint' => $this->translate('The preview and execution log will appear below when the import finishes.'),
            'requestFailed' => $this->translate('The import request failed. Please try again.'),
            'resultsHeading' => $this->translate('Results'),
        );

        wp_add_inline_script(
            self::SCRIPT_HANDLE,
            'window.marklaneAdminPage = ' . wp_json_encode(
                array(
                    'i18n' => $script_i18n,
                    'ajaxUrl' => admin_url('admin-ajax.php'),
                    'ajaxAction' => $this->get_ajax_action(),
                    'isCustomProcessorActive' => $is_custom_processor_active,
                ),
                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
            ) . ';',
            'before'
        );
        ?>
        <div class="wrap">
            <h1><?php echo esc_html($this->get_page_title()); ?></h1>
            <p><?php echo esc_html($this->get_page_intro_text()); ?></p>

            <?php if (!empty($missing_dependencies)) : ?>
                <div class="notice notice-error">
                    <p>
                        <?php
                        /* translators: %s: comma-separated missing PHP dependency list. */
                        echo esc_html(sprintf($this->translate('Missing dependencies: %s. Run `composer install` in the plugin directory.'), implode(', ', $missing_dependencies)));
                        ?>
                    </p>
                </div>
            <?php endif; ?>

            <div class="marklane-admin-layout">
                <div class="marklane-admin-main">
                    <form method="post" enctype="multipart/form-data" id="marklane-import-form">
                        <?php wp_nonce_field($this->get_nonce_action(), 'marklane_nonce'); ?>
                        <table class="form-table" role="presentation">
                            <tbody>
                                <tr>
                                    <th scope="row">
                                        <span class="marklane-label-with-help">
                                            <label for="marklane_markdown_file"><?php echo esc_html($is_custom_processor_active ? $this->translate('Markdown files and images') : $this->translate('Markdown and images')); ?></label>
                                            <?php
                                            $markdown_images_help_tip = $this->render_help_tip(
                                                $is_custom_processor_active
                                                    ? $this->translate('Drag and drop one or more Markdown files together with related images. Supporting images are uploaded to Media Library as flat files, so folder paths such as images/foo.jpg are not preserved.')
                                                    : $this->translate('Drag and drop one Markdown file together with related images. Supporting images are uploaded to Media Library as flat files, so folder paths such as images/foo.jpg are not preserved.')
                                            );
                                            echo $markdown_images_help_tip; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Help tip markup is escaped in render_help_tip().
                                            ?>
                                        </span>
                                    </th>
                                    <td>
                                        <div id="marklane-dropzone" style="border:2px dashed #8c8f94; border-radius:8px; padding:24px; text-align:center; background:#fff; max-width:640px;">
                                            <p style="margin:0 0 8px; font-weight:600;"><?php echo esc_html($is_custom_processor_active ? $this->translate('Drag and drop Markdown files and any related images here') : $this->translate('Drag and drop one Markdown file and any related images here')); ?></p>
                                            <p id="marklane-dropzone-filename" data-default-message="<?php echo esc_attr($dropzone_message); ?>" style="margin:0 0 12px; color:#50575e;"><?php echo esc_html($dropzone_message); ?></p>
                                            <button type="button" class="button" id="marklane-select-file"><?php echo $this->translate_and_escape_html('Open Media Library'); ?></button>
                                            <input type="hidden" id="marklane_attachment_ids" name="marklane_attachment_ids" value="<?php echo esc_attr(implode(',', array_map('strval', $selected_attachment_ids))); ?>">
                                            <input type="hidden" id="marklane_execution_mode" name="marklane_execution_mode" value="import">
                                            <input
                                                type="file"
                                                id="marklane_markdown_file"
                                                name="marklane_markdown_file[]"
                                                accept=".md,text/markdown,text/plain,.jpg,.jpeg,.png,.gif,.webp,.avif"
                                                <?php echo $is_custom_processor_active ? 'multiple' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static attribute string. ?>
                                                style="position:absolute; left:-9999px; width:1px; height:1px; overflow:hidden;"
                                            >
                                        </div>
                                        <p class="description" style="max-width:640px;">
                                            <?php if (!empty($selected_attachment_names)) : ?>
                                                <?php echo esc_html($is_custom_processor_active ? $this->translate('Using the Markdown files selected from the Media Library. To switch files, click the button again or drag and drop new files.') : $this->translate('Using the Markdown file selected from the Media Library. To switch files, click the button again or drag and drop a new file.')); ?>
                                            <?php elseif ($cached_filename !== '') : ?>
                                                <?php echo $this->translate_and_escape_html('You can reuse these files after a dry run. To switch files, drag and drop new files or choose another file.'); ?>
                                            <?php else : ?>
                                                <?php echo esc_html($is_custom_processor_active ? $this->translate('Select existing Markdown files from the Media Library or drag and drop Markdown with related images.') : $this->translate('Select an existing Markdown file from the Media Library or drag and drop one Markdown file with related images.')); ?>
                                            <?php endif; ?>
                                        </p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><label for="marklane_status_mode"><?php echo $this->translate_and_escape_html('Post status'); ?></label></th>
                                    <td>
                                        <select id="marklane_status_mode" name="marklane_status_mode">
                                            <option value="frontmatter" <?php selected($status_mode, 'frontmatter'); ?>><?php echo $this->translate_and_escape_html('Use value from frontmatter'); ?></option>
                                            <option value="draft" <?php selected($status_mode, 'draft'); ?>>draft</option>
                                            <option value="publish" <?php selected($status_mode, 'publish'); ?>>publish</option>
                                        </select>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><label for="marklane_date_mode"><?php echo $this->translate_and_escape_html('Post date'); ?></label></th>
                                    <td>
                                        <select id="marklane_date_mode" name="marklane_date_mode">
                                            <option value="frontmatter" <?php selected($date_mode, 'frontmatter'); ?>><?php echo $this->translate_and_escape_html('Use value from frontmatter'); ?></option>
                                            <option value="current" <?php selected($date_mode, 'current'); ?>><?php echo $this->translate_and_escape_html('Use current time'); ?></option>
                                            <option value="keep_existing" <?php selected($date_mode, 'keep_existing'); ?>><?php echo $this->translate_and_escape_html('Keep existing date on update'); ?></option>
                                        </select>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><?php echo esc_html($is_custom_processor_active ? $this->translate('Overwrite existing posts') : $this->translate('Overwrite existing post')); ?></th>
                                    <td>
                                        <label class="marklane-label-with-help">
                                            <input type="checkbox" name="marklane_allow_update" value="1" <?php checked($allow_update); ?>>
                                            <span><?php echo $this->translate_and_escape_html('Enable overwrite'); ?></span>
                                            <?php
                                            $allow_update_help_tip = $this->render_help_tip(
                                                $this->translate('If a post with the same slug is found, update that post instead of stopping with an error.')
                                            );
                                            echo $allow_update_help_tip; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Help tip markup is escaped in render_help_tip().
                                            ?>
                                        </label>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><?php echo $this->translate_and_escape_html('Ignore invalid frontmatter'); ?></th>
                                    <td>
                                        <label class="marklane-label-with-help">
                                            <input type="checkbox" name="marklane_recover_invalid_frontmatter" value="1" <?php checked($recover_invalid_frontmatter); ?>>
                                            <span><?php echo $this->translate_and_escape_html('Ignore invalid frontmatter values'); ?></span>
                                            <?php
                                            $recover_frontmatter_help_tip = $this->render_help_tip(
                                                $this->translate('If some frontmatter values are invalid, ignore only those keys and keep the valid ones. If the YAML block itself is invalid, import the Markdown body using the filename and first H1. Post status and date follow the selected import options.')
                                            );
                                            echo $recover_frontmatter_help_tip; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Help tip markup is escaped in render_help_tip().
                                            ?>
                                        </label>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <div style="display:flex; align-items:center; gap:12px;">
                            <?php submit_button($this->translate('Dry Run'), 'secondary', 'marklane_submit_dry_run', false); ?>
                            <?php submit_button($this->translate('Import'), 'primary', 'marklane_submit_import', false); ?>
                            <span id="marklane-submit-spinner" class="spinner" aria-hidden="true"></span>
                            <span id="marklane-submit-status" style="color:#50575e;"></span>
                        </div>
                    </form>

                    <div id="marklane-results-container" aria-live="polite">
                        <?php
                        if (is_array($result)) {
                            echo $this->result_renderer->render_results_markup($result); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is escaped in render_results_markup().
                        }
                        ?>
                    </div>
                </div>

                <aside class="marklane-admin-sidebar" aria-label="<?php echo $this->translate_and_escape_attr('Helpful links'); ?>">
                    <?php echo $this->render_sidebar_cards(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is escaped in render_sidebar_cards(). ?>
                </aside>
            </div>
        </div>
        <?php
    }

    public function handle_ajax_import(): void
    {
        ob_start();

        if (!$this->current_user_can_import()) {
            ob_end_clean();
            wp_send_json_error(
                array(
                    'message' => $this->translate('You do not have permission to run the import.'),
                ),
                403
            );
        }

        $request = new Marklane_Admin_Request();
        if (!$request->is_import_submission()) {
            ob_end_clean();
            wp_send_json_error(
                array(
                    'message' => $this->translate('Invalid import request.'),
                ),
                400
            );
        }

        try {
            check_ajax_referer($this->get_nonce_action(), 'marklane_nonce');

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
    protected function process_import_request(Marklane_Admin_Request $request): array
    {
        $status_mode = $request->get_status_mode();
        $date_mode = $request->get_date_mode();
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

            $result = $this->process_markdown_files($markdown_files, $options);

            if (!empty($result['success']) && empty($result['dry_run'])) {
                $this->upload_helper->clear_cached_uploads();
            }

            return $result;
        } finally {
            if ($dry_run && !empty($temporary_asset_attachments)) {
                $this->upload_helper->cleanup_staged_supporting_assets($temporary_asset_attachments);
            }
        }
    }

    protected function current_user_can_import(): bool
    {
        return current_user_can('edit_others_posts') && current_user_can('upload_files');
    }

    protected function get_page_title(): string
    {
        return 'Marklane';
    }

    protected function get_page_intro_text(): string
    {
        return $this->translate('Import Markdown and YAML frontmatter into existing WordPress posts.');
    }

    protected function get_text_domain(): string
    {
        return 'marklane';
    }

    protected function get_ajax_action(): string
    {
        return 'marklane_import_markdown';
    }

    protected function get_nonce_action(): string
    {
        return 'marklane_import_markdown';
    }

    protected function is_custom_processor_active(): bool
    {
        return false;
    }

    /**
     * @param array<int, array<string, mixed>> $markdown_files
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    protected function process_markdown_files(array $markdown_files, array $options): array
    {
        if (count($markdown_files) > 1) {
            $markdown_files = array_slice($markdown_files, 0, 1);
        }

        return $this->importer->process(
            !empty($markdown_files) ? $markdown_files[0] : array(),
            $options
        );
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

        $preferences = get_user_meta(get_current_user_id(), 'marklane_form_preferences', true);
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
            'marklane_form_preferences',
            array(
                'status_mode' => $this->sanitize_status_mode($preferences['status_mode']),
                'date_mode' => $this->sanitize_date_mode($preferences['date_mode']),
                'allow_update' => !empty($preferences['allow_update']),
                'recover_invalid_frontmatter' => !empty($preferences['recover_invalid_frontmatter']),
            )
        );
    }

    protected function render_help_tip(string $text): string
    {
        $safe_text = esc_attr($text);

        return sprintf(
            '<button type="button" class="marklane-help-tip" aria-label="%1$s" data-tooltip="%1$s"><span class="dashicons dashicons-editor-help" aria-hidden="true"></span></button>',
            $safe_text
        );
    }

    protected function render_sidebar_cards(): string
    {
        $sections = array(
            array(
                'title' => $this->translate('Official site'),
                'description' => $this->translate('Open the product page for release notes, documentation, and feature overview.'),
                'url' => 'https://happas.jp/marklane/',
                'label' => $this->translate('Visit happas.jp'),
            ),
            array(
                'title' => $this->translate('YAML frontmatter example'),
                'description' => $this->translate('See the frontmatter sample and field notes before importing Markdown files.'),
                'url' => 'https://happas.jp/en/marklane/#yaml-frontmatter-example',
                'label' => $this->translate('Open sample'),
            ),
            array(
                'title' => $this->translate('Share feedback'),
                'description' => $this->translate('If the plugin helps your workflow, feedback on WordPress.org is appreciated.'),
                'url' => 'https://wordpress.org/support/plugin/marklane/reviews/',
                'label' => $this->translate('Open reviews'),
            ),
        );

        $markup = '<section class="marklane-side-card">';
        foreach ($sections as $index => $section) {
            if ($index > 0) {
                $markup .= '<hr class="marklane-side-card__divider">';
            }

            $markup .= sprintf(
                '<div class="marklane-side-card__section"><h2>%1$s</h2><p>%2$s</p><p><a class="button button-secondary" href="%3$s" target="_blank" rel="noopener noreferrer">%4$s</a></p></div>',
                esc_html($section['title']),
                esc_html($section['description']),
                esc_url($section['url']),
                esc_html($section['label'])
            );
        }
        $markup .= '</section>';

        return $markup;
    }

    /**
     * @param array<string, mixed> $request_file
     * @param array<int, array<string, mixed>> $cached_uploads
     * @return array<string, mixed>
     */
    private function resolve_uploaded_file(array $request_file, array $cached_uploads, array $selected_attachment): array
    {
        if ($this->upload_helper->has_uploaded_file($request_file)) {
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
            if ($this->upload_helper->has_uploaded_file($request_file)) {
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
            return sprintf($this->translate('Selected from Media Library: %s'), implode(', ', $selected_attachment_names));
        }

        if ($cached_filename !== '') {
            $asset_count = $this->upload_helper->count_supporting_assets($cached_uploads);

            if ($asset_count > 0) {
                /* translators: 1: cached Markdown filename, 2: number of cached image files. */
                return sprintf($this->translate('Previously loaded: %1$s (+%2$d images)'), $cached_filename, $asset_count);
            }

            /* translators: %s: previously uploaded Markdown filename cached for reuse. */
            return sprintf($this->translate('Previously loaded: %s'), $cached_filename);
        }

        return $this->translate('Open Media Library or drag and drop Markdown and image files here');
    }

    protected function translate(string $marklane_text, ?string $marklane_pro_text = null): string
    {
        if ($this->get_text_domain() === 'marklane-pro') {
            return __($marklane_pro_text ?? $marklane_text, 'marklane-pro');
        }

        return __($marklane_text, 'marklane');
    }

    protected function translate_and_escape_html(string $marklane_text, ?string $marklane_pro_text = null): string
    {
        return esc_html($this->translate($marklane_text, $marklane_pro_text));
    }

    protected function translate_and_escape_attr(string $marklane_text, ?string $marklane_pro_text = null): string
    {
        return esc_attr($this->translate($marklane_text, $marklane_pro_text));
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
