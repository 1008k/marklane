<?php

if (!defined('ABSPATH')) {
    exit;
}

class Marklane_Batch_Importer
{
    private const DEFAULT_MAX_FILES = 50;

    private Marklane_Importer $importer;

    public function __construct(Marklane_Importer $importer)
    {
        $this->importer = $importer;
    }

    /**
     * @param array<int, array<string, mixed>> $uploaded_files
     * @param array{dry_run?: bool, allow_update?: bool, status_mode?: string, stop_on_error?: bool} $options
     * @return array<string, mixed>
     */
    public function process(array $uploaded_files, array $options): array
    {
        $max_files = $this->get_max_files();
        if (count($uploaded_files) > $max_files) {
            return $this->build_batch_limit_result(count($uploaded_files), $max_files, $options);
        }

        $results = array();
        $success_count = 0;
        $error_count = 0;
        $stopped_on_error = false;
        $stop_on_error = !empty($options['stop_on_error']);

        foreach ($uploaded_files as $index => $uploaded_file) {
            $result = $this->process_single_file($uploaded_file, $options);
            $results[] = $this->build_result_entry($index, $uploaded_file, $result);

            if (!empty($result['success'])) {
                ++$success_count;
            } else {
                ++$error_count;
            }

            if (!$result['success'] && $stop_on_error) {
                $stopped_on_error = true;
                break;
            }
        }

        $results = $this->resolve_batch_translation_warnings($results, !empty($options['dry_run']));

        return array(
            'success' => $error_count === 0,
            'dry_run' => !empty($options['dry_run']),
            'processed_count' => count($results),
            'success_count' => $success_count,
            'error_count' => $error_count,
            'warning_count' => count(array_filter($results, array($this, 'result_has_warning'))),
            'stopped_on_error' => $stopped_on_error,
            'results' => $results,
        );
    }

