<?php

use PHPUnit\Framework\TestCase;

final class LinkCardsTest extends TestCase
{
    private const URL = 'https://93.184.216.34/example';
    private ?string $response = null;
    private array $requests = array();

    private function service(): Marklane_Link_Cards
    {
        return new Marklane_Link_Cards(
            function (string $url, string $host, int $port, string $ip): ?string {
                $this->requests[] = array($url, $host, $port, $ip);
                return $this->response;
            }
        );
    }

    private function html(string $markdown): string
    {
        return (new Marklane_Markdown_Converter())->convert($markdown)['html'];
    }

    private function cache_key(string $url): string
    {
        return 'marklane_card_v3_' . hash('sha256', explode('#', $url, 2)[0]);
    }

    protected function setUp(): void
    {
        unset($GLOBALS['Marklane_test_options'], $GLOBALS['Marklane_test_transients'], $GLOBALS['Marklane_test_transient_expirations']);
        (new ReflectionProperty(Marklane_Link_Cards::class, 'requests'))->setValue(null, 0);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['Marklane_test_options'], $GLOBALS['Marklane_test_transients'], $GLOBALS['Marklane_test_transient_expirations']);
    }

    public function test_disabled_setting_does_not_request_or_mark_urls(): void
    {
        $result = $this->service()->collect_metadata($this->html(self::URL));
        self::assertSame(array(), $result);
        self::assertEmpty($this->requests);
    }

    public function test_async_fetch_reuses_url_cache_for_thirty_days_and_refreshes_after_expiry(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $this->response = '<head><title>Fallback</title><meta property="og:title" content="記事 &amp; title"><meta name="description" content="Description"></head>';
        $service = $this->service();
        $html = $this->html(self::URL . "\n\n" . self::URL);
        self::assertEmpty($this->requests);
        self::assertFalse(get_transient($this->cache_key(self::URL)));

        $result = $service->collect_metadata($html);
        self::assertSame(array(self::URL => array('title' => '記事 & title', 'description' => 'Description', 'image' => '')), $result);
        self::assertCount(1, $this->requests);
        self::assertSame(array(self::URL, '93.184.216.34', 443, '93.184.216.34'), $this->requests[0]);
        self::assertSame(30 * 86400, $GLOBALS['Marklane_test_transient_expirations'][$this->cache_key(self::URL)]);
        self::assertSame($result, $service->collect_metadata($html));
        self::assertCount(1, $this->requests);

        // Simulate WordPress expiring the transient while the page HTML remains cached.
        unset($GLOBALS['Marklane_test_transients'][$this->cache_key(self::URL)]);
        $this->response = '<head><title>Updated title</title></head>';
        self::assertSame('Updated title', $service->collect_metadata($html)[self::URL]['title']);
        self::assertCount(2, $this->requests);
    }

    public function test_plain_labels_and_saved_html_remain_unchanged(): void
    {
        $url = self::URL;
        $markdown = "# Heading\n\n<$url>\n\n[記事 & title]($url)\n\n[Second][ref]\n\n[ref]: $url";
        $plain = $this->html($markdown);
        Marklane_Link_Cards::update_enabled(true);
        $this->response = '<head><title>Fetched title</title></head>';
        $html = $this->html($markdown);
        self::assertSame($plain, $html);
        self::assertStringNotContainsString('data-marklane-', $html);
        self::assertEmpty($this->requests);

        $result = $this->service()->collect_metadata($html);
        self::assertSame(array($url), array_keys($result));
        self::assertStringContainsString('>記事 &amp; title</a>', $html);
        self::assertStringContainsString('>Second</a>', $html);
        self::assertCount(1, $this->requests);
    }

    public function test_non_standalone_urls_do_not_request_metadata(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $url = self::URL;
        $markdown = "See $url\n\nSee [Article]($url)\n\n[One]($url) [Two]($url)\n\n- $url\n\n- [Article]($url)\n\n> $url\n\n> [Article]($url)\n\n```\n$url\n```\n\nText\n$url\n\n[Local](/path)\n\n[Mail](mailto:example@example.com)\n\n[![Image](https://example.com/image.png)]($url)\n\n[**Formatted**]($url)";
        $result = $this->service()->collect_metadata($this->html($markdown));
        self::assertEmpty($result);
        self::assertEmpty($this->requests);
    }

    public function test_private_addresses_and_disallowed_ports_never_request_metadata(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $html = $this->html("http://127.0.0.1/\n\nhttp://169.254.169.254/\n\nhttp://localhost/\n\nhttps://93.184.216.34:8443/");
        $result = $this->service()->collect_metadata($html);
        self::assertEmpty($result);
        self::assertEmpty($this->requests);
    }

    public function test_failed_response_is_cached_for_one_hour_and_needs_no_repeat_fetch(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $html = $this->html(self::URL);
        $service = $this->service();
        $result = $service->collect_metadata($html);
        self::assertEmpty($result);
        self::assertSame('request-failed', get_transient($this->cache_key(self::URL))['reason']);
        self::assertSame(3600, $GLOBALS['Marklane_test_transient_expirations'][$this->cache_key(self::URL)]);
        self::assertSame($result, $service->collect_metadata($html));
        self::assertCount(1, $this->requests);

        unset($GLOBALS['Marklane_test_transients'][$this->cache_key(self::URL)]);
        $this->response = '<head><title>Recovered</title></head>';
        self::assertSame('Recovered', $service->collect_metadata($html)[self::URL]['title']);
        self::assertCount(2, $this->requests);
    }

    public function test_thumbnail_is_not_downloaded_by_the_server_and_unsafe_url_is_omitted(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $this->response = '<head><title>Article</title><meta property="og:image" content="https://93.184.216.34/preview.jpg"></head>';
        $service = $this->service();
        $result = $service->collect_metadata($this->html(self::URL));
        self::assertSame('https://93.184.216.34/preview.jpg', $result[self::URL]['image']);
        self::assertCount(1, $this->requests);

        $other = self::URL . '/other';
        $this->response = '<head><title>Article</title><meta property="og:image" content="https://127.0.0.1/preview.jpg"><meta name="twitter:image" content="http://93.184.216.34/preview.jpg"></head>';
        $result = $service->collect_metadata($this->html($other));
        self::assertSame('', $result[$other]['image']);
        self::assertCount(2, $this->requests);
    }

    public function test_pending_request_does_not_trigger_another_fetch(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        set_transient($this->cache_key(self::URL), array('title' => '', 'description' => '', 'image' => '', 'reason' => 'request-pending'), 30);
        $service = $this->service();
        self::assertSame(array(), $service->collect_metadata($this->html(self::URL)));
        self::assertEmpty($this->requests);
    }

    public function test_request_budget_continues_on_later_view_using_url_cache(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $this->response = '<head><title>Article</title></head>';
        $service = $this->service();
        $urls = array();
        for ($i = 0; $i < 6; ++$i) {
            $urls[] = self::URL . '/' . $i;
        }
        $html = $this->html(implode("\n\n", $urls));
        $first = $service->collect_metadata($html);
        self::assertCount(5, $first);
        self::assertCount(5, $this->requests);
        self::assertFalse(get_transient($this->cache_key($urls[5])));
        (new ReflectionProperty(Marklane_Link_Cards::class, 'requests'))->setValue(null, 0);
        $second = $service->collect_metadata($html);
        self::assertCount(6, $second);
        self::assertCount(6, $this->requests);
    }

    public function test_fragments_share_cache_but_keep_original_urls(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $this->response = '<head><title>Article</title></head>';
        $url = self::URL . '?a=1&b=2';
        $result = $this->service()->collect_metadata($this->html($url . "#one\n\n" . $url . '#two'));
        self::assertSame(array($url . '#one', $url . '#two'), array_keys($result));
        self::assertCount(1, $this->requests);
        self::assertSame($url, $this->requests[0][0]);
    }
}
