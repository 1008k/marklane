<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marklane_Math_Integration
{
    public const OPTION_KEY = 'marklane_enable_math';

    private const TEMML_SCRIPT_HANDLE = 'marklane-temml';
    private const STYLE_HANDLE = 'marklane-math-renderer';
    private const RENDERER_HANDLE = 'marklane-math-renderer';

    private bool $detected_math = false;

    public function register(): void
    {
        add_action('wp', array($this, 'detect_math_in_main_query'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_assets'), 20);
        add_filter('the_content', array($this, 'track_math_usage_in_content'), 1);
        add_action('wp_footer', array($this, 'enqueue_assets'), 1);
    }

    public static function is_enabled(): bool
    {
        return (bool) apply_filters(
            'marklane_enable_math',
            (bool) get_option(self::OPTION_KEY, false)
        );
    }

    public static function update_enabled(bool $enabled): void
    {
        update_option(self::OPTION_KEY, $enabled ? '1' : '0');
    }

    public function track_math_usage_in_content(string $content): string
    {
        if ($this->content_has_math($content)) {
            $this->detected_math = true;
        }

        return $content;
    }

    public function enqueue_assets(): void
    {
        if (!$this->should_enqueue_assets()) {
            return;
        }

        $temml_script_path = MARKLANE_PLUGIN_PATH . 'assets/vendor/temml.min.js';
        $style_path = MARKLANE_PLUGIN_PATH . 'assets/math-render.css';
        $renderer_path = MARKLANE_PLUGIN_PATH . 'assets/math-render.js';

        wp_enqueue_script(
            self::TEMML_SCRIPT_HANDLE,
            MARKLANE_PLUGIN_URL . 'assets/vendor/temml.min.js',
            array(),
            file_exists($temml_script_path) ? (string) filemtime($temml_script_path) : false,
            array('strategy' => 'defer', 'in_footer' => true)
        );

        wp_enqueue_style(
            self::STYLE_HANDLE,
            MARKLANE_PLUGIN_URL . 'assets/math-render.css',
            array(),
            file_exists($style_path) ? (string) filemtime($style_path) : false
        );

        wp_enqueue_script(
            self::RENDERER_HANDLE,
            MARKLANE_PLUGIN_URL . 'assets/math-render.js',
            array(self::TEMML_SCRIPT_HANDLE),
            file_exists($renderer_path) ? (string) filemtime($renderer_path) : false,
            array('strategy' => 'defer', 'in_footer' => true)
        );
    }

    public function detect_math_in_main_query(): void
    {
        $posts = $this->get_main_query_posts();
        foreach ($posts as $post) {
            if (!isset($post->post_content) || !is_string($post->post_content)) {
                continue;
            }

            if ($this->content_has_math($post->post_content)) {
                $this->detected_math = true;
                return;
            }
        }
    }

    public function should_enqueue_assets(): bool
    {
        return self::is_enabled()
            && $this->detected_math
            && file_exists(MARKLANE_PLUGIN_PATH . 'assets/vendor/temml.min.js')
            && file_exists(MARKLANE_PLUGIN_PATH . 'assets/math-render.css')
            && file_exists(MARKLANE_PLUGIN_PATH . 'assets/math-render.js');
    }

    public function content_has_math(string $content): bool
    {
        return $content !== '' && preg_match('/class="[^"]*\bmarklane-math(?=[[:space:]]|")[^"]*"/i', $content) === 1;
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
