<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marklane_Extended_Markdown_Integration
{
    public const OPTION_KEY = 'marklane_enable_extended_markdown';
    private const STYLE_HANDLE = 'marklane-extended-markdown';

    private bool $detected_callout = false;

    public function register(): void
    {
        add_action('wp', array($this, 'detect_callouts_in_main_query'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_assets'));
        add_filter('the_content', array($this, 'render_callouts'), 20);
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

    public function render_callouts(string $content): string
    {
        if (is_admin() || is_feed() || (defined('REST_REQUEST') && REST_REQUEST) || !self::is_enabled()) {
            return $content;
        }

        if (!$this->content_has_callout($content)) {
            if (str_contains($content, 'marklane-details')) {
                $this->detected_callout = true;
            }
            return $content;
        }

        $this->detected_callout = true;
        if (!class_exists(DOMDocument::class)) {
            return $content;
        }

        // Only replace complete blockquote fragments. Leave all other source bytes intact.
        // Tokenize quoted attributes and comments before locating matching closing tags.
        $pattern = '~<!--.*?-->|<![^>]*>|</?([a-z][a-z0-9:-]*)\b(?:[^<>"\']|"[^"]*"|\'[^\']*\')*>~is';
        if (preg_match_all($pattern, $content, $tokens, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === false) {
            return $content;
        }

        $start = null;
        $depth = 0;
        $raw = '';
        $replacements = array();
        foreach ($tokens as $token) {
            $tag = strtolower($token[1][0] ?? '');
            $closing = str_starts_with($token[0][0], '</');
            if ($raw !== '') {
                if ($closing && $tag === $raw) {
                    $raw = '';
                }
                continue;
            }
            if (!$closing && in_array($tag, array('script', 'style', 'textarea', 'title', 'xmp', 'iframe', 'noembed', 'noframes', 'noscript', 'pre', 'code', 'template', 'svg', 'math'), true)) {
                $raw = $tag;
                continue;
            }
            if ($tag !== 'blockquote') {
                continue;
            }
            if (!$closing) {
                if ($depth === 0) {
                    $start = $token[0][1];
                }
                ++$depth;
                continue;
            }
            if ($depth === 0 || $start === null) {
                continue;
            }
            --$depth;
            if ($depth !== 0) {
                continue;
            }
            $length = $token[0][1] + strlen($token[0][0]) - $start;
            $fragment = substr($content, $start, $length);
            if ($this->content_has_callout($fragment)) {
                $replacement = $this->render_callout_fragment($fragment);
                if ($replacement !== $fragment) {
                    $replacements[] = array($start, $length, $replacement);
                }
            }
            $start = null;
        }

        foreach (array_reverse($replacements) as [$offset, $length, $replacement]) {
            $content = substr_replace($content, $replacement, $offset, $length);
        }

        return $content;
    }

    // phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHP DOM extension properties use fixed names.
    private function render_callout_fragment(string $fragment): string
    {
        // DOMDocument uses the HTML4 entity table and can silently change HTML5
        // character references. Do not serialize fragments with unsupported references.
        if ($this->has_unsupported_character_references($fragment)) {
            return $fragment;
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous_errors = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadHTML(
                '<?xml encoding="UTF-8"><div id="marklane-render-root">' . $fragment . '</div>',
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
            );
            if (!$loaded) {
                return $fragment;
            }

            $root = $document->getElementById('marklane-render-root');
            if (!$root instanceof DOMElement || $root->childNodes->length !== 1) {
                return $fragment;
            }

            $quote = $root->firstChild;
            if (!$quote instanceof DOMElement || $quote->tagName !== 'blockquote') {
                return $fragment;
            }

            // The legacy HTML parser reports HTML5 element names as unknown (801).
            // Preserve the original fragment for all other parser diagnostics.
            foreach (libxml_get_errors() as $diagnostic) {
                if ($diagnostic->code !== 801) {
                    return $fragment;
                }
            }

            $renderer = new Marklane_Callout_Renderer();
            $changed = false;
            foreach ($root->getElementsByTagName('blockquote') as $blockquote) {
                $before = $document->saveHTML($blockquote);
                $renderer->enhance_alert_blockquote($document, $blockquote);
                $this->add_callout_label($document, $blockquote);
                if ($document->saveHTML($blockquote) !== $before) {
                    $changed = true;
                }
            }

            if (!$changed) {
                return $fragment;
            }

            $html = $document->saveHTML($quote);
            return is_string($html) ? $html : $fragment;
        } catch (Throwable $error) {
            return $fragment;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous_errors);
        }
    }

    private function has_unsupported_character_references(string $fragment): bool
    {
        if (preg_match_all('/&[A-Za-z][A-Za-z0-9]*;/', $fragment, $matches) === false) {
            return true;
        }

        foreach ($matches[0] as $reference) {
            $html4 = html_entity_decode($reference, ENT_QUOTES | ENT_HTML401, 'UTF-8');
            $html5 = html_entity_decode($reference, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($html4 !== $html5) {
                return true;
            }
        }

        return false;
    }

    private function add_callout_label(DOMDocument $document, DOMElement $quote): void
    {
        $classes = preg_split('/\s+/', trim($quote->getAttribute('class')));
        if ($classes === false) {
            return;
        }
        if (!in_array('marklane-callout', $classes, true)) {
            return;
        }

        $label = '';
        foreach (array('note', 'tip', 'info', 'important', 'warning', 'caution', 'danger') as $type) {
            if (in_array('marklane-callout-' . $type, $classes, true)) {
                $label = ucfirst($type);
                break;
            }
        }
        if ($label === '') {
            return;
        }

        foreach ($quote->childNodes as $child) {
            if (!$child instanceof DOMElement || !$this->has_class($child, 'marklane-callout__title')) {
                continue;
            }
            if (strcasecmp(trim($child->textContent), $label) === 0) {
                return;
            }
            foreach ($child->getElementsByTagName('*') as $descendant) {
                if ($this->has_class($descendant, 'marklane-callout__accessible-type')) {
                    return;
                }
            }
            $accessible_type = $document->createElement('span');
            $accessible_type->setAttribute('class', 'marklane-callout__accessible-type');
            $accessible_type->appendChild($document->createTextNode($label . ': '));
            $child->insertBefore($accessible_type, $child->firstChild);
            return;
        }

        $title = $document->createElement('div');
        $title->setAttribute('class', 'marklane-callout__title');
        $title->appendChild($document->createTextNode($label));
        $quote->insertBefore($title, $quote->firstChild);
    }

    private function has_class(DOMElement $element, string $class_name): bool
    {
        $classes = preg_split('/\s+/', trim($element->getAttribute('class')));
        return is_array($classes) && in_array($class_name, $classes, true);
    }
    // phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

    public function enqueue_assets(): void
    {
        if (!$this->should_enqueue_assets()) {
            return;
        }

        $style_path = MARKLANE_PLUGIN_PATH . 'assets/extended-markdown.css';
        wp_enqueue_style(
            self::STYLE_HANDLE,
            MARKLANE_PLUGIN_URL . 'assets/extended-markdown.css',
            array(),
            file_exists($style_path) ? (string) filemtime($style_path) : false
        );
    }

    public function detect_callouts_in_main_query(): void
    {
        $posts = $this->get_main_query_posts();
        foreach ($posts as $post) {
            if (!isset($post->post_content) || !is_string($post->post_content)) {
                continue;
            }

            if ($this->content_has_callout($post->post_content) || str_contains($post->post_content, 'marklane-details')) {
                $this->detected_callout = true;
                return;
            }
        }
    }

    public function should_enqueue_assets(): bool
    {
        return self::is_enabled()
            && $this->detected_callout
            && file_exists(MARKLANE_PLUGIN_PATH . 'assets/extended-markdown.css');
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
        return (new Marklane_Callout_Renderer())->normalize_callout_type($type);
    }

    private function is_supported_callout_type(string $type): bool
    {
        return (new Marklane_Callout_Renderer())->is_supported_callout_type($type);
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
