<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marklane_Mermaid_Integration
{
    public const OPTION_KEY = 'marklane_enable_mermaid';

    private const MERMAID_HANDLE = 'marklane-mermaid';
    private const BRIDGE_HANDLE = 'marklane-mermaid-renderer';

    private bool $detected_mermaid = false;

    public function register(): void
    {
        add_action('wp', array($this, 'detect_mermaid_in_main_query'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_assets'), 20);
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

        $mermaid_version = defined('MARKLANE_VERSION') ? MARKLANE_VERSION : false;
        $bridge_path = MARKLANE_PLUGIN_PATH . 'assets/mermaid-render.js';

        wp_enqueue_script(
            self::MERMAID_HANDLE,
            $mermaid_src,
            array(),
            $mermaid_version,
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
                    'selector' => 'pre code.language-mermaid, pre.language-mermaid',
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

    public function detect_mermaid_in_main_query(): void
    {
        $posts = $this->get_main_query_posts();
        foreach ($posts as $post) {
            if (!isset($post->post_content) || !is_string($post->post_content)) {
                continue;
            }

            if ($this->content_has_mermaid($post->post_content)) {
                $this->detected_mermaid = true;
                return;
            }
        }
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
        if ($content === '') {
            return false;
        }

        return preg_match('/<(pre|code)\b[^>]*\bclass\s*=\s*["\'][^"\']*\blanguage-mermaid\b[^"\']*["\'][^>]*>/i', $content) === 1;
    }

    private function resolve_script_url(): string
    {
        $default_script_url = '';
        if ($this->has_local_script_asset()) {
            $default_script_url = MARKLANE_PLUGIN_URL . 'assets/vendor/mermaid.min.js';
        }

        return (string) apply_filters(
            'marklane_mermaid_script_src',
            $default_script_url
        );
    }

    private function has_local_script_asset(): bool
    {
        return file_exists(MARKLANE_PLUGIN_PATH . 'assets/vendor/mermaid.min.js');
    }

    /**
     * @return array<int, WP_Post>
     */
    private function get_main_query_posts(): array
    {
        global $wp_query;

        if (!isset($wp_query) || !($wp_query instanceof WP_Query) || empty($wp_query->posts) || !is_array($wp_query->posts)) {
            return array();
        }

        return array_values(
            array_filter(
                $wp_query->posts,
                static fn ($post): bool => $post instanceof WP_Post
            )
        );
    }
}
