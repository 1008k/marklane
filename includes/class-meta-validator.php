<?php

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This file builds validation exception strings for server-side handling, not direct output.
class MUI_Meta_Validator
{
    /**
     * @param array<string, mixed> $frontmatter
     * @param array<string, mixed> $whitelist
     * @return array<string, mixed>
     */
    public function validate(array $frontmatter, array $whitelist, MUI_Logger $logger): array
    {
        if (!array_key_exists('meta', $frontmatter)) {
            return array();
        }

        throw new MUI_Frontmatter_Exception(__('`meta` is no longer supported.', 'markdown-upload-importer'), array('meta'));
    }
}
// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