    private function get_max_files(): int
    {
        $max_files = (int) apply_filters('marklane_batch_max_files', self::DEFAULT_MAX_FILES);

        return max(1, $max_files);
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function build_batch_limit_result(int $requested_count, int $max_files, array $options): array
    {
        return array(
            'success' => false,
            'dry_run' => !empty($options['dry_run']),
            'processed_count' => 0,
            'success_count' => 0,
            'error_count' => 1,
            'warning_count' => 0,
            'stopped_on_error' => false,
            'results' => array(
                array(
                    'index' => -1,
                    'source_name' => __('Batch request', 'marklane'),
                    'input_attachment_id' => 0,
                    'success' => false,
                    'action' => 'error',
                    'dry_run' => !empty($options['dry_run']),
                    'post_id' => 0,
                    'attachment_id' => 0,
                    'slug' => '',
                    'post_type' => '',
                    'preview' => array(),
                    'logs' => array(
                        array(
                            'level' => 'error',
                            'message' => sprintf(
                                /* translators: 1: requested Markdown file count, 2: maximum allowed file count. */
                                __('Batch import requested %1$d Markdown files, but the per-request limit is %2$d.', 'marklane'),
                                $requested_count,
                                $max_files
                            ),
                        ),
                    ),
                ),
            ),
        );
    }

    /**
     * @param array<string, mixed> $uploaded_file
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function process_single_file(array $uploaded_file, array $options): array
    {
        if (!isset($uploaded_file['name'], $uploaded_file['tmp_name'])) {
            return array(
                'success' => false,
                'action' => 'error',
                'dry_run' => !empty($options['dry_run']),
                'post_id' => 0,
                'attachment_id' => 0,
                'preview' => array(),
                'logs' => array(
                    array(
                        'level' => 'error',
                        'message' => __('Invalid batch item. Each item must include `name` and `tmp_name`.', 'marklane'),
                    ),
                ),
            );
        }

        return $this->importer->process($uploaded_file, $options);
    }

    /**
     * @param array<string, mixed> $uploaded_file
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    private function build_result_entry(int $index, array $uploaded_file, array $result): array
    {
        $preview = isset($result['preview']) && is_array($result['preview']) ? $result['preview'] : array();

        return array(
            'index' => $index,
            'source_name' => isset($uploaded_file['name']) ? (string) $uploaded_file['name'] : '',
            'input_attachment_id' => isset($uploaded_file['attachment_id']) ? (int) $uploaded_file['attachment_id'] : 0,
            'success' => !empty($result['success']),
            'action' => isset($result['action']) ? (string) $result['action'] : '',
            'dry_run' => !empty($result['dry_run']),
            'post_id' => isset($result['post_id']) ? (int) $result['post_id'] : 0,
            'attachment_id' => isset($result['attachment_id']) ? (int) $result['attachment_id'] : 0,
            'slug' => isset($preview['slug']) ? (string) $preview['slug'] : '',
            'post_type' => isset($preview['post_type']) ? (string) $preview['post_type'] : '',
            'preview' => $preview,
            'logs' => isset($result['logs']) && is_array($result['logs']) ? $result['logs'] : array(),
        );
    }

    /**
     * Reconcile missing translations using validated previews or final saved translation relationships.
     *
     * @param array<int, array<string, mixed>> $results
     * @return array<int, array<string, mixed>>
     */
    private function resolve_batch_translation_warnings(array $results, bool $dry_run): array
    {
        $planned = array();
        foreach ($results as $index => $result) {
            $preview = $result['preview'];
            if (
                !$result['success']
                || !in_array($result['action'], array('create', 'update'), true)
                || empty($preview['lookup_debug']['uses_language_filter'])
            ) {
                continue;
            }

            $planned[$result['post_type']][$preview['lang']][$result['slug']][] = $index;
        }

        $conflicts = $dry_run ? $this->find_translation_conflicts($results, $planned) : array();

        foreach ($results as $index => $result) {
            if (!$result['success'] || !in_array($result['action'], array('create', 'update'), true)) {
                continue;
            }

            $preview = $result['preview'];
            $resolved_languages = array();
            foreach ($result['logs'] as $log_index => $log) {
                if ($log['level'] !== 'warning' || !isset($log['translation_language'])) {
                    continue;
                }

                $language = $log['translation_language'];
                $target = $preview['translation_targets'][$language];
                $candidates = $planned[$result['post_type']][$language][$target['slug']] ?? array();
                if (count($candidates) !== 1) {
                    continue;
                }

                $candidate_index = $candidates[0];
                if (!$dry_run) {
                    $candidate_id = $results[$candidate_index]['post_id'];
                    if (
                        $candidate_id > 0
                        && $result['post_id'] > 0
                        && function_exists('pll_get_post_translations')
                    ) {
                        $linked = pll_get_post_translations($result['post_id']);
                        $candidate = get_post($candidate_id);
                        if (
                            $candidate instanceof WP_Post
                            && $candidate->post_type === $result['post_type']
                            && (int) ($linked[$preview['lang']] ?? 0) === $result['post_id']
                            && (int) ($linked[$language] ?? 0) === $candidate_id
                        ) {
                            $results[$index]['preview']['translation_targets'][$language]['status'] = 'matched';
                            $results[$index]['preview']['translation_targets'][$language]['post_id'] = $candidate_id;
                            unset($results[$index]['logs'][$log_index]);
                        }
                    }

                    continue;
                }

                // Do not predict a link in a conflicting translation group.
                if (isset($conflicts[$index]) || isset($conflicts[$candidate_index])) {
                    continue;
                }

                // A later file must reference this post to link it after the first save.
                if (
                    !$this->can_link_in_batch($results, $index, $candidate_index)
                ) {
                    continue;
                }

                $results[$index]['preview']['translation_targets'][$language]['status'] = 'batch_pending';
                $resolved_languages[] = $language;
                unset($results[$index]['logs'][$log_index]);
            }

            $logs = array_values($results[$index]['logs']);
            if ($resolved_languages !== array()) {
                $languages = array_merge(array($preview['lang']), $resolved_languages);
                // Preserve existing and implicitly linked translations in the original summary.
                $summary_index = null;
                foreach ($logs as $log_index => $log) {
                    if (isset($log['translation_languages'])) {
                        $languages = array_merge($log['translation_languages'], $languages);
                        $summary_index = $log_index;
                        break;
                    }
                }

                $languages = array_values(array_unique($languages));
                $entry = Marklane_Logger::translation_targets_entry($languages);
                if ($summary_index !== null) {
                    $logs[$summary_index] = $entry;
                } else {
                    // The original Dry Run summary ends with the planned action.
                    array_splice($logs, max(0, count($logs) - 1), 0, array($entry));
                }
            }
            $results[$index]['logs'] = $logs;
        }

        return $results;
    }

    /**
     * @param array<int, array<string, mixed>> $results
     */
    private function can_link_in_batch(array $results, int $source, int $target): bool
    {
        return $target < $source
            || ($results[$target]['preview']['translations'][$results[$source]['preview']['lang']] ?? '') === $results[$source]['slug'];
    }

    /**
     * Conservatively identify connected translation groups with more than one
     * distinct post in a language. Only consider existing or validated batch targets.
     *
     * @param array<int, array<string, mixed>> $results
     * @param array<string, mixed> $planned
     * @return array<int, bool>
     */
    private function find_translation_conflicts(array $results, array $planned): array
    {
        $links = array();
        $languages = array();
        $items = array();

        foreach ($results as $index => $result) {
            $preview = $result['preview'];
            if (
                !$result['success']
                || !in_array($result['action'], array('create', 'update'), true)
                || empty($preview['lookup_debug']['uses_language_filter'])
            ) {
                continue;
            }

            $type = $result['post_type'];
            $language = $preview['lang'];
            $source = $this->translation_node($result);
            $languages[$source] = $language;
            $items[$source][] = $index;

            // Reuse the importer's resolved map, including existing Polylang
            // memberships. Saved IDs identify the same post even across slug aliases.
            foreach ($preview['translation_map'] ?? array() as $target_language => $post_id) {
                if ($post_id <= 0) {
                    continue;
                }

                $destination = 'post:' . $post_id;
                $languages[$destination] = $target_language;
                $links[$source][] = $destination;
                $links[$destination][] = $source;
            }

            foreach ($preview['translation_targets'] as $target_language => $target) {
                if ($target['status'] !== 'missing') {
                    continue;
                }

                $candidates = $planned[$type][$target_language][$target['slug']] ?? array();
                foreach ($candidates as $candidate_index) {
                    if (count($candidates) === 1 && !$this->can_link_in_batch($results, $index, $candidate_index)) {
                        continue;
                    }

                    $destination = $this->translation_node($results[$candidate_index]);
                    $languages[$destination] = $target_language;
                    $links[$source][] = $destination;
                    $links[$destination][] = $source;
                }
            }
        }

        $visited = array();
        $conflicts = array();
        foreach (array_keys($languages) as $source) {
            if (isset($visited[$source])) {
                continue;
            }

            $stack = array($source);
            $group = array();
            $seen_languages = array();
            $conflicting = false;
            while ($stack !== array()) {
                $node = array_pop($stack);
                if (isset($visited[$node])) {
                    continue;
                }

                $visited[$node] = true;
                $group[] = $node;
                $language = $languages[$node];
                if (isset($seen_languages[$language]) || count($items[$node] ?? array()) > 1) {
                    $conflicting = true;
                }
                $seen_languages[$language] = true;
                foreach ($links[$node] ?? array() as $neighbor) {
                    $stack[] = $neighbor;
                }
            }

            if ($conflicting) {
                foreach ($group as $node) {
                    foreach ($items[$node] ?? array() as $index) {
                        $conflicts[$index] = true;
                    }
                }
            }
        }

        return $conflicts;
    }

    /**
     * @param array<string, mixed> $result
     */
    private function translation_node(array $result): string
    {
        return $result['post_id'] > 0
            ? 'post:' . $result['post_id']
            : $result['post_type'] . '|' . $result['preview']['lang'] . '|' . $result['slug'];
    }

    /**
     * @param array<string, mixed> $result
     */
    private function result_has_warning(array $result): bool
    {
        if (!isset($result['logs']) || !is_array($result['logs'])) {
            return false;
        }

        foreach ($result['logs'] as $log) {
            if (is_array($log) && isset($log['level']) && $log['level'] === 'warning') {
                return true;
            }
        }

        return false;
    }
}
