<?php

if (!defined('ABSPATH')) {
    exit;
}

class Marklane_Frontmatter_Validator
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
        if (array_key_exists('meta', $frontmatter)) {
            throw new Marklane_Frontmatter_Exception('`meta` is no longer supported.', array('meta'));
        }

        return array();
    }
}
