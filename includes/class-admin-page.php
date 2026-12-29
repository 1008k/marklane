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
    private Marklane_Capability_Guard $capability_guard;

    public function __construct(Marklane_Importer $importer, ?Marklane_Capability_Guard $capability_guard = null)
    {
        $this->importer = $importer;
        $this->upload_helper = new Marklane_Admin_Upload_Helper();
        $this->result_renderer = new Marklane_Admin_Result_Renderer();
        $this->capability_guard = $capability_guard ?? new Marklane_Capability_Guard();
    }

    public function register(): void
    {
        add_action('admin_menu', array($this, 'register_page'));
        add_filter('plugin_action_links_' . plugin_basename(MARKLANE_PLUGIN_PATH . 'marklane.php'), array($this, 'add_open_link'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('wp_ajax_' . $this->get_ajax_action(), array($this, 'handle_ajax_import'));
        add_action('wp_ajax_' . $this->get_clear_cache_action(), array($this, 'handle_ajax_clear_cache'));
    }

    public function add_open_link(array $links): array
    {
        if ($this->current_user_can_import()) {
            $url = admin_url('tools.php?page=' . self::PAGE_SLUG);
            array_unshift($links, '<a href="' . esc_url($url) . '">' . esc_html__('Open', 'marklane') . '</a>');
        }

        return $links;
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
            array('accordion'),
            file_exists($script_path) ? (string) filemtime($script_path) : false,
            true
        );
    }

    public function render_page(): void
    {
        if (!$this->current_user_can_import()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'marklane'));
        }

        $request = new Marklane_Admin_Request();
        $settings_saved = false;
        if ($this->is_settings_submission()) {
            check_admin_referer($this->get_nonce_action(), 'marklane_nonce');
            $this->save_form_preferences(
                array(
                    'status_mode' => $request->get_status_mode(),
                    'date_mode' => $request->get_date_mode(),
                    'allow_update' => $request->allow_update(),
                    'recover_invalid_frontmatter' => $request->recover_invalid_frontmatter(),
                )
            );
            Marklane_Mermaid_Integration::update_enabled(!empty($_POST['marklane_enable_mermaid']));
            Marklane_Extended_Markdown_Integration::update_enabled(!empty($_POST['marklane_enable_extended_markdown']));
            Marklane_Math_Integration::update_enabled(!empty($_POST['marklane_enable_math']));
            if (current_user_can('manage_options')) {
                Marklane_Link_Cards::update_enabled(!empty($_POST['marklane_enable_link_cards']));
            }
            $settings_saved = true;
        }

        wp_enqueue_media();
        wp_enqueue_script('accordion');
        $is_custom_processor_active = $this->is_custom_processor_active();

        $result = null;
        $preferences = $this->get_form_preferences();
        $status_mode = $preferences['status_mode'];
        $date_mode = $preferences['date_mode'];
        $allow_update = $preferences['allow_update'];
        $recover_invalid_frontmatter = $preferences['recover_invalid_frontmatter'];
        $mermaid_enabled = Marklane_Mermaid_Integration::is_enabled();
        $extended_markdown_enabled = Marklane_Extended_Markdown_Integration::is_enabled();
        $math_enabled = Marklane_Math_Integration::is_enabled();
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
            $mermaid_enabled = Marklane_Mermaid_Integration::is_enabled();
            $extended_markdown_enabled = Marklane_Extended_Markdown_Integration::is_enabled();
            $math_enabled = Marklane_Math_Integration::is_enabled();
            $cached_uploads = $this->upload_helper->get_cached_uploads();
            $cached_upload = $this->upload_helper->get_cached_markdown_upload($cached_uploads);
            $selected_attachments = $this->get_requested_attachments($request->get_attachment_ids());
        }

        $link_cards_enabled = Marklane_Link_Cards::is_enabled();
        $missing_dependencies = $this->importer->get_missing_dependencies();
        $selected_attachment_ids = $this->extract_attachment_ids($selected_attachments);
        $selected_attachment_names = $this->extract_attachment_names($selected_attachments);
        $cached_filename = isset($cached_upload['name']) ? (string) $cached_upload['name'] : '';
        $dropzone_message = $this->build_selector_message($selected_attachment_names, $cached_filename, $cached_uploads);
        $max_file_uploads = $this->get_max_file_uploads();
        ?>
        <div class="wrap">
            <h1><?php echo esc_html($this->get_page_title()); ?></h1>

            <?php if ($settings_saved) : ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php echo esc_html__('Settings saved.', 'marklane'); ?></p>
                </div>
            <?php endif; ?>

            <?php if (!empty($missing_dependencies)) : ?>
                <div class="notice notice-error">
                    <p>
                        <?php
                        /* translators: %s: comma-separated missing PHP dependency list. */
                        echo esc_html(sprintf(__('Missing dependencies: %s. Run `composer install` in the plugin directory.', 'marklane'), implode(', ', $missing_dependencies)));
                        ?>
                    </p>
                </div>
            <?php endif; ?>

            <div class="marklane-admin-layout">
                <div class="marklane-admin-main">
                    <form
                        method="post"
                        enctype="multipart/form-data"
                        id="marklane-import-form"
                        data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
                        data-ajax-action="<?php echo esc_attr($this->get_ajax_action()); ?>"
                        data-clear-cache-action="<?php echo esc_attr($this->get_clear_cache_action()); ?>"
                        data-custom-processor-active="<?php echo $is_custom_processor_active ? '1' : '0'; ?>"
                        data-select-prompt="<?php echo esc_attr(__('No files selected', 'marklane')); ?>"
                        data-selected-label="<?php echo esc_attr__('Selected:', 'marklane'); ?>"
                        data-selected-media-label="<?php echo esc_attr__('Selected from Media Library:', 'marklane'); ?>"
                        data-media-title="<?php echo esc_attr($is_custom_processor_active ? __('Select Markdown files and images', 'marklane') : __('Select Markdown and images', 'marklane')); ?>"
                        data-media-button="<?php echo esc_attr__('Confirm selection', 'marklane'); ?>"
                        data-invalid-file-alert="<?php echo esc_attr__('Please include at least one `.md` file.', 'marklane'); ?>"
                        data-processing="<?php echo esc_attr__('Processing…', 'marklane'); ?>"
                        data-processing-hint="<?php echo esc_attr__('Results will appear below when processing is complete.', 'marklane'); ?>"
                        data-request-failed="<?php echo esc_attr__('The import request failed. Please try again.', 'marklane'); ?>"
                        data-results-heading="<?php echo esc_attr__('Results', 'marklane'); ?>"
                        data-max-file-uploads="<?php echo esc_attr((string) $max_file_uploads); ?>"
                        data-upload-limit-error="<?php /* translators: 1: selected file count, 2: maximum allowed file count. */ echo esc_attr__('You selected %1$d files. Reduce the selection to %2$d files or fewer.', 'marklane'); ?>"
                    >
                        <?php wp_nonce_field($this->get_nonce_action(), 'marklane_nonce'); ?>
                        <table class="form-table" role="presentation">
                            <tbody>
                                <tr>
                                    <th scope="row">
                                        <span class="marklane-label-with-help">
                                            <label for="marklane_markdown_file"><?php echo esc_html($is_custom_processor_active ? __('Markdown files and images', 'marklane') : __('Markdown and images', 'marklane')); ?></label>
                                            <?php
                                            $markdown_images_help_tip = $this->render_help_tip(
                                                __('Local Markdown files are not saved to the Media Library. Markdown uploaded through the Media Library and related images are saved. Image folder paths are not preserved.', 'marklane')
                                            );
                                            echo $markdown_images_help_tip; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Help tip markup is escaped in render_help_tip().
                                            ?>
                                        </span>
                                    </th>
                                    <td>
                                        <div id="marklane-dropzone" style="border:2px dashed #8c8f94; border-radius:8px; padding:24px; text-align:center; background:#fff; max-width:640px;">
                                            <p style="margin:0 0 8px; font-weight:600;"><?php echo esc_html($is_custom_processor_active ? __('Drag and drop Markdown files and any related images here', 'marklane') : __('Drag and drop one Markdown file and any related images here', 'marklane')); ?></p>
                                            <p id="marklane-dropzone-filename" data-default-message="<?php echo esc_attr($dropzone_message); ?>" style="margin:0 0 12px; color:#50575e;"><?php echo esc_html($dropzone_message); ?></p>
                                            <?php if ($max_file_uploads > 0) : ?>
                                                <p class="description" id="marklane-upload-limit">
                                                    <?php
                                                    /* translators: %d: maximum file count per request. */
                                                    echo esc_html(sprintf(__('Local uploads: up to %d files at a time (including images).', 'marklane'), $max_file_uploads));
                                                    ?>
                                                </p>
                                            <?php endif; ?>
                                            <div id="marklane-upload-limit-error" class="notice notice-error inline" role="alert" hidden><p></p></div>
                                            <button type="button" class="button" id="marklane-select-file"<?php if ($max_file_uploads > 0) : ?> aria-describedby="marklane-upload-limit"<?php endif; ?>><?php echo esc_html__('Choose files', 'marklane'); ?></button>
                                            <p style="margin:12px 0 0;"><button type="button" class="button-link" id="marklane-select-media"><?php echo esc_html__('Select from Media Library', 'marklane'); ?></button></p>
                                            <input type="hidden" id="marklane_attachment_ids" name="marklane_attachment_ids" value="<?php echo esc_attr(implode(',', array_map('strval', $selected_attachment_ids))); ?>">
                                            <input type="hidden" id="marklane_selected_upload_count" name="marklane_selected_upload_count" value="0">
                                            <input type="hidden" id="marklane_execution_mode" name="marklane_execution_mode" value="import">
                                            <input
                                                type="file"
                                                id="marklane_markdown_file"
                                                name="marklane_markdown_file[]"
                                                accept=".md,text/markdown,text/plain,.jpg,.jpeg,.png,.gif,.webp,.avif"
                                                multiple
                                                style="position:absolute; left:-9999px; width:1px; height:1px; overflow:hidden;"
                                            >
                                        </div>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><label for="marklane_status_mode"><?php echo esc_html__('Post status', 'marklane'); ?></label></th>
                                    <td>
                                        <select id="marklane_status_mode" name="marklane_status_mode">
                                            <option value="frontmatter" <?php selected($status_mode, 'frontmatter'); ?>><?php echo esc_html__('Follow frontmatter', 'marklane'); ?></option>
                                            <option value="draft" <?php selected($status_mode, 'draft'); ?>>draft</option>
                                            <option value="publish" <?php selected($status_mode, 'publish'); ?>>publish</option>
                                        </select>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><label for="marklane_date_mode"><?php echo esc_html__('Post date', 'marklane'); ?></label></th>
                                    <td>
                                        <select id="marklane_date_mode" name="marklane_date_mode">
                                            <option value="frontmatter" <?php selected($date_mode, 'frontmatter'); ?>><?php echo esc_html__('Follow frontmatter', 'marklane'); ?></option>
                                            <option value="current" <?php selected($date_mode, 'current'); ?>><?php echo esc_html__('Current time', 'marklane'); ?></option>
                                            <option value="keep_existing" <?php selected($date_mode, 'keep_existing'); ?>><?php echo esc_html__('Current time (keep on update)', 'marklane'); ?></option>
                                        </select>
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                        <div class="accordion-container marklane-settings-accordion">
                            <div class="accordion-section">
                                <h3 class="accordion-section-title">
                                    <button
                                        type="button"
                                        class="accordion-trigger"
                                        aria-expanded="false"
                                        aria-controls="marklane-advanced-settings-content"
                                    >
                                        <span class="accordion-title">
                                            <?php echo esc_html__('Advanced settings', 'marklane'); ?>
                                            <span class="dashicons dashicons-arrow-down" aria-hidden="true"></span>
                                        </span>
                                    </button>
                                </h3>
                                <div class="accordion-section-content" id="marklane-advanced-settings-content">
                                    <div class="inside">
                                        <table class="form-table" role="presentation">
                                            <tbody>
                                <tr>
                                    <th scope="row">
                                        <span class="marklane-label-with-help">
                                            <span><?php echo esc_html($is_custom_processor_active ? __('Allow updating existing posts', 'marklane') : __('Allow updating existing post', 'marklane')); ?></span>
                                            <?php
                                            $allow_update_help_tip = $this->render_help_tip(
                                                __('Update a matching post. If disabled, importing a matching post results in an error.', 'marklane')
                                            );
                                            echo $allow_update_help_tip; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Help tip markup is escaped in render_help_tip().
                                            ?>
                                        </span>
                                    </th>
                                    <td>
                                        <input type="checkbox" name="marklane_allow_update" value="1" <?php checked($allow_update); ?>>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <span class="marklane-label-with-help">
                                            <span><?php echo esc_html__('Ignore invalid frontmatter', 'marklane'); ?></span>
                                            <?php
                                            $recover_frontmatter_help_tip = $this->render_help_tip(
                                                __('Ignore invalid frontmatter fields and keep valid ones. If the YAML cannot be parsed, import the body using the first H1 or filename for the title and the filename for the slug. The selected post status and date options still apply.', 'marklane')
                                            );
                                            echo $recover_frontmatter_help_tip; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Help tip markup is escaped in render_help_tip().
                                            ?>
                                        </span>
                                    </th>
                                    <td>
                                        <input type="checkbox" name="marklane_recover_invalid_frontmatter" value="1" <?php checked($recover_invalid_frontmatter); ?>>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <span class="marklane-label-with-help">
                                            <span><?php echo esc_html__('Mermaid diagrams', 'marklane'); ?></span>
                                            <?php
                                            $mermaid_help_tip = $this->render_help_tip(
                                                __('Display Mermaid code blocks as diagrams. Disabling this option restores the code block display without changing saved posts.', 'marklane')
                                            );
                                            echo $mermaid_help_tip; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Help tip markup is escaped in render_help_tip().
                                            ?>
                                        </span>
                                    </th>
                                    <td>
                                        <input type="checkbox" name="marklane_enable_mermaid" value="1" <?php checked($mermaid_enabled); ?>>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <span class="marklane-label-with-help">
                                            <span><?php echo esc_html__('Extended Markdown', 'marklane'); ?></span>
                                            <?php
                                            $extended_markdown_help_tip = $this->render_help_tip(
                                                __('Support callouts such as GitHub alerts and Zenn messages, and collapsible details. Colon-style callouts are converted to blockquotes on import. External embeds are not expanded.', 'marklane')
                                            );
                                            echo $extended_markdown_help_tip; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Help tip markup is escaped in render_help_tip().
                                            ?>
                                        </span>
                                    </th>
                                    <td>
                                        <input type="checkbox" name="marklane_enable_extended_markdown" value="1" <?php checked($extended_markdown_enabled); ?>>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <span class="marklane-label-with-help">
                                            <span><?php echo esc_html__('Math rendering', 'marklane'); ?></span>
                                            <?php
                                            $math_help_tip = $this->render_help_tip(
                                                __('Render math blocks written as $$...$$. Inline math is not supported.', 'marklane')
                                            );
                                            echo $math_help_tip; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Help tip markup is escaped in render_help_tip().
                                            ?>
                                        </span>
                                    </th>
                                    <td>
                                        <input type="checkbox" name="marklane_enable_math" value="1" <?php checked($math_enabled); ?>>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <span class="marklane-label-with-help">
                                            <label for="marklane_enable_link_cards"><?php echo esc_html__('Link cards', 'marklane'); ?></label>
                                            <?php
                                            $link_cards_help_tip = $this->render_help_tip(
                                                __('Convert standalone URLs to link cards. Dry Run and import retrieve page metadata from linked websites. Visitors may load thumbnails directly from external image hosts. Failed metadata requests leave ordinary links. Only site administrators can change this setting.', 'marklane')
                                            );
                                            echo $link_cards_help_tip; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Help tip markup is escaped in render_help_tip().
                                            ?>
                                        </span>
                                    </th>
                                    <td>
                                        <input type="checkbox" id="marklane_enable_link_cards" name="marklane_enable_link_cards" value="1" <?php checked($link_cards_enabled); ?> <?php disabled(!current_user_can('manage_options')); ?>>
                                    </td>
                                </tr>
                                            </tbody>
                                        </table>
                                        <div class="marklane-settings-actions">
                                            <?php submit_button(__('Save settings', 'marklane'), 'secondary', 'marklane_save_settings', false); ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="marklane-import-actions">
                            <?php submit_button(__('Dry Run', 'marklane'), 'secondary', 'marklane_submit_dry_run', false); ?>
                            <?php submit_button(__('Import', 'marklane'), 'primary', 'marklane_submit_import', false); ?>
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

                <aside class="marklane-admin-sidebar" aria-label="<?php echo esc_attr__('Helpful links', 'marklane'); ?>">
                    <?php echo $this->render_sidebar_cards(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is escaped in render_sidebar_cards(). ?>
                </aside>
            </div>
        </div>
        <?php
    }

    public function handle_ajax_clear_cache(): void
    {
        if (!$this->current_user_can_import()) {
            wp_send_json_error(
                array(
                    'message' => __('You do not have permission to clear cached uploads.', 'marklane'),
                ),
                403
            );
        }

        check_ajax_referer($this->get_nonce_action(), 'marklane_nonce');
        $this->upload_helper->clear_cached_uploads();

        wp_send_json_success();
    }

    public function handle_ajax_import(): void
    {
        ob_start();

        if (!$this->current_user_can_import()) {
            ob_end_clean();
            wp_send_json_error(
                array(
                    'message' => __('You do not have permission to run the import.', 'marklane'),
                ),
                403
            );
        }

        $request = new Marklane_Admin_Request();
        if (!$request->is_import_submission()) {
            ob_end_clean();
            wp_send_json_error(
                array(
                    'message' => __('Invalid import request.', 'marklane'),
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
        try {
            $requested_attachment_ids = $request->get_attachment_ids();
            $selected_attachments = $this->get_requested_attachments($requested_attachment_ids);
            if (count($selected_attachments) !== count($requested_attachment_ids)) {
                throw new RuntimeException(__('Some selected Media Library files are no longer available. Select them again.', 'marklane'));
            }
        } catch (Throwable $throwable) {
            return $this->build_import_error_result($throwable, $dry_run);
        }
        $request_files = $request->get_uploaded_files();
        $selected_upload_count = $request->get_selected_upload_count();

        if (empty($selected_attachments) && $selected_upload_count > count($request_files)) {
            $max_file_uploads = $this->get_max_file_uploads();
            if ($max_file_uploads > 0) {
                /* translators: 1: selected file count, 2: received file count, 3: PHP upload limit. */
                $message = sprintf(__('You selected %1$d files, but the server received only %2$d. The PHP `max_file_uploads` limit is currently %3$d, so files beyond that limit may not be uploaded.', 'marklane'), $selected_upload_count, count($request_files), $max_file_uploads);
            } else {
                /* translators: 1: selected file count, 2: received file count. */
                $message = sprintf(__('You selected %1$d files, but the server received only %2$d. A server-side upload limit may have prevented some files from being uploaded.', 'marklane'), $selected_upload_count, count($request_files));
            }

            return $this->build_import_error_result(
                new RuntimeException($message . ' ' . __('Reduce the selection and try again.', 'marklane')),
                $dry_run
            );
        }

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
            $result = $this->append_upload_limit_warning(
                $result,
                $selected_upload_count,
                count($request_files),
                empty($selected_attachments)
            );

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

    /**
     * @return array<string, mixed>
     */
    private function build_import_error_result(Throwable $throwable, bool $dry_run): array
    {
        return array(
            'success' => false,
            'action' => 'error',
            'dry_run' => $dry_run,
            'post_id' => 0,
            'attachment_id' => 0,
            'preview' => array(),
            'logs' => array(
                array(
                    'level' => 'error',
                    'message' => $throwable->getMessage(),
                ),
            ),
        );
    }

    protected function get_page_title(): string
    {
        return 'Marklane';
    }

    protected function get_text_domain(): string
    {
        return 'marklane';
    }

    protected function get_ajax_action(): string
    {
        return 'marklane_import_markdown';
    }

    protected function get_clear_cache_action(): string
    {
        return 'marklane_clear_cached_uploads';
    }

    protected function get_nonce_action(): string
    {
        return 'marklane_import_markdown';
    }

    protected function is_custom_processor_active(): bool
    {
        return true;
    }

    /**
     * @param array<int, array<string, mixed>> $markdown_files
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    protected function process_markdown_files(array $markdown_files, array $options): array
    {
        if (count($markdown_files) > 1) {
            return (new Marklane_Batch_Importer($this->importer))->process($markdown_files, $options);
        }

        return $this->importer->process(
            !empty($markdown_files) ? $markdown_files[0] : array(),
            $options
        );
    }

    /**
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    protected function append_upload_limit_warning(array $result, int $selected_upload_count, int $received_upload_count, bool $is_direct_upload): array
    {
        if (
            !$is_direct_upload
            || $selected_upload_count <= 0
            || $received_upload_count <= 0
            || $selected_upload_count <= $received_upload_count
        ) {
            return $result;
        }

        $max_file_uploads = $this->get_max_file_uploads();
        if ($max_file_uploads > 0 && $selected_upload_count < $max_file_uploads) {
            return $result;
        }

        $result['upload_limit_warning'] = array(
            'selected_count' => $selected_upload_count,
            'received_count' => $received_upload_count,
            'max_file_uploads' => $max_file_uploads,
        );

        return $result;
    }

    protected function get_max_file_uploads(): int
    {
        $value = ini_get('max_file_uploads');
        if ($value === false) {
            return 0;
        }

        return max(0, (int) $value);
    }

    private function is_settings_submission(): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- This method only checks which submit button was pressed. Nonce verification happens before settings are processed.
        return isset($_POST['marklane_save_settings']);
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
                'title' => __('Official site', 'marklane'),
                'description' => __('Features, guides, and updates.', 'marklane'),
                'url' => 'https://happas.jp/marklane/',
                'label' => __('Visit official site', 'marklane'),
            ),
            array(
                'title' => __('YAML frontmatter example', 'marklane'),
                'description' => __('Frontmatter examples and field reference.', 'marklane'),
                'url' => 'https://happas.jp/en/marklane/#yaml-frontmatter-example',
                'label' => __('Open sample', 'marklane'),
            ),
            array(
                'title' => __('Share feedback', 'marklane'),
                'description' => __('Share your feedback on WordPress.org.', 'marklane'),
                'url' => 'https://wordpress.org/support/plugin/marklane/reviews/',
                'label' => __('Write a review', 'marklane'),
            ),
            array(
                'title' => __('Support development', 'marklane'),
                'description' => __('Your support helps keep Marklane development going.', 'marklane'),
                'url' => 'https://github.com/sponsors/1008k',
                'label' => __('Sponsor on GitHub', 'marklane'),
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
            if (!empty($request_file['name']) && (isset($request_file['error']) || $this->upload_helper->has_uploaded_file($request_file))) {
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

        $this->capability_guard->assert_can_read_attachment($attachment_id);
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
            return sprintf(__('Selected from Media Library: %s', 'marklane'), implode(', ', $selected_attachment_names));
        }

        if ($cached_filename !== '') {
            $asset_count = $this->upload_helper->count_supporting_assets($cached_uploads);

            if ($asset_count > 0) {
                /* translators: 1: cached Markdown filename, 2: number of cached image files. */
                return sprintf(__('Previously loaded: %1$s (+%2$d images)', 'marklane'), $cached_filename, $asset_count);
            }

            /* translators: %s: previously uploaded Markdown filename cached for reuse. */
            return sprintf(__('Previously loaded: %s', 'marklane'), $cached_filename);
        }

        return __('No files selected', 'marklane');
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
