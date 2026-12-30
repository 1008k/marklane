<?php

use PHPUnit\Framework\TestCase;

final class LinkCardsTest extends TestCase
{
    private const URL = 'https://93.184.216.34/example';
    private ?string $response = null;
    private array $requests = array();

    private function converter(): Marklane_Markdown_Converter
    {
        return new Marklane_Markdown_Converter(new Marklane_Link_Cards(
            function (string $url, string $host, int $port, string $ip): ?string {
                $this->requests[] = array($url, $host, $port, $ip);
                return $this->response;
            }
        ));
    }

    protected function setUp(): void
    {
        unset($GLOBALS['Marklane_test_options'], $GLOBALS['Marklane_test_transients']);
        (new ReflectionProperty(Marklane_Link_Cards::class, 'requests'))->setValue(null, 0);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['Marklane_test_options'], $GLOBALS['Marklane_test_transients']);
    }

    public function test_default_does_not_request_urls(): void
    {
        $result = $this->converter()->convert(self::URL);
        self::assertStringNotContainsString('marklane-link-card', $result['html']);
        self::assertEmpty($this->requests);
    }

    public function test_standalone_url_uses_metadata_and_cache(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $this->response = '<html><head><title>Fallback</title><meta property="og:title" content="記事 &amp; title"><meta name="description" content="Description"></head></html>';
        $converter = $this->converter();
        $result = $converter->convert(self::URL . "\n\n" . self::URL);
        self::assertSame(2, substr_count($result['html'], '<a href='));
        self::assertStringNotContainsString('data-marklane-', $result['html']);
        self::assertStringContainsString('href="' . self::URL . '"', $result['html']);
        self::assertStringContainsString('href="' . self::URL . '">' . self::URL . '</a>', $result['html']);
        self::assertSame(array(self::URL => array('title' => '記事 & title', 'description' => 'Description', 'image' => '')), $result['link_cards']);
        self::assertStringNotContainsString('Description', $result['html']);
        self::assertStringNotContainsString('class="marklane-link-card"', $result['html']);
        self::assertCount(1, $this->requests);
        self::assertSame(array(self::URL, '93.184.216.34', 443, '93.184.216.34'), $this->requests[0]);
    }

    public function test_standalone_markdown_links_use_their_labels_without_changing_cached_metadata(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $this->response = '<head><title>Fetched &amp; title</title><meta name="description" content="Description"></head>';
        $converter = $this->converter();
        $url = self::URL;
        $markdown = "# Heading\n\n$url\n\n## Another heading\n\n[記事 & title]($url)\n\n[Second][ref]\n\n[ref]: $url";
        $result = $converter->convert($markdown);
        $html = $result['html'];

        self::assertSame(3, substr_count($html, '<a href='));
        self::assertStringNotContainsString('data-marklane-', $html);
        self::assertStringContainsString('>記事 &amp; title</a>', $html);
        self::assertStringContainsString('>Second</a>', $html);
        self::assertStringNotContainsString('Fetched', $html);
        self::assertSame(array($url => array('title' => 'Fetched & title', 'description' => 'Description', 'image' => '')), $result['link_cards']);
        self::assertCount(1, $this->requests);
    }

    public function test_saved_labeled_card_retains_metadata_title_and_uses_current_label(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $this->response = '<head><title>Fetched title</title><meta name="description" content="Description"></head>';
        $converter = $this->converter();
        $url = self::URL;
        $saved = $converter->convert("[Old label]($url)");
        self::assertStringContainsString('>Old label</a>', $saved['html']);

        unset($GLOBALS['Marklane_test_transients']);
        $this->response = null;
        $result = $converter->convert("[New label]($url)\n\n$url", null, $saved['link_cards']);
        self::assertSame(2, substr_count($result['html'], '<a href='));
        self::assertStringNotContainsString('data-marklane-', $result['html']);
        self::assertStringContainsString('>New label</a>', $result['html']);
        self::assertSame($saved['link_cards'], $result['link_cards']);
        self::assertStringNotContainsString('Old label', $result['html']);
        self::assertEmpty($result['warnings']);
        self::assertCount(2, $this->requests);
    }

    public function test_failed_standalone_markdown_link_keeps_original_label(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $result = $this->converter()->convert('[Original label](' . self::URL . ')');
        self::assertStringNotContainsString('marklane-link-card', $result['html']);
        self::assertStringContainsString('href="' . self::URL . '">Original label</a>', $result['html']);
        self::assertCount(1, $result['warnings']);
    }

    public function test_thumbnail_is_lazy_loaded_without_an_image_request_during_conversion(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $this->response = '<head><title>Article</title><meta property="og:image" content="https://93.184.216.34/preview.jpg"></head>';
        $converter = $this->converter();
        $result = $converter->convert(self::URL . "\n\n" . self::URL);

        self::assertSame(2, substr_count($result['html'], '<a href='));
        self::assertStringNotContainsString('data-marklane-', $result['html']);
        self::assertStringNotContainsString('<img', $result['html']);
        self::assertStringNotContainsString('preview.jpg', $result['html']);
        self::assertSame('https://93.184.216.34/preview.jpg', $result['link_cards'][self::URL]['image']);
        self::assertCount(1, $this->requests);
    }

    public function test_unsafe_thumbnail_is_omitted_without_losing_link_card(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $this->response = '<head><title>Article</title><meta property="og:image" content="https://127.0.0.1/preview.jpg"><meta name="twitter:image" content="http://93.184.216.34/preview.jpg"></head>';
        $result = $this->converter()->convert(self::URL);

        self::assertStringNotContainsString('data-marklane-', $result['html']);
        self::assertArrayHasKey(self::URL, $result['link_cards']);
        self::assertSame('', $result['link_cards'][self::URL]['image']);
        self::assertCount(1, $this->requests);
    }

    public function test_non_standalone_urls_do_not_request_metadata(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $url = self::URL;
        $markdown = "See $url\n\nSee [Article]($url)\n\n[One]($url) [Two]($url)\n\n- $url\n\n- [Article]($url)\n\n> $url\n\n> [Article]($url)\n\n```\n$url\n```\n\nText\n$url\n\nText\n[Article]($url)\n\n[Local](/path)\n\n[Mail](mailto:example@example.com)\n\n[![Image](https://example.com/image.png)]($url)\n\n[**Formatted**]($url)";
        $result = $this->converter()->convert($markdown);
        self::assertStringNotContainsString('marklane-link-card', $result['html']);
        self::assertEmpty($this->requests);
    }

    public function test_private_address_does_not_request_metadata(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $result = $this->converter()->convert("http://127.0.0.1/\n\nhttp://169.254.169.254/\n\nhttp://localhost/");
        self::assertStringNotContainsString('marklane-link-card', $result['html']);
        self::assertEmpty($this->requests);
    }

    public function test_failed_response_keeps_original_link_and_is_cached(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $converter = $this->converter();
        $result = $converter->convert(self::URL);
        self::assertStringNotContainsString('marklane-link-card', $result['html']);
        self::assertStringContainsString('href="' . self::URL . '"', $result['html']);
        self::assertSame(array('Link card could not be created (request-failed). The ordinary link was kept.'), $result['warnings']);
        $cached = $converter->convert("# Heading\n\n" . self::URL);
        self::assertSame($result['warnings'], $cached['warnings']);
        self::assertCount(1, $this->requests);
    }

    public function test_failure_diagnostics_do_not_expose_url_or_duplicate_reason(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $url = self::URL . '?token=sensitive-value';
        $result = $this->converter()->convert($url . "\n\n" . $url);
        self::assertCount(1, $result['warnings']);
        self::assertStringContainsString('request-failed', $result['warnings'][0]);
        self::assertStringNotContainsString('sensitive-value', $result['warnings'][0]);
    }

    public function test_invalid_metadata_and_private_address_have_distinct_diagnostics(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $this->response = '<head></head>';
        $result = $this->converter()->convert(self::URL . "\n\nhttp://127.0.0.1/");
        self::assertCount(2, $result['warnings']);
        self::assertStringContainsString('metadata-unavailable', $result['warnings'][0]);
        self::assertStringContainsString('no-public-ipv4', $result['warnings'][1]);
    }

    public function test_failed_refresh_keeps_only_cards_for_unchanged_urls(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $this->response = '<head><title>Saved &amp; ready</title><meta name="description" content="Original"><meta property="og:image" content="https://93.184.216.34/preview.jpg"></head>';
        $converter = $this->converter();
        $url = self::URL . '?a=1&b=2#section';
        $saved = $converter->convert($url);

        unset($GLOBALS['Marklane_test_transients']);
        $this->response = null;
        $other = self::URL . '/new';
        $result = $converter->convert($url . "\n\n" . $other, null, $saved['link_cards']);
        self::assertSame(2, substr_count($result['html'], '<a href='));
        self::assertStringNotContainsString('data-marklane-', $result['html']);
        self::assertCount(1, $result['warnings']);
        self::assertStringContainsString(trim($saved['html']), $result['html']);
        self::assertSame($saved['link_cards'], $result['link_cards']);
        self::assertStringContainsString('href="' . $other . '">' . $other . '</a>', $result['html']);

        Marklane_Link_Cards::update_enabled(false);
        $result = $converter->convert($url, null, $saved['link_cards']);
        self::assertStringNotContainsString('marklane-link-card', $result['html']);
        self::assertEmpty($result['link_cards']);
    }

    public function test_metadata_uses_plain_html_and_does_not_change_saved_content(): void
    {
        $url = self::URL;
        $markdown = "<$url>\n\n[Label]($url)\n\nSee [inline]($url)";
        $converter = $this->converter();
        $plain = $converter->convert($markdown);
        Marklane_Link_Cards::update_enabled(true);
        $this->response = '<head><title>Page title</title></head>';
        $result = $converter->convert($markdown);

        self::assertSame($plain['html'], $result['html']);
        self::assertSame(array($url), array_keys($result['link_cards']));
        self::assertCount(1, $this->requests);
    }

    public function test_existing_html_reuses_saved_metadata_and_continues_after_request_limit(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $this->response = '<head><title>Page title</title></head>';
        $service = new Marklane_Link_Cards(function (string $url): ?string {
            $this->requests[] = $url;
            return $this->response;
        });
        $html = '';
        for ($i = 0; $i < 6; ++$i) {
            $url = self::URL . '/' . $i;
            $html .= '<p><a href="' . $url . '">Article</a></p>';
        }
        $html .= '<p>See <a href="' . self::URL . '/inline">inline</a></p>';
        $html .= '<blockquote><p><a href="' . self::URL . '/quote">quote</a></p></blockquote>';
        $html .= '<p><a href="' . self::URL . '/formatted"><strong>formatted</strong></a></p>';
        $first = $service->collect_metadata($html, array(), true);
        self::assertCount(5, $first['cards']);
        self::assertSame(array('request-limit'), $first['failures']);

        unset($GLOBALS['Marklane_test_transients']);
        (new ReflectionProperty(Marklane_Link_Cards::class, 'requests'))->setValue(null, 0);
        $second = $service->collect_metadata($html, $first['cards'], true);
        self::assertCount(6, $second['cards']);
        self::assertEmpty($second['failures']);
        self::assertCount(6, $this->requests);
    }

    public function test_exhausted_batch_budget_keeps_saved_card(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $this->response = '<head><title>Saved</title></head>';
        $converter = $this->converter();
        $saved = $converter->convert(self::URL);

        unset($GLOBALS['Marklane_test_transients']);
        (new ReflectionProperty(Marklane_Link_Cards::class, 'requests'))->setValue(null, 0);
        $urls = array();
        for ($i = 0; $i < 5; ++$i) {
            $urls[] = self::URL . '/' . $i;
        }
        $this->response = null;
        $converter->convert(implode("\n\n", $urls));
        $result = $converter->convert(self::URL . '/over-limit');
        self::assertStringContainsString('request-limit', $result['warnings'][0]);
        $result = $converter->convert(self::URL, null, $saved['link_cards']);
        self::assertSame($saved['html'], $result['html']);
        self::assertSame($saved['link_cards'], $result['link_cards']);
        self::assertCount(6, $this->requests);
    }
}
