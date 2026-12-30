<?php

if (!defined('ABSPATH')) {
    exit;
}

use League\CommonMark\Event\DocumentPreRenderEvent;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\GithubFlavoredMarkdownConverter;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This file builds exception and warning strings for server-side handling, not direct output.
final class Marklane_Markdown_Converter
{
    private const STRONG_BOUNDARY_COMMENT = '<!--marklane-strong-boundary-->';

    public function __construct(private readonly ?Marklane_Link_Cards $link_cards = null)
    {
    }

    /**
     * @param (callable(string): array<string, scalar>)|null $resolve_image
     * @param array<string, array{title: string, description: string, image: string}> $saved_link_cards
     * @return array{html: string, warnings: array<int, string>, resolved_images: array<int, array<string, scalar>>, link_cards: array<string, array{title: string, description: string, image: string}>}
     */
    public function convert(string $markdown, string $saved_html = '', ?callable $resolve_image = null, array $saved_link_cards = array()): array
    {
        if (!class_exists(GithubFlavoredMarkdownConverter::class)) {
            throw new RuntimeException(__('Markdown converter not found. Run `composer install`.', 'marklane'));
        }

        $converter = new GithubFlavoredMarkdownConverter(
            array(
                'html_input' => 'allow',
                'allow_unsafe_links' => false,
            )
        );

        $warnings = array();
        $resolved_images = array();
        $link_cards = array();
        $converter->getEnvironment()->addEventListener(
            DocumentPreRenderEvent::class,
            static function (DocumentPreRenderEvent $event) use ($resolve_image, &$resolved_images, &$warnings): void {
                foreach ($event->getDocument()->iterator() as $node) {
                    if (!$node instanceof Image) {
                        continue;
                    }

                    $reference = $node->getUrl();
                    if (!Marklane_Media_Resolver::is_relative_media_reference($reference)) {
                        continue;
                    }

                    if ($resolve_image !== null) {
                        $resolution = $resolve_image($reference);
                        $resolved_images[] = $resolution;
                        if (($resolution['status'] ?? '') === 'resolved' && isset($resolution['url'])) {
                            $node->setUrl((string) $resolution['url']);
                            continue;
                        }
                    }

                    if (empty($warnings)) {
                        $warnings[] = __('Some relative image paths could not be resolved automatically.', 'marklane');
                    }
                }
            }
        );
        $enabled_profiles = $this->get_enabled_extended_markdown_profiles($markdown);
        $math_enabled = class_exists(Marklane_Math_Integration::class) && Marklane_Math_Integration::is_enabled();
        $normalized_markdown = $this->normalize_cjk_strong_boundaries($markdown);
        $normalized_markdown = $this->normalize_optional_markdown_blocks($normalized_markdown, $enabled_profiles, $math_enabled);
        if (Marklane_Link_Cards::is_enabled()) {
            ($this->link_cards ?? new Marklane_Link_Cards())->extend_converter(
                $converter,
                $normalized_markdown,
                $saved_html,
                static function (string $warning) use (&$warnings): void {
                    $warnings[] = $warning;
                },
                $saved_link_cards,
                static function (string $url, array $metadata) use (&$link_cards): void {
                    $link_cards[$url] = $metadata;
                }
            );
        }
        $html = (string) $converter->convert($normalized_markdown);
        $html = str_replace(self::STRONG_BOUNDARY_COMMENT, '', $html);
        if (isset($enabled_profiles['blockquote_alerts'])) {
            $html = $this->enhance_alert_blockquotes($html);
        }

        return array(
            'html' => wp_kses_post($html),
            'warnings' => $warnings,
            'resolved_images' => $resolved_images,
            'link_cards' => $link_cards,
        );
    }

    /**
     * @return array<string, bool>
     */
    private function get_enabled_extended_markdown_profiles(string $markdown): array
    {
        if (!class_exists(Marklane_Extended_Markdown_Integration::class) || !Marklane_Extended_Markdown_Integration::is_enabled()) {
            return array();
        }

        $profiles = apply_filters(
            'marklane_extended_markdown_profiles',
            array(
                'blockquote_alerts',
                'colon_callouts',
                'colon_details',
            ),
            $markdown
        );
        if (!is_array($profiles) || empty($profiles)) {
            return array();
        }

        return array_fill_keys(array_map('strval', $profiles), true);
    }

