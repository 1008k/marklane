<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marklane_Mermaid_Integration
{
    public const OPTION_KEY = 'marklane_enable_mermaid';
    public const SCRIPT_URL_OPTION_KEY = 'marklane_mermaid_script_url';

    private const MERMAID_HANDLE = 'marklane-mermaid';
    private const BRIDGE_HANDLE = 'marklane-mermaid-renderer';

    private bool $detected_mermaid = false;

    public function register(): void
    {
        add_filter('the_content', array($this, 'track_mermaid_usage_in_content'), 1);
        add_action('wp_footer', array($this, 'enqueue_assets'), 1);
    }

    public static function is_enabled(): bool
    {
        return (bool) get_option(self::OPTION_KEY, false);
    }

    public static function update_enabled(bool $enabled): void
    {
        update_option(self::OPTION_KEY, $enabled ? '1' : '0');
    }

    public static function get_script_url(): string
    {
        return (string) get_option(self::SCRIPT_URL_OPTION_KEY, '');
    }

    public static function update_script_url(string $script_url): void
    {
        update_option(self::SCRIPT_URL_OPTION_KEY, esc_url_raw($script_url));
    }

    public function track_mermaid_usage_in_content(string $content): string
    {
        if ($this->content_has_mermaid($content)) {
            $this->detected_mermaid = true;
        }

        return $content;
    }

    public function enqueue_assets(): void
    {
        if (!$this->should_enqueue_assets()) {
            return;
        }

        $mermaid_src = $this->resolve_script_url();
        if ($mermaid_src === '') {
            return;
        }

        $bridge_path = MARKLANE_PLUGIN_PATH . 'assets/mermaid-render.js';

        wp_enqueue_script(
            self::MERMAID_HANDLE,
            $mermaid_src,
            array(),
            null,
            true
        );

        wp_enqueue_script(
            self::BRIDGE_HANDLE,
            MARKLANE_PLUGIN_URL . 'assets/mermaid-render.js',
            array(self::MERMAID_HANDLE),
            file_exists($bridge_path) ? (string) filemtime($bridge_path) : false,
            true
        );

        wp_add_inline_script(
            self::BRIDGE_HANDLE,
            'window.marklaneMermaidConfig = ' . wp_json_encode(
                array(
                    'selector' => 'pre code.language-mermaid',
                    'mermaidConfig' => array(
                        'startOnLoad' => false,
                        'securityLevel' => 'strict',
                    ),
                ),
                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
            ) . ';',
            'before'
        );
    }

    public function should_enqueue_assets(): bool
    {
        if (!self::is_enabled() || !$this->detected_mermaid) {
            return false;
        }

        return $this->resolve_script_url() !== '';
    }

    public function content_has_mermaid(string $content): bool
    {
        return $content !== '' && preg_match('/<code[^>]*class="[^"]*\blanguage-mermaid\b[^"]*"[^>]*>/i', $content) === 1;
    }

    private function resolve_script_url(): string
    {
        return (string) apply_filters(
            'marklane_mermaid_script_src',
            self::get_script_url()
        );
    }
}
