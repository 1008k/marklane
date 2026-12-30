<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marklane_Link_Cards
{
    public const OPTION_KEY = 'marklane_enable_link_cards';
    private const REST_NAMESPACE = 'marklane/v1';
    private const REST_ROUTE = '/link-cards';
    private const MAX_POSTS = 20;
    private const CACHE_SUCCESS_SECONDS = 30 * 86400;
    private const CACHE_FAILURE_SECONDS = 3600;
    private const CACHE_PENDING_SECONDS = 30;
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
        add_filter('the_content', array($this, 'enqueue_for_content'), 1);
        add_action('rest_api_init', array($this, 'register_rest_route'));
    }

    public function register_rest_route(): void
    {
        register_rest_route(self::REST_NAMESPACE, self::REST_ROUTE, array(
            'methods' => WP_REST_Server::CREATABLE,
            'permission_callback' => array(self::class, 'is_enabled'),
            'callback' => array($this, 'fetch_for_posts'),
            'args' => array(
                'post_ids' => array(
                    'required' => true,
                    'type' => 'array',
                    'maxItems' => self::MAX_POSTS,
                    'items' => array('type' => 'integer', 'minimum' => 1),
                ),
            ),
        ));
    }

    /**
     * Clients supply post IDs, never arbitrary URLs. Only publicly viewable,
     * unprotected saved content is eligible for external requests.
     *
     * @return array{cards: array<string, array{title: string, description: string, image: string}>}
     */
    public function fetch_for_posts(WP_REST_Request $request): array
    {
        $cards = array();
        $post_ids = $request->get_param('post_ids');
        if (!self::is_enabled() || !is_array($post_ids) || count($post_ids) > self::MAX_POSTS) {
            return array('cards' => $cards);
        }

        foreach (array_unique(array_map('absint', $post_ids)) as $post_id) {
            $post = $post_id > 0 ? get_post($post_id) : null;
            if (!$post instanceof WP_Post || !$this->is_eligible_post($post)) {
                continue;
            }

            $result = $this->collect_metadata($post->post_content, true);
            $cards += $result['cards'];
        }

        return array('cards' => $cards);
    }

    private function is_eligible_post(WP_Post $post): bool
    {
        return $post->post_password === '' && is_post_publicly_viewable($post);
    }

    public function enqueue_for_content(string $content): string
    {
        global $post;
        if (!self::is_enabled() || !$post instanceof WP_Post || !$this->is_eligible_post($post)
            || is_feed() || (defined('REST_REQUEST') && REST_REQUEST)
        ) {
            return $content;
        }

        // Only read the cache during page rendering. Uncached links are resolved asynchronously.
        $result = $this->collect_metadata($content, false);
        if ($result['cards'] === array() && $result['missing'] === array()) {
            return $content;
        }

        $processor = new WP_HTML_Tag_Processor($content);
        $found = false;
        while ($processor->next_tag(array('tag_name' => 'A'))) {
            $url = $processor->get_attribute('href');
            if (!is_string($url)) {
                continue;
            }

            if (isset($result['cards'][$url])) {
                $metadata = $result['cards'][$url];
                $processor->set_attribute('data-marklane-card-title', $metadata['title']);
                $processor->set_attribute('data-marklane-card-description', $metadata['description']);
                $processor->set_attribute('data-marklane-card-image', $metadata['image']);
            } elseif (isset($result['missing'][$url])) {
                $processor->set_attribute('data-marklane-card-post', (string) $post->ID);
            } else {
                continue;
            }
            $found = true;
        }
        if ($found) {
            $this->enqueue_assets();
            return $processor->get_updated_html();
        }

        return $content;
    }

    private function enqueue_assets(): void
    {
        if (wp_script_is('marklane-link-cards', 'enqueued')) {
            return;
        }

        $style_path = MARKLANE_PLUGIN_PATH . 'assets/link-cards.css';
        wp_enqueue_style(
            'marklane-link-cards',
            MARKLANE_PLUGIN_URL . 'assets/link-cards.css',
            array(),
            file_exists($style_path) ? (string) filemtime($style_path) : false
        );
        $path = MARKLANE_PLUGIN_PATH . 'assets/link-cards.js';
        wp_enqueue_script(
            'marklane-link-cards',
            MARKLANE_PLUGIN_URL . 'assets/link-cards.js',
            array(),
            file_exists($path) ? (string) filemtime($path) : false,
            array('strategy' => 'defer', 'in_footer' => true)
        );
        wp_add_inline_script(
            'marklane-link-cards',
            'window.marklaneLinkCardsEndpoint = ' . wp_json_encode(rest_url(self::REST_NAMESPACE . self::REST_ROUTE), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';',
            'before'
        );
    }

    /**
     * Collect URL-keyed metadata without changing content or post meta.
     *
     * @return array{cards: array<string, array{title: string, description: string, image: string}>, missing: array<string, true>}
     */
    public function collect_metadata(string $html, bool $allow_request): array
    {
        $cards = array();
        $missing = array();
        if (!self::is_enabled()) {
            return array('cards' => $cards, 'missing' => $missing);
        }

        foreach ($this->find_standalone_urls($html) ?? array() as $url) {
            $reason = '';
            $metadata = $this->get_metadata($url, $reason, $allow_request);
            if ($metadata !== null) {
                $cards[$url] = $metadata;
            } elseif ($reason === 'cache-miss') {
                $missing[$url] = true;
            }
        }

        return array('cards' => $cards, 'missing' => $missing);
    }

    /** @return list<string>|null */
    private function find_standalone_urls(string $html): ?array
    {
        if (stripos($html, '<a') === false) {
            return array();
        }
        if (!class_exists(DOMDocument::class)) {
            return null;
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous_errors = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous_errors);
        }
        if (!$loaded) {
            return null;
        }

        $xpath = new DOMXPath($document);
        $links = $xpath->query('//p[count(*) = 1 and not(ancestor::blockquote or ancestor::li or ancestor::pre or ancestor::code or ancestor::td or ancestor::th or ancestor::template or ancestor::noscript)]/a[not(*) and @href and normalize-space(.) != "" and normalize-space(.) = normalize-space(..)]');
        if ($links === false) {
            return null;
        }

        $urls = array();
        foreach ($links as $link) {
            if (!$link instanceof DOMElement) {
                continue;
            }
            $url = $link->getAttribute('href');
            if (preg_match('~^https?://~i', $url) !== 1) {
                continue;
            }
            $urls[$url] = true;
        }

        return array_keys($urls);
    }

    /**
     * @return array{title: string, description: string, image: string}|null
     */
    private function get_metadata(string $url, string &$reason, bool $allow_request): ?array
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
            // Ignore malformed cache entries.
        }

        if (!$allow_request) {
            $reason = 'cache-miss';
            return null;
        }

        if (self::$requests >= self::MAX_REQUESTS) {
            $reason = 'request-limit';
            return null;
        }

        ++self::$requests;
        // Short-lived marker reduces duplicate outbound requests during concurrent cache misses.
        set_transient($key, array('title' => '', 'description' => '', 'image' => '', 'reason' => 'request-pending'), self::CACHE_PENDING_SECONDS);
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

        set_transient($key, $metadata ?? array('title' => '', 'description' => '', 'image' => '', 'reason' => $reason), $metadata === null ? self::CACHE_FAILURE_SECONDS : self::CACHE_SUCCESS_SECONDS);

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
