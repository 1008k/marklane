<?php

if (!defined('ABSPATH')) {
    exit;
}

use League\CommonMark\Event\DocumentPreRenderEvent;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Text;

final class Marklane_Link_Cards
{
    public const OPTION_KEY = 'marklane_enable_link_cards';
    public const META_KEY = '_marklane_link_cards';
    private const MAX_REQUESTS = 5;
    private const MAX_RESPONSE_BYTES = 262144;
    private static int $requests = 0;

    public function __construct(private readonly ?Closure $fetch_metadata_html = null)
    {
    }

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
            if (!$post instanceof WP_Post) {
                continue;
            }
            if ($this->has_card($post->post_content)) {
                $this->enqueue_style();
            }
            if ($this->has_marker($post->post_content) && self::get_saved_metadata((int) $post->ID) !== array()) {
                $this->enqueue_assets();
                return;
            }
        }
    }

    public function enqueue_for_content(string $content): string
    {
        if ($this->has_card($content)) {
            $this->enqueue_style();
        }

        // The persisted link remains ordinary HTML; attach metadata only to rendered content.
        global $post;
        if ($post instanceof WP_Post && $this->has_marker($content) && !is_feed()) {
            $cards = self::get_saved_metadata((int) $post->ID);
            if ($cards !== array()) {
                $processor = new WP_HTML_Tag_Processor($content);
                $found = false;
                while ($processor->next_tag(array('tag_name' => 'A'))) {
                    $mode = $processor->get_attribute('data-marklane-link-card');
                    $url = $processor->get_attribute('href');
                    if (!in_array($mode, array('auto', 'label'), true) || !is_string($url) || !isset($cards[$url])) {
                        continue;
                    }

                    $metadata = $cards[$url];
                    $processor->set_attribute('data-marklane-card-title', $metadata['title']);
                    $processor->set_attribute('data-marklane-card-description', $metadata['description']);
                    $processor->set_attribute('data-marklane-card-image', $metadata['image']);
                    $found = true;
                }
                if ($found) {
                    $this->enqueue_assets();
                    $content = $processor->get_updated_html();
                }
            }
        }

        // Legacy saved cards: older WordPress versions may strip referrerpolicy from images.
        if (strpos($content, 'marklane-link-card__image') !== false) {
            $processor = new WP_HTML_Tag_Processor($content);
            while ($processor->next_tag(array('tag_name' => 'IMG', 'class_name' => 'marklane-link-card__image'))) {
                $processor->set_attribute('referrerpolicy', 'no-referrer');
            }
            return $processor->get_updated_html();
        }

        return $content;
    }

    private function has_card(string $content): bool
    {
        return strpos($content, 'class="marklane-link-card"') !== false;
    }

    private function has_marker(string $content): bool
    {
        return strpos($content, 'data-marklane-link-card=') !== false;
    }

    private function enqueue_assets(): void
    {
        $this->enqueue_style();
        $path = MARKLANE_PLUGIN_PATH . 'assets/link-cards.js';
        wp_enqueue_script(
            'marklane-link-cards',
            MARKLANE_PLUGIN_URL . 'assets/link-cards.js',
            array(),
            file_exists($path) ? (string) filemtime($path) : false,
            array('strategy' => 'defer', 'in_footer' => true)
        );
    }

    /**
     * @return array<string, array{title: string, description: string, image: string}>
     */
    public static function get_saved_metadata(int $post_id): array
    {
        $stored = get_post_meta($post_id, self::META_KEY, true);
        if (!is_array($stored)) {
            return array();
        }

        $cards = array();
        foreach ($stored as $url => $metadata) {
            if (is_string($url) && is_array($metadata) && isset($metadata['title'], $metadata['description'], $metadata['image'])
                && is_string($metadata['title']) && $metadata['title'] !== ''
                && is_string($metadata['description']) && is_string($metadata['image'])
            ) {
                $cards[$url] = array(
                    'title' => $metadata['title'],
                    'description' => $metadata['description'],
                    'image' => $metadata['image'],
                );
            }
        }

        return $cards;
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

    /**
     * @param (callable(string): void)|null $on_warning
     * @param array<string, array{title: string, description: string, image: string}> $saved_metadata
     * @param (callable(string, array{title: string, description: string, image: string}): void)|null $on_card
     */
    public function extend_converter(
        GithubFlavoredMarkdownConverter $converter,
        string $markdown,
        string $saved_html = '',
        ?callable $on_warning = null,
        array $saved_metadata = array(),
        ?callable $on_card = null
    ): void
    {
        $lines = preg_split('/\r\n|\r|\n/', $markdown);
        if (!is_array($lines)) {
            return;
        }

        $converter->getEnvironment()->addEventListener(
            DocumentPreRenderEvent::class,
            function (DocumentPreRenderEvent $event) use ($lines, $saved_html, $on_warning, $saved_metadata, $on_card): void {
                $saved_cards = null;
                $reported_reasons = array();
                foreach ($event->getDocument()->children() as $paragraph) {
                    if (!$paragraph instanceof Paragraph || $paragraph->getStartLine() !== $paragraph->getEndLine()) {
                        continue;
                    }

                    $line_number = $paragraph->getStartLine();
                    if ($line_number === null) {
                        continue;
                    }

                    $source = trim($lines[$line_number - 1] ?? '');
                    $is_bare_url = preg_match('~^https?://[^\s<>]+$~iD', $source) === 1;
                    if (!$is_bare_url && !str_starts_with($source, '[')) {
                        continue;
                    }

                    $link = $paragraph->firstChild();
                    if (!$link instanceof Link || $link !== $paragraph->lastChild()) {
                        continue;
                    }

                    $label = $link->firstChild();
                    if (!$label instanceof Text || $label !== $link->lastChild() || trim($label->getLiteral()) === ''
                        || ($is_bare_url && $label->getLiteral() !== $source)) {
                        continue;
                    }

                    $url = $link->getUrl();
                    if (preg_match('~^https?://~i', $url) !== 1) {
                        continue;
                    }

                    $reason = '';
                    $metadata = $this->get_metadata($url, $reason);
                    if ($metadata === null) {
                        $metadata = $saved_metadata[$url] ?? null;
                        if ($metadata === null) {
                            $saved_cards ??= $this->read_saved_cards($saved_html);
                            $metadata = $saved_cards[$url] ?? null;
                        }
                        if ($metadata === null) {
                            if ($on_warning !== null && !isset($reported_reasons[$reason]) && count($reported_reasons) < self::MAX_REQUESTS) {
                                $reported_reasons[$reason] = true;
                                $on_warning(sprintf(
                                    /* translators: %s: diagnostic code. */
                                    __('Link card could not be created (%s). The ordinary link was kept.', 'marklane'),
                                    $reason
                                ));
                            }
                            continue;
                        }
                    }

                    // Only the eligibility marker is saved with the ordinary anchor.
                    $link->data->set('attributes/data-marklane-link-card', $is_bare_url ? 'auto' : 'label');
                    if ($on_card !== null) {
                        $on_card($url, $metadata);
                    }
                }
            }
        );
    }

    /**
     * Read only the data needed to rebuild existing cards; never reuse stored HTML as markup.
     *
     * @return array<string, array{title: string, description: string, image: string}>
     */
    private function read_saved_cards(string $html): array
    {
        if (!$this->has_card($html) || !class_exists(DOMDocument::class)) {
            return array();
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous_errors = libxml_use_internal_errors(true);
        try {
            if (!$document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET)) {
                return array();
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous_errors);
        }

        $xpath = new DOMXPath($document);
        $cards = $xpath->query('//a[@class="marklane-link-card"]');
        if ($cards === false) {
            return array();
        }

        $saved = array();
        foreach ($cards as $card) {
            if (!$card instanceof DOMElement) {
                continue;
            }

            $url = $card->getAttribute('href');
            $title_nodes = $xpath->query('./span/strong[@class="marklane-link-card__title"]', $card);
            $title = $this->clean_text($card->getAttribute('data-marklane-card-title'), 300);
            if ($title === '') {
                $title = $title_nodes === false ? '' : $this->clean_text($title_nodes->item(0)?->textContent ?? '', 300);
            }
            if ($url === '' || $title === '' || isset($saved[$url])) {
                continue;
            }

            $description_nodes = $xpath->query('./span/span[@class="marklane-link-card__description"]', $card);
            $description = $description_nodes === false ? '' : ($description_nodes->item(0)?->textContent ?? '');
            $image_nodes = $xpath->query('./img[@class="marklane-link-card__image"]', $card);
            $image = $image_nodes === false ? null : $image_nodes->item(0);
            $image_src = $image instanceof DOMElement ? $image->getAttribute('src') : '';
            $saved[$url] = array(
                'title' => $title,
                'description' => $this->clean_text($description, 300),
                'image' => str_starts_with($image_src, 'https://') ? esc_url_raw($image_src, array('https')) : '',
            );
        }

        return $saved;
    }

    /**
     * @return array{title: string, description: string, image: string}|null
     */
    private function get_metadata(string $url, string &$reason): ?array
    {
        // The original link remains unchanged. Fragments are not sent to servers.
        $request_url = explode('#', $url, 2)[0];
        $parts = wp_parse_url($request_url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])
            || !in_array(strtolower($parts['scheme']), array('http', 'https'), true)
            || isset($parts['user']) || isset($parts['pass'])
            || (isset($parts['port']) && !in_array($parts['port'], array(80, 443), true))
            || strlen($request_url) > 2048
            || preg_match('/[\x00-\x20\x7f]/', $request_url) === 1
            || strpos($request_url, '\\') !== false
        ) {
            $reason = 'invalid-url';
            return null;
        }

        $key = 'marklane_card_v3_' . hash('sha256', $request_url);
        $cached = get_transient($key);
        if (is_array($cached) && isset($cached['title'], $cached['description'], $cached['image'])
            && is_string($cached['title']) && is_string($cached['description']) && is_string($cached['image'])
        ) {
            if ($cached['title'] !== '') {
                return array('title' => $cached['title'], 'description' => $cached['description'], 'image' => $cached['image']);
            }
            if (isset($cached['reason']) && is_string($cached['reason']) && preg_match('/^[a-z0-9-]+$/D', $cached['reason']) === 1) {
                $reason = $cached['reason'];
                return null;
            }
            // Retry old negative cache entries once so failures have a diagnostic code.
        }

        if (self::$requests >= self::MAX_REQUESTS) {
            $reason = 'request-limit';
            return null;
        }

        ++self::$requests;
        $metadata = null;
        $host = strtolower($parts['host']);
        $scheme = strtolower($parts['scheme']);
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        $canonical_url = $scheme . '://' . $host . (isset($parts['port']) ? ':' . $port : '')
            . ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
        // Use IPv4 only for metadata. The browser-only thumbnail validation also accepts AAAA records.
        if ($this->fetch_metadata_html !== null || $this->can_request_pinned_html($canonical_url, $reason)) {
            $ip = $this->resolve_public_host($host, DNS_A);
            if ($ip === null || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
                $reason = 'no-public-ipv4';
            } else {
                $reason = 'request-failed';
                $html = $this->fetch_metadata_html !== null
                    ? ($this->fetch_metadata_html)($canonical_url, $host, $port, $ip)
                    : $this->request_pinned_html($canonical_url, $host, $port, $ip, $reason);
                if ($html !== null) {
                    $reason = class_exists(DOMDocument::class) ? 'metadata-unavailable' : 'dom-unavailable';
                    $metadata = $this->parse_metadata($html, $request_url);
                }
            }
        }

        set_transient($key, $metadata ?? array('title' => '', 'description' => '', 'image' => '', 'reason' => $reason), $metadata === null ? 600 : 86400);

        return $metadata;
    }

    private function can_request_pinned_html(string $url, string &$reason): bool
    {
        if (!function_exists('curl_init') || !defined('CURLOPT_RESOLVE')) {
            $reason = 'curl-unavailable';
            return false;
        }
        if ((new WP_Http())->block_request($url)) {
            $reason = 'outbound-http-blocked';
            return false;
        }

        // An HTTP proxy would resolve the destination itself. Do not bypass a configured proxy.
        $proxy = new WP_HTTP_Proxy();
        if ($proxy->is_enabled() && $proxy->send_through_proxy($url)) {
            $reason = 'http-proxy-configured';
            return false;
        }
        foreach (array('http_proxy', 'HTTP_PROXY', 'https_proxy', 'HTTPS_PROXY', 'all_proxy', 'ALL_PROXY') as $variable) {
            if (getenv($variable)) {
                $reason = 'http-proxy-configured';
                return false;
            }
        }

        return true;
    }

    private function request_pinned_html(string $url, string $host, int $port, string $ip, string &$reason): ?string
    {
        // The URL retains the hostname for HTTP Host, TLS SNI and certificate checks.
        // phpcs:disable WordPress.WP.AlternativeFunctions.curl_curl_init, WordPress.WP.AlternativeFunctions.curl_curl_setopt_array, WordPress.WP.AlternativeFunctions.curl_curl_exec, WordPress.WP.AlternativeFunctions.curl_curl_getinfo, WordPress.WP.AlternativeFunctions.curl_curl_errno -- WP HTTP transports cannot guarantee DNS pinning.
        $curl = curl_init($url);
        if ($curl === false) {
            $reason = 'curl-init-failed';
            return null;
        }

        $body = '';
        $too_large = false;
        $options = array(
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROXY => '',
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 2,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CAINFO => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
            CURLOPT_USERAGENT => 'Marklane',
            CURLOPT_HTTPHEADER => array('Accept: text/html', 'Accept-Encoding: identity'),
            CURLOPT_WRITEFUNCTION => static function (CurlHandle $handle, string $chunk) use (&$body, &$too_large): int {
                $length = strlen($chunk);
                if (strlen($body) + $length > self::MAX_RESPONSE_BYTES) {
                    $too_large = true;
                    return 0;
                }

                $body .= $chunk;
                return $length;
            },
        );
        if (defined('CURLOPT_PROTOCOLS_STR')) {
            $options[CURLOPT_PROTOCOLS_STR] = 'http,https';
        } elseif (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }
        if ($host !== $ip) {
            $options[CURLOPT_RESOLVE] = array($host . ':' . $port . ':' . $ip);
        }

        if (!curl_setopt_array($curl, $options)) {
            $reason = 'curl-options-failed';
            return null;
        }
        if (curl_exec($curl) !== true) {
            $reason = $too_large ? 'response-too-large' : 'curl-error-' . curl_errno($curl);
            return null;
        }
        if (curl_getinfo($curl, CURLINFO_PRIMARY_IP) !== $ip) {
            $reason = 'connection-ip-mismatch';
            return null;
        }
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($status !== 200) {
            $reason = 'http-status-' . $status;
            return null;
        }
        if (preg_match('~^text/html(?:\s*;|$)~iD', (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE)) !== 1) {
            $reason = 'non-html-response';
            return null;
        }

        return $body;
        // phpcs:enable WordPress.WP.AlternativeFunctions.curl_curl_init, WordPress.WP.AlternativeFunctions.curl_curl_setopt_array, WordPress.WP.AlternativeFunctions.curl_curl_exec, WordPress.WP.AlternativeFunctions.curl_curl_getinfo, WordPress.WP.AlternativeFunctions.curl_curl_errno
    }

    private function is_public_host(string $host): bool
    {
        return $this->resolve_public_host($host, DNS_A | DNS_AAAA) !== null;
    }

    private function resolve_public_host(string $host, int $record_types): ?string
    {
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false) {
            return $host;
        }

        // Reject local names and non-canonical IP representations before DNS lookup.
        if (preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\.[a-z][a-z0-9-]*$/iD', $host) !== 1) {
            return null;
        }

        $records = function_exists('dns_get_record') ? @dns_get_record($host, $record_types) : false;
        if (!is_array($records) || $records === array()) {
            return null;
        }

        $resolved = null;
        foreach ($records as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;
            if ($ip === null) {
                continue;
            }
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
                return null;
            }
            $resolved ??= $ip;
        }

        return $resolved;
    }

    /**
     * @return array{title: string, description: string, image: string}|null
     */
    private function parse_metadata(string $html, string $page_url): ?array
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
            $property = $meta->getAttribute('property');
            $key = strtolower($property !== '' ? $property : $meta->getAttribute('name'));
            if (in_array($key, array('og:title', 'og:description', 'description', 'og:image:secure_url', 'og:image', 'og:image:url', 'twitter:image'), true) && empty($values[$key])) {
                $values[$key] = in_array($key, array('og:image:secure_url', 'og:image', 'og:image:url', 'twitter:image'), true)
                    ? trim($meta->getAttribute('content'))
                    : $this->clean_text($meta->getAttribute('content'), 300);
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
            'description' => !empty($values['og:description']) ? $values['og:description'] : ($values['description'] ?? ''),
            'image' => $this->get_image_url($values, $page_url),
        );
    }

    /**
     * @param array<string, string> $values
     */
    private function get_image_url(array $values, string $page_url): string
    {
        foreach (array('og:image:secure_url', 'og:image', 'og:image:url', 'twitter:image') as $key) {
            $image = $values[$key] ?? '';
            if ($image === '' || strlen($image) > 2048 || preg_match('/[\x00-\x20\x7f]/', $image) === 1 || strpos($image, '\\') !== false) {
                continue;
            }

            // OGP images are normally absolute. Support protocol-relative image URLs too.
            if (strpos($image, '//') === 0) {
                $image = 'https:' . $image;
            }

            $parts = wp_parse_url($image);
            if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])
                || strtolower($parts['scheme']) !== 'https'
                || isset($parts['user']) || isset($parts['pass'])
                || (isset($parts['port']) && $parts['port'] !== 443)
                || (strcasecmp($parts['host'], (string) wp_parse_url($page_url, PHP_URL_HOST)) !== 0
                    && !$this->is_public_host($parts['host']))
            ) {
                continue;
            }

            return esc_url_raw(explode('#', $image, 2)[0]);
        }

        return '';
    }

    private function clean_text(string $text, int $limit): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($text)) ?? ''), 0, $limit);
    }
}
