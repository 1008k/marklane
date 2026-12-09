<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marklane_Admin_Result_Renderer
{
    /**
     * @param array<string, mixed> $result
     */
    public function render_results_markup(array $result): string
    {
        ob_start();
        ?>
        <hr style="margin:24px 0;">
        <section aria-labelledby="marklane-results-heading">
            <h2 id="marklane-results-heading"><?php echo esc_html__('Results', 'marklane'); ?></h2>
            <?php $this->render_result($result); ?>
        </section>
        <?php

        return (string) ob_get_clean();
    }

    public function build_unexpected_output_message(string $unexpected_output): string
    {
        $normalized = wp_strip_all_tags($unexpected_output);
        $normalized = preg_replace('/\s+/', ' ', $normalized);
        $normalized = is_string($normalized) ? trim($normalized) : '';

        if ($normalized === '') {
            return __('The server returned unexpected output during import.', 'marklane');
        }

        if (function_exists('mb_substr')) {
            $normalized = mb_substr($normalized, 0, 300);
        } else {
            $normalized = substr($normalized, 0, 300);
        }

        /* translators: %s: sanitized unexpected server output snippet. */
        return sprintf(__('The server returned unexpected output during import: %s', 'marklane'), $normalized);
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
        $lookup_debug = isset($preview['lookup_debug']) && is_array($preview['lookup_debug'])
            ? $preview['lookup_debug']
            : array();
        $resolved_images = isset($preview['resolved_images']) && is_array($preview['resolved_images'])
            ? $preview['resolved_images']
            : array();
        $featured_image = isset($preview['featured_image']) && is_array($preview['featured_image'])
            ? $preview['featured_image']
            : array();
        $extra_data = isset($preview['extra_data']) && is_array($preview['extra_data'])
            ? $preview['extra_data']
            : array();
        $this->render_admin_notice($summary_message, $summary_type);
        $this->render_upload_limit_warning($result);
        ?>
        <?php if (!empty($preview)) : ?>
            <details class="marklane-accordion" open>
                <summary><?php echo esc_html__('Preview', 'marklane'); ?></summary>
                <div class="marklane-accordion__body">
                    <table class="widefat striped">
                        <tbody>
                            <tr>
                                <th><?php echo esc_html__('Planned action', 'marklane'); ?></th>
                                <td><?php echo esc_html((string) ($preview['mode_label'] ?? $preview['mode'] ?? '')); ?></td>
                            </tr>
                            <tr>
                                <th><?php echo esc_html__('Title', 'marklane'); ?></th>
                                <td><?php echo esc_html((string) ($preview['title'] ?? '')); ?></td>
                            </tr>
                            <tr>
                                <th>slug</th>
                                <td><?php echo esc_html((string) ($preview['slug'] ?? '')); ?></td>
                            </tr>
                            <tr>
                                <th><?php echo esc_html__('Post type', 'marklane'); ?></th>
                                <td><?php echo esc_html((string) ($preview['post_type'] ?? '')); ?></td>
                            </tr>
                            <tr>
                                <th><?php echo esc_html__('Post status', 'marklane'); ?></th>
                                <td><?php echo esc_html((string) ($preview['post_status'] ?? '')); ?></td>
                            </tr>
                            <?php if (!empty($preview['post_date'])) : ?>
                                <tr>
                                    <th><?php echo esc_html__('Post date', 'marklane'); ?></th>
                                    <td><?php echo esc_html((string) $preview['post_date']); ?></td>
                                </tr>
                            <?php endif; ?>
                            <?php if ($language !== '') : ?>
                                <tr>
                                    <th><?php echo esc_html__('Language', 'marklane'); ?></th>
                                    <td><?php echo esc_html($language); ?></td>
                                </tr>
                            <?php endif; ?>
                            <?php if ($existing_post_id > 0) : ?>
                                <tr>
                                    <th><?php echo esc_html__('Matched existing post', 'marklane'); ?></th>
                                    <td>
                                        <?php echo esc_html(sprintf('#%d %s', $existing_post_id, (string) ($preview['existing_post_title'] ?? ''))); ?>
                                        <?php if (!empty($preview['existing_post_status'])) : ?>
                                            <span>(<?php echo esc_html((string) $preview['existing_post_status']); ?>)</span>
                                        <?php endif; ?>
                                        <?php if ($existing_post_edit_link !== '') : ?>
                                            <a href="<?php echo esc_url($existing_post_edit_link); ?>"><?php echo esc_html__('Edit post', 'marklane'); ?></a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr>
                                    <th><?php echo esc_html__('Update option', 'marklane'); ?></th>
                                    <td><?php echo !empty($preview['update_enabled']) ? esc_html__('Enabled', 'marklane') : esc_html__('Disabled', 'marklane'); ?></td>
                                </tr>
                            <?php endif; ?>
                            <?php if (!empty($translation_targets)) : ?>
                                <tr>
                                    <th><?php echo esc_html__('Translation targets', 'marklane'); ?></th>
                                    <td><pre><?php echo esc_html($this->format_translation_targets($translation_targets)); ?></pre></td>
                                </tr>
                            <?php endif; ?>
                            <?php if (!empty($lookup_debug)) : ?>
                                <tr>
                                    <th><?php echo esc_html__('Update lookup', 'marklane'); ?></th>
                                    <td><pre><?php echo esc_html($this->format_lookup_debug($lookup_debug)); ?></pre></td>
                                </tr>
                            <?php endif; ?>
                            <tr>
                                <th><?php echo esc_html__('Categories / Taxonomies', 'marklane'); ?></th>
                                <td><pre><?php echo esc_html(wp_json_encode($preview['taxonomy_slugs'] ?? array(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre></td>
                            </tr>
                            <tr>
                                <th><?php echo esc_html__('Resolved term IDs', 'marklane'); ?></th>
                                <td><pre><?php echo esc_html(wp_json_encode($preview['resolved_terms'] ?? array(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre></td>
                            </tr>
                            <?php if (!empty($resolved_images)) : ?>
                                <tr>
                                    <th><?php echo esc_html__('Resolved images', 'marklane'); ?></th>
                                    <td><pre><?php echo esc_html(wp_json_encode($resolved_images, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre></td>
                                </tr>
                            <?php endif; ?>
                            <?php if (!empty($featured_image)) : ?>
                                <tr>
                                    <th><?php echo esc_html__('Featured image', 'marklane'); ?></th>
                                    <td><pre><?php echo esc_html(wp_json_encode($featured_image, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre></td>
                                </tr>
                            <?php endif; ?>
                            <?php if (!empty($extra_data)) : ?>
                                <tr>
                                    <th><?php echo esc_html__('Custom fields', 'marklane'); ?></th>
                                    <td><pre><?php echo esc_html(wp_json_encode($extra_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre></td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </details>
        <?php endif; ?>

        <?php if (!empty($result['logs']) && is_array($result['logs'])) : ?>
            <h2><?php echo esc_html__('Execution log', 'marklane'); ?></h2>
            <?php $this->render_log_entries($result['logs']); ?>
        <?php endif; ?>

        <?php $this->render_result_actions($result); ?>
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
            __('Batch processed %1$d items. Success: %2$d, Errors: %3$d, Warnings: %4$d.', 'marklane'),
            (int) ($result['processed_count'] ?? 0),
            (int) ($result['success_count'] ?? 0),
            (int) ($result['error_count'] ?? 0),
            (int) ($result['warning_count'] ?? 0)
        );

        if (!empty($result['stopped_on_error'])) {
            $summary_message .= ' ' . esc_html__('Processing stopped after the first error.', 'marklane');
        }

        $this->render_admin_notice($summary_message, $summary_type);
        $this->render_upload_limit_warning($result);
        ?>
        <details class="marklane-accordion" open>
            <summary><?php echo esc_html__('Batch import results', 'marklane'); ?></summary>
            <div class="marklane-accordion__body">
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th><?php echo esc_html__('Source', 'marklane'); ?></th>
                            <th><?php echo esc_html__('Result', 'marklane'); ?></th>
                            <th><?php echo esc_html__('Action', 'marklane'); ?></th>
                            <th>slug</th>
                            <th><?php echo esc_html__('Post type', 'marklane'); ?></th>
                            <th><?php echo esc_html__('Attachment ID', 'marklane'); ?></th>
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
                                <td>
                                    <?php echo esc_html((string) ($entry['source_name'] ?? '')); ?>
                                    <?php
                                    $post_id = isset($entry['post_id']) ? (int) $entry['post_id'] : 0;
                                    $edit_link = !empty($entry['success']) && empty($entry['dry_run']) && $post_id > 0
                                        ? get_edit_post_link($post_id)
                                        : '';
                                    ?>
                                    <?php if ($edit_link) : ?>
                                        <a href="<?php echo esc_url($edit_link); ?>"><?php echo esc_html__('Edit post', 'marklane'); ?></a>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html($row_type === 'success' ? __('Success', 'marklane') : __('Error', 'marklane')); ?></td>
                                <td><?php echo esc_html($this->format_action_label((string) ($entry['action'] ?? ''))); ?></td>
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
        <?php $this->render_result_actions($result); ?>
        <?php
    }

    /**
     * @param array<string, mixed> $result
     */
    private function render_result_actions(array $result): void
    {
        if (empty($result['success'])) {
            return;
        }

        if (!empty($result['dry_run'])) {
            $can_import = $this->can_import_dry_run($result);
            ?>
            <div class="marklane-result-actions">
                <?php if ($can_import) : ?>
                    <button type="button" class="button button-primary" data-marklane-confirm-import>
                        <?php echo esc_html__('Import', 'marklane'); ?>
                    </button>
                <?php endif; ?>
                <button type="button" class="button" data-marklane-new-import>
                    <?php echo esc_html__('Import another Markdown', 'marklane'); ?>
                </button>
            </div>
            <?php
            return;
        }
        ?>
        <?php
        $post_id = isset($result['post_id']) ? (int) $result['post_id'] : 0;
        $edit_link = $post_id > 0 ? get_edit_post_link($post_id) : '';
        ?>
        <div class="marklane-result-next-action">
            <?php if ($edit_link) : ?>
                <a class="button button-primary" href="<?php echo esc_url($edit_link); ?>"><?php echo esc_html__('Edit post', 'marklane'); ?></a>
            <?php endif; ?>
            <button type="button" class="button" data-marklane-new-import>
                <?php echo esc_html__('Import another Markdown', 'marklane'); ?>
            </button>
        </div>
        <?php
    }

    /**
     * @param array<string, mixed> $result
     */
    private function can_import_dry_run(array $result): bool
    {
        if (isset($result['results']) && is_array($result['results'])) {
            $has_changes = false;
            foreach ($result['results'] as $entry) {
                if (!is_array($entry) || empty($entry['success'])) {
                    return false;
                }

                $action = (string) ($entry['action'] ?? '');
                if ($action === 'no_change') {
                    continue;
                }
                if (!in_array($action, array('create', 'update'), true)) {
                    return false;
                }

                $has_changes = true;
            }

            return $has_changes;
        }

        return in_array((string) ($result['action'] ?? ''), array('create', 'update'), true);
    }

    private function format_action_label(string $action): string
    {
        if ($action === 'create') {
            return __('Create', 'marklane');
        }

        if ($action === 'update') {
            return __('Update', 'marklane');
        }

        if ($action === 'no_change') {
            return __('No changes', 'marklane');
        }

        if ($action === 'update_blocked') {
            return __('Update not allowed', 'marklane');
        }

        if ($action === 'error') {
            return __('Error', 'marklane');
        }

        return $action;
    }

    /**
     * @param array<string, mixed> $lookup_debug
     */
    private function format_lookup_debug(array $lookup_debug): string
    {
        $lines = array(
            sprintf('slug: %s', (string) ($lookup_debug['slug'] ?? '')),
            sprintf('post_type: %s', (string) ($lookup_debug['post_type'] ?? '')),
            sprintf('lang: %s', (string) ($lookup_debug['lang'] ?? '')),
            sprintf(
                'language_filter: %s',
                !empty($lookup_debug['uses_language_filter']) ? 'enabled' : 'disabled'
            ),
            sprintf('matched_via: %s', (string) ($lookup_debug['matched_via'] ?? 'none')),
        );

        $matched_post_id = isset($lookup_debug['matched_post_id']) ? (int) $lookup_debug['matched_post_id'] : 0;
        $lines[] = sprintf('matched_post_id: %d', $matched_post_id);
        $lines[] = 'candidates:';

        $candidates = isset($lookup_debug['candidates']) && is_array($lookup_debug['candidates'])
            ? $lookup_debug['candidates']
            : array();

        if (empty($candidates)) {
            $lines[] = '- none';
            return implode("\n", $lines);
        }

        foreach ($candidates as $candidate) {
            if (!is_array($candidate)) {
                continue;
            }

            $lines[] = sprintf(
                '- #%d slug=%s %s [%s] lang=%s name_query=%s match=%s',
                (int) ($candidate['post_id'] ?? 0),
                (string) ($candidate['slug'] ?? ''),
                (string) ($candidate['title'] ?? ''),
                (string) ($candidate['status'] ?? ''),
                (string) ($candidate['lang'] ?? ''),
                !empty($candidate['returned_by_name_query']) ? 'yes' : 'no',
                !empty($candidate['matches_lookup']) ? 'yes' : 'no'
            );
        }

        return implode("\n", $lines);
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
                return esc_html__('Dry run found an existing post with the same slug. Allow updates to apply changes.', 'marklane');
            }

            return esc_html__('Showing dry run results.', 'marklane');
        }

        if (($result['action'] ?? '') === 'update') {
            $message = esc_html__('Post updated.', 'marklane');
        } elseif (($result['action'] ?? '') === 'create') {
            $message = esc_html__('New post created.', 'marklane');
        } elseif (($result['action'] ?? '') === 'no_change') {
            $message = esc_html__('Skipped saving because there were no changes.', 'marklane');
        } else {
            $message = esc_html__('An error occurred while processing.', 'marklane');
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
            esc_html__('Edit post', 'marklane')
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
     * @param array<string, mixed> $result
     */
    private function render_upload_limit_warning(array $result): void
    {
        $warning = isset($result['upload_limit_warning']) && is_array($result['upload_limit_warning'])
            ? $result['upload_limit_warning']
            : array();
        if (empty($warning)) {
            return;
        }

        $selected_count = isset($warning['selected_count']) ? (int) $warning['selected_count'] : 0;
        $received_count = isset($warning['received_count']) ? (int) $warning['received_count'] : 0;
        $max_file_uploads = isset($warning['max_file_uploads']) ? (int) $warning['max_file_uploads'] : 0;
        if ($selected_count <= 0 || $received_count <= 0 || $selected_count <= $received_count) {
            return;
        }

        if ($max_file_uploads > 0) {
            $message = sprintf(
                /* translators: 1: number of files selected in the browser, 2: number of files received by the server, 3: PHP max_file_uploads setting. */
                __('You selected %1$d files, but the server received only %2$d. The PHP `max_file_uploads` limit is currently %3$d, so files beyond that limit may not be uploaded.', 'marklane'),
                $selected_count,
                $received_count,
                $max_file_uploads
            );
        } else {
            $message = sprintf(
                /* translators: 1: number of files selected in the browser, 2: number of files received by the server. */
                __('You selected %1$d files, but the server received only %2$d. A server-side upload limit may have prevented some files from being uploaded.', 'marklane'),
                $selected_count,
                $received_count
            );
        }

        $this->render_admin_notice($message, 'warning');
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
                $status_label = sprintf(__('Current language matches existing post #%d', 'marklane'), $post_id);
            } elseif ($status === 'current_pending') {
                $status_label = esc_html__('Current language will be linked after save', 'marklane');
            } elseif ($status === 'batch_pending') {
                $status_label = esc_html__('Planned in this batch', 'marklane');
            } elseif ($status === 'matched' && $post_id > 0) {
                /* translators: %d: existing WordPress post ID for a translation target. */
                $status_label = sprintf(__('Existing translation found: post #%d', 'marklane'), $post_id);
            } else {
                $status_label = esc_html__('No matching translation was found yet', 'marklane');
            }

            $lines[] = sprintf('%1$s: %2$s (%3$s)', sanitize_key((string) $language), $slug, $status_label);
        }

        return implode("\n", $lines);
    }
}
