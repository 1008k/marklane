<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marklane_Pro_Batch_Importer
{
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
        $results = array();
        $success_count = 0;
        $error_count = 0;
        $warning_count = 0;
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

            if ($this->result_has_warning($result)) {
                ++$warning_count;
            }

            if (!$result['success'] && $stop_on_error) {
                $stopped_on_error = true;
                break;
            }
        }

        return array(
            'success' => $error_count === 0,
            'processed_count' => count($results),
            'success_count' => $success_count,
            'error_count' => $error_count,
            'warning_count' => $warning_count,
            'stopped_on_error' => $stopped_on_error,
            'results' => $results,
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
                        'message' => __('Invalid batch item. Each item must include `name` and `tmp_name`.', 'marklane-pro'),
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
