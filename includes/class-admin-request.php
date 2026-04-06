<?php

if (!defined('ABSPATH')) {
    exit;
}

final class MUI_Admin_Request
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

        return isset($this->post['mui_submit_import'])
            || $this->get_action() === 'mui_import_markdown';
    }

    public function get_status_mode(): string
    {
        $status_mode = isset($this->post['mui_status_mode'])
            ? sanitize_key(wp_unslash((string) $this->post['mui_status_mode']))
            : 'frontmatter';

        if (!in_array($status_mode, array('frontmatter', 'draft', 'publish'), true)) {
            return 'frontmatter';
        }

        return $status_mode;
    }

    public function allow_update(): bool
    {
        return !empty($this->post['mui_allow_update']);
    }

    public function dry_run(): bool
    {
        return !empty($this->post['mui_dry_run']);
    }

    public function get_attachment_id(): int
    {
        return isset($this->post['mui_attachment_id'])
            ? absint(wp_unslash((string) $this->post['mui_attachment_id']))
            : 0;
    }

    /**
     * @return array<string, mixed>
     */
    public function get_uploaded_file(): array
    {
        if (!isset($this->files['mui_markdown_file']) || !is_array($this->files['mui_markdown_file'])) {
            return array();
        }

        return $this->files['mui_markdown_file'];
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
