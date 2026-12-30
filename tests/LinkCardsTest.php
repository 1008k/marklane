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
        self::assertSame(2, substr_count($result['html'], 'class="marklane-link-card"'));
        self::assertStringContainsString('href="' . self::URL . '"', $result['html']);
        self::assertStringContainsString('記事 &amp; title', $result['html']);
        self::assertStringContainsString('Description', $result['html']);
        self::assertStringNotContainsString('Fallback', $result['html']);
        self::assertStringNotContainsString('marklane-link-card__image', $result['html']);
        self::assertCount(1, $this->requests);
        self::assertSame(array(self::URL, '93.184.216.34', 443, '93.184.216.34'), $this->requests[0]);
    }

    public function test_standalone_markdown_links_use_their_labels_without_changing_cached_metadata(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $this->response = '<head><title>Fetched &amp; title</title><meta name="description" content="Description"></head>';
        $converter = $this->converter();
        $url = self::URL;
        $markdown = "[記事 & title]($url)\n\n[Second][ref]\n\n[ref]: $url\n\n$url";
        $html = $converter->convert($markdown)['html'];

        self::assertSame(3, substr_count($html, 'class="marklane-link-card"'));
        self::assertStringContainsString('class="marklane-link-card__title">記事 &amp; title</strong>', $html);
        self::assertStringContainsString('class="marklane-link-card__title">Second</strong>', $html);
        self::assertStringContainsString('class="marklane-link-card__title">Fetched &amp; title</strong>', $html);
        self::assertSame(3, substr_count($html, 'Description'));
        self::assertCount(1, $this->requests);
    }

    public function test_saved_labeled_card_retains_metadata_title_and_uses_current_label(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $this->response = '<head><title>Fetched title</title><meta name="description" content="Description"></head>';
        $converter = $this->converter();
        $url = self::URL;
        $saved_html = $converter->convert("[Old label]($url)")['html'];
        self::assertStringContainsString('data-marklane-card-title="Fetched title"', $saved_html);

        unset($GLOBALS['Marklane_test_transients']);
        $this->response = null;
        $result = $converter->convert("[New label]($url)\n\n$url", $saved_html);
        self::assertSame(2, substr_count($result['html'], 'class="marklane-link-card"'));
        self::assertStringContainsString('class="marklane-link-card__title">New label</strong>', $result['html']);
        self::assertStringContainsString('class="marklane-link-card__title">Fetched title</strong>', $result['html']);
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
        $html = $converter->convert(self::URL . "\n\n" . self::URL)['html'];

        self::assertSame(2, substr_count($html, 'class="marklane-link-card__image"'));
        self::assertStringContainsString('src="https://93.184.216.34/preview.jpg"', $html);
        self::assertStringContainsString('loading="lazy"', $html);
        self::assertStringContainsString('alt=""', $html);
        self::assertCount(1, $this->requests);
    }

    public function test_unsafe_thumbnail_is_omitted_without_losing_link_card(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $this->response = '<head><title>Article</title><meta property="og:image" content="https://127.0.0.1/preview.jpg"><meta name="twitter:image" content="http://93.184.216.34/preview.jpg"></head>';
        $html = $this->converter()->convert(self::URL)['html'];

        self::assertStringContainsString('class="marklane-link-card"', $html);
        self::assertStringNotContainsString('marklane-link-card__image', $html);
        self::assertCount(1, $this->requests);
    }

    public function test_non_standalone_urls_do_not_request_metadata(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $url = self::URL;
        $markdown = "See $url\n\nSee [Article]($url)\n\n[One]($url) [Two]($url)\n\n<$url>\n\n- $url\n\n- [Article]($url)\n\n> $url\n\n> [Article]($url)\n\n```\n$url\n```\n\nText\n$url\n\nText\n[Article]($url)\n\n[Local](/path)\n\n[Mail](mailto:example@example.com)\n\n[![Image](https://example.com/image.png)]($url)\n\n[**Formatted**]($url)";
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
        $saved_html = $converter->convert($url)['html'];

        unset($GLOBALS['Marklane_test_transients']);
        $this->response = null;
        $other = self::URL . '/new';
        $result = $converter->convert($url . "\n\n" . $other, $saved_html);
        self::assertSame(1, substr_count($result['html'], 'class="marklane-link-card"'));
        self::assertCount(1, $result['warnings']);
        self::assertStringContainsString(trim($saved_html), $result['html']);
        self::assertStringContainsString('href="' . $other . '">' . $other . '</a>', $result['html']);

        Marklane_Link_Cards::update_enabled(false);
        $result = $converter->convert($url, $saved_html);
        self::assertStringNotContainsString('marklane-link-card', $result['html']);
    }

    public function test_exhausted_batch_budget_keeps_saved_card(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $this->response = '<head><title>Saved</title></head>';
        $converter = $this->converter();
        $saved_html = $converter->convert(self::URL)['html'];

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
        self::assertSame($saved_html, $converter->convert(self::URL, $saved_html)['html']);
        self::assertCount(6, $this->requests);
    }
}
