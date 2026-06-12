<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marklane_Extended_Markdown_Integration
{
    public const OPTION_KEY = 'marklane_enable_extended_markdown';
    private const STYLE_HANDLE = 'marklane-extended-markdown';
    private const SCRIPT_HANDLE = 'marklane-extended-markdown';

    public function register(): void
    {
        add_action('wp_enqueue_scripts', array($this, 'enqueue_assets'));
    }

    public static function is_enabled(): bool
    {
        return (bool) apply_filters(
            'marklane_enable_extended_markdown',
            (bool) get_option(self::OPTION_KEY, false)
        );
    }

    public static function update_enabled(bool $enabled): void
    {
        update_option(self::OPTION_KEY, $enabled ? '1' : '0');
    }

    public function enqueue_assets(): void
    {
        if (!self::is_enabled()) {
            return;
        }

        $style_path = MARKLANE_PLUGIN_PATH . 'assets/extended-markdown.css';
        $script_path = MARKLANE_PLUGIN_PATH . 'assets/extended-markdown.js';
        wp_enqueue_style(
            self::STYLE_HANDLE,
            MARKLANE_PLUGIN_URL . 'assets/extended-markdown.css',
            array(),
            file_exists($style_path) ? (string) filemtime($style_path) : false
        );
        wp_enqueue_script(
            self::SCRIPT_HANDLE,
            MARKLANE_PLUGIN_URL . 'assets/extended-markdown.js',
            array(),
            file_exists($script_path) ? (string) filemtime($script_path) : false,
            true
        );
    }
}
