<?php

if (!defined('ABSPATH')) {
    exit;
}

final class MUI_Admin_Result_Renderer
{
    /**
     * @param array<string, mixed> $result
     */
    public function render_results_markup(array $result): string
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

    public function build_unexpected_output_message(string $unexpected_output): string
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
                            <?php if (!empty($lookup_debug)) : ?>
                                <tr>
                                    <th><?php echo esc_html__('Update lookup', 'markdown-upload-importer'); ?></th>
                                    <td><pre><?php echo esc_html($this->format_lookup_debug($lookup_debug)); ?></pre></td>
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
}