    /**
     * @param array<string, bool> $enabled_profiles
     */
    private function normalize_optional_markdown_blocks(string $markdown, array $enabled_profiles, bool $math_enabled): string
    {
        if (empty($enabled_profiles) && !$math_enabled) {
            return $markdown;
        }

        $lines = preg_split('/\r\n|\r|\n/', $markdown);
        if (!is_array($lines)) {
            return $markdown;
        }

        $rendered = array();
        $fence_marker = '';
        $line_count = count($lines);

        for ($index = 0; $index < $line_count; ++$index) {
            $line = $lines[$index];

            if ($fence_marker === '' && $this->is_fence_line($line)) {
                $fence_marker = $this->get_fence_marker($line);
                $rendered[] = $line;
                continue;
            }

            if ($fence_marker !== '') {
                $rendered[] = $line;
                if ($this->is_matching_fence_line($line, $fence_marker)) {
                    $fence_marker = '';
                }
                continue;
            }

            if (isset($enabled_profiles['colon_callouts']) || isset($enabled_profiles['colon_details'])) {
                $container = $this->consume_colon_container($lines, $index, $enabled_profiles, $math_enabled);
                if ($container !== null) {
                    $rendered[] = $container;
                    continue;
                }
            }

            if ($math_enabled) {
                $math_block = $this->consume_math_block($lines, $index);
                if ($math_block !== null) {
                    $rendered[] = $math_block;
                    continue;
                }
            }

            $rendered[] = $line;
        }

        return implode("\n", $rendered);
    }

    /**
     * @param array<int, string> $lines
     */
    private function consume_math_block(array $lines, int &$index): ?string
    {
        $parsed_line = $this->parse_blockquote_prefixed_line($lines[$index]);
        $current_line = trim($parsed_line['content']);
        if (strlen($current_line) > 4 && substr($current_line, 0, 2) === '$$' && substr($current_line, -2) === '$$') {
            return $this->prefix_blockquote_line($parsed_line['prefix'], $this->render_math_block(substr($current_line, 2, -2)));
        }

        if ($current_line !== '$$') {
            return null;
        }

        $body_lines = array();
        $line_count = count($lines);
        for ($next = $index + 1; $next < $line_count; ++$next) {
            $next_line = $this->parse_blockquote_prefixed_line($lines[$next]);
            if (trim($next_line['content']) === '$$') {
                $index = $next;
                return $this->prefix_blockquote_line($parsed_line['prefix'], $this->render_math_block(implode("\n", $body_lines)));
            }

            $body_lines[] = $next_line['content'];
        }

        return null;
    }

    private function render_math_block(string $math): ?string
    {
        $math = trim($math);
        if ($math === '') {
            return null;
        }

        return '<div class="marklane-math">' . htmlspecialchars($math, ENT_NOQUOTES, 'UTF-8') . '</div>';
    }

    /**
     * @return array{prefix: string, content: string}
     */
    private function parse_blockquote_prefixed_line(string $line): array
    {
        if (preg_match('/^(\s*(?:>\s*)+)(.*)$/', $line, $matches) !== 1) {
            return array(
                'prefix' => '',
                'content' => $line,
            );
        }

        return array(
            'prefix' => (string) $matches[1],
            'content' => (string) $matches[2],
        );
    }

    private function prefix_blockquote_line(string $prefix, ?string $line): ?string
    {
        if ($line === null || $prefix === '') {
            return $line;
        }

        return $prefix . $line;
    }

    private function enhance_alert_blockquotes(string $html): string
    {
        if (!class_exists(DOMDocument::class)) {
            return $html;
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous_errors = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML(
            '<?xml encoding="UTF-8"><div id="marklane-html-root">' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous_errors);
        if (!$loaded) {
            return $html;
        }

        $root = $document->getElementById('marklane-html-root');
        if (!$root instanceof DOMElement) {
            return $html;
        }

        $blockquotes = array();
        foreach ($document->getElementsByTagName('blockquote') as $blockquote) {
            $blockquotes[] = $blockquote;
        }

        foreach ($blockquotes as $blockquote) {
            if ($blockquote instanceof DOMElement) {
                $this->enhance_alert_blockquote($document, $blockquote);
            }
        }

        // phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHP DOM extension property names are fixed by the platform API.
        $rendered = '';
        foreach ($root->childNodes as $child) {
            $rendered .= (string) $document->saveHTML($child);
        }

        return $rendered;
    }

    private function enhance_alert_blockquote(DOMDocument $document, DOMElement $blockquote): void
    {
        if (strpos(' ' . $blockquote->getAttribute('class') . ' ', ' marklane-callout ') !== false) {
            return;
        }

        $first_paragraph = $this->get_first_child_element($blockquote, 'p');
        if (!$first_paragraph instanceof DOMElement) {
            return;
        }

        $marker = $this->find_alert_marker($first_paragraph);
        if ($marker === null || !$this->is_supported_callout_type($marker['type'])) {
            return;
        }

        $marker['node']->nodeValue = str_replace($marker['original'], '', $marker['node']->nodeValue);
        $this->remove_leading_break($first_paragraph);

        $classes = trim($blockquote->getAttribute('class') . ' marklane-callout marklane-callout-' . $marker['type']);
        $blockquote->setAttribute('class', $classes);
        if ($marker['title'] !== '') {
            $title = $document->createElement('div');
            $title->setAttribute('class', 'marklane-callout__title');
            $title->appendChild($document->createTextNode($marker['title']));
            $blockquote->insertBefore($title, $blockquote->firstChild);
        }

        if (trim($first_paragraph->textContent) === '' && $first_paragraph->getElementsByTagName('*')->length === 0) {
            $blockquote->removeChild($first_paragraph);
        }
    }

    private function get_first_child_element(DOMElement $element, string $tag_name): ?DOMElement
    {
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement && strtolower($child->tagName) === $tag_name) {
                return $child;
            }
        }

