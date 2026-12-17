<?php

if (!defined('ABSPATH')) {
    exit;
}

use League\CommonMark\Event\DocumentPreRenderEvent;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Text;

final class Marklane_Link_Cards
{
    public const OPTION_KEY = 'marklane_enable_link_cards';
    private const MAX_REQUESTS = 5;
    private const MAX_RESPONSE_BYTES = 262144;
    private static int $requests = 0;

    public static function is_enabled(): bool
    {
        return (bool) get_option(self::OPTION_KEY, false);
    }

    public static function update_enabled(bool $enabled): void
    {
        update_option(self::OPTION_KEY, $enabled ? '1' : '0');
    }

    public function register(): void
    {
        add_action('wp_enqueue_scripts', array($this, 'enqueue_for_main_query'));
        add_filter('the_content', array($this, 'enqueue_for_content'), 1);
    }

    public function enqueue_for_main_query(): void
    {
        global $wp_query;

        if (!($wp_query instanceof WP_Query) || !is_array($wp_query->posts)) {
            return;
        }

        foreach ($wp_query->posts as $post) {
            if ($post instanceof WP_Post && $this->has_card($post->post_content)) {
                $this->enqueue_style();
                return;
            }
        }
    }

    public function enqueue_for_content(string $content): string
    {
        if ($this->has_card($content)) {
            $this->enqueue_style();
        }

        return $content;
    }

    private function has_card(string $content): bool
    {
        return strpos($content, 'class="marklane-link-card"') !== false;
    }

    private function enqueue_style(): void
    {
        $path = MARKLANE_PLUGIN_PATH . 'assets/link-cards.css';
        wp_enqueue_style(
            'marklane-link-cards',
            MARKLANE_PLUGIN_URL . 'assets/link-cards.css',
            array(),
            file_exists($path) ? (string) filemtime($path) : false
        );
    }

    public function extend_converter(GithubFlavoredMarkdownConverter $converter, string $markdown): void
    {
        $lines = preg_split('/\r\n|\r|\n/', $markdown);
        if (!is_array($lines)) {
            return;
        }

        $converter->getEnvironment()->addEventListener(
            DocumentPreRenderEvent::class,
            function (DocumentPreRenderEvent $event) use ($lines): void {
                foreach ($event->getDocument()->children() as $paragraph) {
                    if (!$paragraph instanceof Paragraph || $paragraph->getStartLine() !== $paragraph->getEndLine()) {
                        continue;
                    }

                    $line_number = $paragraph->getStartLine();
                    if ($line_number === null) {
                        continue;
                    }

                    $source = trim($lines[$line_number - 1] ?? '');
                    if (preg_match('~^https?://[^\s<>]+$~iD', $source) !== 1) {
                        continue;
                    }

                    $link = $paragraph->firstChild();
                    if (!$link instanceof Link || $link !== $paragraph->lastChild()) {
                        continue;
                    }

                    $label = $link->firstChild();
                    if (!$label instanceof Text || $label !== $link->lastChild() || $label->getLiteral() !== $source) {
                        continue;
                    }

                    $metadata = $this->get_metadata($link->getUrl());
                    if ($metadata === null) {
                        continue;
                    }

                    $link->data->append('attributes/class', 'marklane-link-card');
                    $children = array(new HtmlInline('<strong class="marklane-link-card__title">' . esc_html($metadata['title']) . '</strong>'));
                    if ($metadata['description'] !== '') {
                        $children[] = new HtmlInline(' <span class="marklane-link-card__description">' . esc_html($metadata['description']) . '</span>');
                    }
                    $children[] = new HtmlInline(' <span class="marklane-link-card__host">' . esc_html((string) wp_parse_url($link->getUrl(), PHP_URL_HOST)) . '</span>');
                    $link->replaceChildren($children);
                }
            }
        );
    }

    /**
     * @return array{title: string, description: string}|null
     */
    private function get_metadata(string $url): ?array
    {
        // The original link remains unchanged. Fragments are not sent to servers.
        $request_url = explode('#', $url, 2)[0];
        $parts = wp_parse_url($request_url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])
            || !in_array(strtolower($parts['scheme']), array('http', 'https'), true)
            || isset($parts['user']) || isset($parts['pass'])
            || (isset($parts['port']) && !in_array($parts['port'], array(80, 443), true))
            || strlen($request_url) > 2048
        ) {
            return null;
        }

        $key = 'marklane_card_' . hash('sha256', $request_url);
        $cached = get_transient($key);
        if (is_array($cached) && isset($cached['title'], $cached['description'])
            && is_string($cached['title']) && is_string($cached['description'])
        ) {
            return $cached['title'] === '' ? null : array('title' => $cached['title'], 'description' => $cached['description']);
        }

        if (self::$requests >= self::MAX_REQUESTS) {
            return null;
        }

        ++self::$requests;
        $metadata = null;
        if ($this->is_public_host($parts['host'])) {
            $response = wp_safe_remote_get(
                $request_url,
                array(
                    'timeout' => 2,
                    'redirection' => 0,
                    'limit_response_size' => self::MAX_RESPONSE_BYTES,
                    'user-agent' => 'Marklane',
                    'decompress' => false,
                    'headers' => array('Accept' => 'text/html', 'Accept-Encoding' => 'identity'),
                )
            );
            if (!is_wp_error($response)
                && wp_remote_retrieve_response_code($response) === 200
                && stripos((string) wp_remote_retrieve_header($response, 'content-type'), 'text/html') === 0
            ) {
                $metadata = $this->parse_metadata(wp_remote_retrieve_body($response));
            }
        }

        set_transient($key, $metadata ?? array('title' => '', 'description' => ''), $metadata === null ? 600 : 86400);

        return $metadata;
    }

    private function is_public_host(string $host): bool
    {
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false) {
            return true;
        }

        // Reject local names and non-canonical IP representations before DNS lookup.
        if (preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\.[a-z][a-z0-9-]*$/iD', $host) !== 1) {
            return false;
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (!is_array($records) || $records === array()) {
            return false;
        }

        $found = false;
        foreach ($records as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;
            if ($ip === null) {
                continue;
            }
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
                return false;
            }
            $found = true;
        }

        return $found;
    }

    /**
     * @return array{title: string, description: string}|null
     */
    private function parse_metadata(string $html): ?array
    {
        if ($html === '' || strlen($html) > self::MAX_RESPONSE_BYTES || !class_exists(DOMDocument::class)) {
            return null;
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous_errors = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous_errors);
        if (!$loaded) {
            return null;
        }

        $head = $document->getElementsByTagName('head')->item(0);
        if (!$head instanceof DOMElement) {
            return null;
        }

        $values = array();
        foreach ($head->getElementsByTagName('meta') as $meta) {
            $key = strtolower($meta->getAttribute('property') ?: $meta->getAttribute('name'));
            if (in_array($key, array('og:title', 'og:description', 'description'), true) && empty($values[$key])) {
                $values[$key] = $this->clean_text($meta->getAttribute('content'), 300);
            }
        }

        $title = $values['og:title'] ?? '';
        if ($title === '') {
            $title = $this->clean_text($head->getElementsByTagName('title')->item(0)?->textContent ?? '', 300);
        }
        if ($title === '') {
            return null;
        }

        return array(
            'title' => $title,
            'description' => ($values['og:description'] ?? '') ?: ($values['description'] ?? ''),
        );
    }

    private function clean_text(string $text, int $limit): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($text)) ?? ''), 0, $limit);
    }
}
