<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marklane_Extended_Markdown_Integration
{
    public const OPTION_KEY = 'marklane_enable_extended_markdown';
    private const STYLE_HANDLE = 'marklane-extended-markdown';
    private const SCRIPT_HANDLE = 'marklane-extended-markdown';

    private bool $detected_callout = false;

    public function register(): void
    {
        add_action('wp', array($this, 'detect_callouts_in_main_query'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_assets'));
        add_filter('the_content', array($this, 'track_callout_usage_in_content'), 1);
        add_action('wp_footer', array($this, 'enqueue_assets'), 1);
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

    public function track_callout_usage_in_content(string $content): string
    {
        if ($this->content_has_callout($content)) {
            $this->detected_callout = true;
        }

        return $content;
    }

    public function enqueue_assets(): void
    {
        if (!$this->should_enqueue_assets()) {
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
        wp_add_inline_script(
            self::SCRIPT_HANDLE,
            'window.marklaneCalloutLabels = ' . wp_json_encode(array(
                'note' => __('Note', 'marklane'),
                'tip' => __('Tip', 'marklane'),
                'info' => __('Info', 'marklane'),
                'important' => __('Important', 'marklane'),
                'warning' => __('Warning', 'marklane'),
                'caution' => __('Caution', 'marklane'),
                'danger' => __('Danger', 'marklane'),
            )) . ';',
            'before'
        );
    }

    public function detect_callouts_in_main_query(): void
    {
        $posts = $this->get_main_query_posts();
        foreach ($posts as $post) {
            if (!isset($post->post_content) || !is_string($post->post_content)) {
                continue;
            }

            if ($this->content_has_callout($post->post_content)) {
                $this->detected_callout = true;
                return;
            }
        }
    }

    public function should_enqueue_assets(): bool
    {
        return self::is_enabled()
            && $this->detected_callout
            && file_exists(MARKLANE_PLUGIN_PATH . 'assets/extended-markdown.css')
            && file_exists(MARKLANE_PLUGIN_PATH . 'assets/extended-markdown.js');
    }

    public function content_has_callout(string $content): bool
    {
        if ($content === '') {
            return false;
        }

        if (preg_match('/\bclass\s*=\s*["\'][^"\']*\bmarklane-callout\b[^"\']*["\']/i', $content) === 1) {
            return true;
        }

        if (preg_match_all('/<blockquote\b[^>]*>(?:(?!<\/blockquote>).)*\[!([A-Za-z_-]+)\]/is', $content, $matches) !== false) {
            foreach ($matches[1] as $type) {
                if ($this->is_supported_callout_type($this->normalize_callout_type((string) $type))) {
                    return true;
                }
            }
        }

        return false;
    }

    private function normalize_callout_type(string $type): string
    {
        $normalized = strtolower(sanitize_key($type));
        $aliases = array(
            'abstract' => 'note',
            'attention' => 'warning',
            'bug' => 'danger',
            'caution' => 'caution',
            'danger' => 'danger',
            'error' => 'danger',
            'failure' => 'danger',
            'fail' => 'danger',
            'faq' => 'tip',
            'help' => 'tip',
            'hint' => 'tip',
            'info' => 'info',
            'important' => 'important',
            'missing' => 'danger',
            'note' => 'note',
            'question' => 'tip',
            'quote' => 'note',
            'seealso' => 'info',
            'success' => 'tip',
            'summary' => 'note',
            'tip' => 'tip',
            'todo' => 'info',
            'warning' => 'warning',
        );

        return $aliases[$normalized] ?? $normalized;
    }

    private function is_supported_callout_type(string $type): bool
    {
        return in_array($type, array('note', 'tip', 'info', 'important', 'warning', 'caution', 'danger'), true);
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
