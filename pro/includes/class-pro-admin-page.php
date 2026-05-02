<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marklane_Pro_Admin_Page extends Marklane_Admin_Page
{
    private Marklane_Pro_Batch_Importer $batch_importer;

    public function __construct(Marklane_Importer $importer, Marklane_Pro_Batch_Importer $batch_importer)
    {
        parent::__construct($importer);
        $this->batch_importer = $batch_importer;
    }

    protected function get_text_domain(): string
    {
        return 'marklane-pro';
    }

    protected function get_ajax_action(): string
    {
        return 'marklane_pro_import_markdown';
    }

    protected function get_nonce_action(): string
    {
        return 'marklane_pro_import_markdown';
    }

    protected function is_custom_processor_active(): bool
    {
        return true;
    }

    protected function get_page_intro_text(): string
    {
        return __('Import Markdown and YAML frontmatter into existing WordPress posts. Batch import is available while Marklane Pro is active.', 'marklane-pro');
    }

    /**
     * @param array<int, array<string, mixed>> $markdown_files
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    protected function process_markdown_files(array $markdown_files, array $options): array
    {
        if (count($markdown_files) > 1) {
            return $this->batch_importer->process($markdown_files, $options);
        }

        return parent::process_markdown_files($markdown_files, $options);
    }
}