        return null;
    }

    /**
     * @return array{node: DOMText, type: string, title: string, original: string}|null
     */
    private function find_alert_marker(DOMNode $node): ?array
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                if (preg_match('/^\s*\[!([A-Za-z_-]+)\]([+-])?[ \t]*(.*?)(?:\r?\n|$)/', $child->nodeValue, $matches) === 1) {
                    return array(
                        'node' => $child,
                        'type' => $this->normalize_callout_type((string) $matches[1]),
                        'title' => isset($matches[3]) ? trim((string) $matches[3]) : '',
                        'original' => (string) $matches[0],
                    );
                }

                if (trim($child->nodeValue) !== '') {
                    return null;
                }
            }

            if ($child->hasChildNodes()) {
                $marker = $this->find_alert_marker($child);
                if ($marker !== null) {
                    return $marker;
                }
            }
        }

        return null;
    }

    private function remove_leading_break(DOMElement $paragraph): void
    {
        $node = $paragraph->firstChild;
        while ($node instanceof DOMText && trim($node->nodeValue) === '') {
            $node = $node->nextSibling;
        }

        if ($node instanceof DOMElement && strtolower($node->tagName) === 'br') {
            $paragraph->removeChild($node);
        }
    }
    // phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

    /**
     * @param array<int, string> $lines
     * @param array<string, bool> $enabled_profiles
     */
    private function consume_colon_container(array $lines, int &$index, array $enabled_profiles, bool $math_enabled): ?string
    {
        $line = $lines[$index];
        if (preg_match('/^\s*:::\s*(.+?)\s*$/', $line, $matches) !== 1) {
            return null;
        }

        $raw_directive = trim((string) $matches[1]);
        if ($raw_directive === '') {
            return null;
        }

        $parsed = $this->parse_colon_directive($raw_directive);
        if ($parsed === null) {
            return null;
        }

        $type = $parsed['type'];
        if ($type === 'details' && !isset($enabled_profiles['colon_details'])) {
            return null;
        }
        if ($type !== 'details' && !isset($enabled_profiles['colon_callouts'])) {
            return null;
        }

        $body_lines = array();
        $line_count = count($lines);
        $fence_marker = '';

        for ($next = $index + 1; $next < $line_count; ++$next) {
            $body_line = $lines[$next];

            if ($fence_marker === '' && trim($body_line) === ':::') {
                break;
            }

            if ($fence_marker === '' && $this->is_fence_line($body_line)) {
                $fence_marker = $this->get_fence_marker($body_line);
            } elseif ($fence_marker !== '' && $this->is_matching_fence_line($body_line, $fence_marker)) {
                $fence_marker = '';
            }

            $body_lines[] = $body_line;
        }

        if ($next >= $line_count || trim($lines[$next]) !== ':::') {
            return null;
        }

        $index = $next;
        $body = implode("\n", $body_lines);

        if ($type === 'details') {
            return $this->render_details_markdown(
                $parsed['title'] !== '' ? $parsed['title'] : __('Details', 'marklane'),
                $body,
                $math_enabled
            );
        }

        return $this->render_alert_blockquote_markdown(
            $type,
            $parsed['title'],
            $body,
            $math_enabled
        );
    }

    /**
     * @return array{type: string, title: string}|null
     */
    private function parse_colon_directive(string $directive): ?array
    {
        if (preg_match('/^\{\s*\.callout-([A-Za-z_-]+)(.*?)\}$/', $directive, $matches) === 1) {
            $title = '';
            if (preg_match('/title="([^"]*)"/', (string) $matches[2], $title_match) === 1) {
                $title = (string) $title_match[1];
            }

            return array(
                'type' => $this->normalize_callout_type((string) $matches[1]),
                'title' => $title,
            );
        }

        if (preg_match('/^([A-Za-z_-]+)(?:\[([^\]]*)])?(?:\s+(.*))?$/', $directive, $matches) !== 1) {
            return null;
        }

        $name = strtolower((string) $matches[1]);
        $bracket_title = isset($matches[2]) ? trim((string) $matches[2]) : '';
        $tail = isset($matches[3]) ? trim((string) $matches[3]) : '';

        if ($name === 'message') {
            return array(
                'type' => $tail === 'alert' ? 'warning' : 'note',
                'title' => $bracket_title,
            );
        }

        if ($name === 'details') {
            return array(
                'type' => 'details',
                'title' => $bracket_title !== '' ? $bracket_title : $tail,
            );
        }

        $type = $this->normalize_callout_type($name);
        if (!$this->is_supported_callout_type($type)) {
            return null;
        }

        return array(
            'type' => $type,
            'title' => $bracket_title !== '' ? $bracket_title : $tail,
        );
    }

    private function render_alert_blockquote_markdown(string $type, string $title, string $body, bool $math_enabled): string
    {
        $heading = '> [!' . strtoupper($type) . ']';
        if ($title !== '') {
            $heading .= ' ' . $title;
        }

        if ($math_enabled) {
            $body = $this->normalize_optional_markdown_blocks($body, array(), true);
        }

        $blockquote_lines = array($heading);
        foreach (explode("\n", $body) as $line) {
            $blockquote_lines[] = $line === '' ? '>' : '> ' . $line;
        }

        return "\n" . implode("\n", $blockquote_lines) . "\n";
    }

    private function render_details_markdown(string $title, string $body, bool $math_enabled): string
    {
        if ($math_enabled) {
            $body = $this->normalize_optional_markdown_blocks($body, array(), true);
        }

        $summary = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return "\n"
            . '<details class="marklane-details">' . "\n"
            . '<summary class="marklane-details__summary">' . $summary . '</summary>' . "\n"
            . '<div class="marklane-details__content">' . "\n\n"
            . $body . "\n\n"
            . '</div>' . "\n"
            . '</details>' . "\n";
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

    private function is_fence_line(string $line): bool
    {
        return preg_match('/^\s*(`{3,}|~{3,})/', $line) === 1;
    }

    private function get_fence_marker(string $line): string
    {
        if (preg_match('/^\s*(`{3,}|~{3,})/', $line, $matches) !== 1) {
            return '';
        }

        return (string) $matches[1][0];
    }

    private function is_matching_fence_line(string $line, string $marker): bool
    {
        return $marker !== '' && preg_match('/^\s*' . preg_quote($marker, '/') . '{3,}/', $line) === 1;
    }

    private function normalize_cjk_strong_boundaries(string $markdown): string
    {
        $enabled = (bool) apply_filters('marklane_enable_markdown_compatibility_preprocessing', false, $markdown);
        if (!$enabled) {
            return $markdown;
        }

        $lines = preg_split('/(\n)/', $markdown, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($lines)) {
            return $markdown;
        }

        $normalized = '';
        $fence_marker = '';
        $at_line_start = true;

        foreach ($lines as $part) {
            if ($part === "\n") {
                $normalized .= $part;
                $at_line_start = true;
                continue;
            }

            if ($at_line_start && preg_match('/^\s*(`{3,}|~{3,})/', $part, $matches) === 1) {
                $marker = (string) $matches[1];
                if ($fence_marker === '') {
                    $fence_marker = $marker[0];
                } elseif ($marker[0] === $fence_marker) {
                    $fence_marker = '';
                }
            }

            $normalized .= $fence_marker === ''
                ? $this->normalize_inline_cjk_strong_boundaries($part)
                : $part;
            $at_line_start = false;
        }

        return $normalized;
    }

    private function normalize_inline_cjk_strong_boundaries(string $markdown): string
    {
        $parts = preg_split('/(`+[^`\n]*`+)/u', $markdown, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($parts)) {
            return $markdown;
        }

        $pattern = (string) apply_filters(
            'marklane_markdown_compatibility_strong_boundary_pattern',
            '/(?<!\*)\*\*((?=\S)(?:(?!\*\*)[^\n])*?[」』）\]】〉》。、，！？!?.,:;"\'’”])\*\*(?=[\p{L}\p{N}])/u',
            $markdown
        );
        if ($pattern === '') {
            return $markdown;
        }

        foreach ($parts as $index => $part) {
            if ($part === '' || $part[0] === '`') {
                continue;
            }

            $replaced = @preg_replace(
                $pattern,
                self::STRONG_BOUNDARY_COMMENT . '**$1**' . self::STRONG_BOUNDARY_COMMENT,
                $part
            );
            if (is_string($replaced)) {
                $parts[$index] = $replaced;
            }
        }

        return implode('', $parts);
    }
}
// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
