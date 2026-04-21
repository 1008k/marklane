<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marklane_Frontmatter_Validator
{
    /**
     * Standard validator for optional frontmatter structures.
     * 
     * @param array<string, mixed> $frontmatter The full frontmatter array.
     * @param array<string, mixed> $whitelist   The current whitelist configuration.
     * @param Marklane_Logger      $logger      The logger instance.
     * @return array<string, mixed> The validated/processed extra data.
     */
    public function validate(array $frontmatter, array $whitelist, Marklane_Logger $logger): array
    {
        $extra_data = isset($frontmatter['meta']) && is_array($frontmatter['meta']) ? $frontmatter['meta'] : array();

        // Standard validation: ensure it is a clean array.
        return is_array($extra_data) ? $extra_data : array();
    }
}
