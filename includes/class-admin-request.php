<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marklane_Admin_Request
{
    /**
     * @var array<string, mixed>
     */
    private array $post;

    /**
     * @var array<string, mixed>
     */
    private array $files;

    /**
     * @var array<string, mixed>
     */
    private array $server;

    /**
     * @param array<string, mixed>|null $post
     * @param array<string, mixed>|null $files
     * @param array<string, mixed>|null $server
     */
    public function __construct(?array $post = null, ?array $files = null, ?array $server = null)
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Request data is only normalized here; nonce verification happens before processing.
        $this->post = is_array($post) ? $post : $_POST;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Uploaded files are only normalized here; nonce verification happens before processing.
        $this->files = is_array($files) ? $files : $_FILES;
        $this->server = is_array($server) ? $server : $_SERVER;
    }

    public function is_import_submission(): bool
    {
        if (!$this->is_post_request()) {
            return false;
        }

        return isset($this->post['marklane_submit_import'])
            || isset($this->post['marklane_submit_dry_run'])
            || in_array($this->get_action(), array('marklane_import_markdown', 'marklane_pro_import_markdown'), true);
    }

    public function get_status_mode(): string
    {
        $status_mode = isset($this->post['marklane_status_mode'])
            ? sanitize_key(wp_unslash((string) $this->post['marklane_status_mode']))
            : 'frontmatter';

        if (!in_array($status_mode, array('frontmatter', 'draft', 'publish'), true)) {
            return 'frontmatter';
        }

        return $status_mode;
    }

    public function get_date_mode(): string
    {
        $date_mode = isset($this->post['marklane_date_mode'])
            ? sanitize_key(wp_unslash((string) $this->post['marklane_date_mode']))
            : 'frontmatter';

        if (!in_array($date_mode, array('frontmatter', 'current', 'keep_existing'), true)) {
            return 'frontmatter';
        }

        return $date_mode;
    }

    public function allow_update(): bool
    {
        return !empty($this->post['marklane_allow_update']);
    }

    public function recover_invalid_frontmatter(): bool
    {
        return !empty($this->post['marklane_recover_invalid_frontmatter']);
    }

    public function dry_run(): bool
    {
        if (isset($this->post['marklane_execution_mode'])) {
            return sanitize_key(wp_unslash((string) $this->post['marklane_execution_mode'])) === 'dry_run';
        }

        return isset($this->post['marklane_submit_dry_run']);
    }

    public function get_attachment_id(): int
    {
        return isset($this->post['marklane_attachment_id'])
            ? absint(wp_unslash((string) $this->post['marklane_attachment_id']))
            : 0;
    }

    public function get_selected_upload_count(): int
    {
        return isset($this->post['marklane_selected_upload_count'])
            ? absint(wp_unslash((string) $this->post['marklane_selected_upload_count']))
            : 0;
    }

    /**
     * @return array<int, int>
     */
    public function get_attachment_ids(): array
    {
        $raw_ids = '';
        if (isset($this->post['marklane_attachment_ids'])) {
            $raw_ids = (string) wp_unslash((string) $this->post['marklane_attachment_ids']);
        } elseif (isset($this->post['marklane_attachment_id'])) {
            $raw_ids = (string) wp_unslash((string) $this->post['marklane_attachment_id']);
        }

        if ($raw_ids === '') {
            return array();
        }

        $ids = array();
        foreach (explode(',', $raw_ids) as $raw_id) {
            $attachment_id = absint($raw_id);
            if ($attachment_id > 0) {
                $ids[] = $attachment_id;
            }
        }

        return array_values(array_unique($ids));
    }

    public function get_markdown_input(): ?Marklane_Markdown_Input
    {
        $inputs = $this->get_markdown_inputs();

        return !empty($inputs) ? $inputs[0] : null;
    }

    /**
     * @return array<int, Marklane_Markdown_Input>
     */
    public function get_markdown_inputs(): array
    {
        if (!isset($this->files['marklane_markdown_file']) || !is_array($this->files['marklane_markdown_file'])) {
            return array();
        }

        $file = $this->files['marklane_markdown_file'];
        if (!isset($file['name']) || !is_array($file['name'])) {
            return array(Marklane_Markdown_Input::from_uploaded_file($file));
        }

        $normalized = array();
        $count = count($file['name']);
        for ($index = 0; $index < $count; ++$index) {
            $normalized[] = Marklane_Markdown_Input::from_uploaded_file(
                array(
                    'name' => $file['name'][$index] ?? '',
                    'type' => $file['type'][$index] ?? '',
                    'tmp_name' => $file['tmp_name'][$index] ?? '',
                    'error' => $file['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                    'size' => $file['size'][$index] ?? 0,
                )
            );
        }

        return $normalized;
    }

    /**
     * @return array<string, mixed>
     */
    public function get_uploaded_file(): array
    {
        $input = $this->get_markdown_input();

        return $input instanceof Marklane_Markdown_Input ? $input->to_uploaded_file() : array();
    }

    /**
     * Compatibility bridge for callers that still pass uploaded-file arrays to the importer.
     *
     * @return array<int, array<string, mixed>>
     */
    public function get_uploaded_files(): array
    {
        return array_map(
            static fn (Marklane_Markdown_Input $input): array => $input->to_uploaded_file(),
            $this->get_markdown_inputs()
        );
    }

    private function is_post_request(): bool
    {
        if (!isset($this->server['REQUEST_METHOD'])) {
            return false;
        }

        return sanitize_text_field(wp_unslash((string) $this->server['REQUEST_METHOD'])) === 'POST';
    }

    private function get_action(): string
    {
        return isset($this->post['action'])
            ? sanitize_key(wp_unslash((string) $this->post['action']))
            : '';
    }
}
