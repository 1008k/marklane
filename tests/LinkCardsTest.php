<?php

use PHPUnit\Framework\TestCase;

final class LinkCardsTest extends TestCase
{
    private const URL = 'https://93.184.216.34/example';

    protected function setUp(): void
    {
        unset($GLOBALS['Marklane_test_options'], $GLOBALS['Marklane_test_transients'], $GLOBALS['Marklane_test_http_requests'], $GLOBALS['Marklane_test_http_response']);
        (new ReflectionProperty(Marklane_Link_Cards::class, 'requests'))->setValue(null, 0);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['Marklane_test_options'], $GLOBALS['Marklane_test_transients'], $GLOBALS['Marklane_test_http_requests'], $GLOBALS['Marklane_test_http_response']);
    }

    private function fake_html(string $html, int $status = 200): void
    {
        $GLOBALS['Marklane_test_http_response'] = array(
            'response' => array('code' => $status),
            'headers' => array('content-type' => 'text/html; charset=UTF-8'),
            'body' => $html,
        );
    }

    public function test_default_does_not_request_urls(): void
    {
        $result = (new Marklane_Markdown_Converter())->convert(self::URL);
        self::assertStringNotContainsString('marklane-link-card', $result['html']);
        self::assertEmpty($GLOBALS['Marklane_test_http_requests'] ?? array());
    }

    public function test_standalone_url_uses_metadata_and_cache(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $this->fake_html('<html><head><title>Fallback</title><meta property="og:title" content="記事 &amp; title"><meta name="description" content="Description"></head></html>');
        $converter = new Marklane_Markdown_Converter();
        $result = $converter->convert(self::URL . "\n\n" . self::URL);
        self::assertSame(2, substr_count($result['html'], 'class="marklane-link-card"'));
        self::assertStringContainsString('href="' . self::URL . '"', $result['html']);
        self::assertStringContainsString('記事 &amp; title', $result['html']);
        self::assertStringContainsString('Description', $result['html']);
        self::assertStringNotContainsString('Fallback', $result['html']);
        self::assertStringNotContainsString('marklane-link-card__image', $result['html']);
        self::assertCount(1, $GLOBALS['Marklane_test_http_requests']);
        $args = $GLOBALS['Marklane_test_http_requests'][0][1];
        self::assertSame(0, $args['redirection']);
        self::assertSame(2, $args['timeout']);
        self::assertSame(262144, $args['limit_response_size']);
    }

    public function test_thumbnail_is_lazy_loaded_without_an_image_request_during_conversion(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $this->fake_html('<head><title>Article</title><meta property="og:image" content="https://93.184.216.34/preview.jpg"></head>');
        $converter = new Marklane_Markdown_Converter();
        $html = $converter->convert(self::URL . "\n\n" . self::URL)['html'];

        self::assertSame(2, substr_count($html, 'class="marklane-link-card__image"'));
        self::assertStringContainsString('src="https://93.184.216.34/preview.jpg"', $html);
        self::assertStringContainsString('loading="lazy"', $html);
        self::assertStringContainsString('alt=""', $html);
        self::assertCount(1, $GLOBALS['Marklane_test_http_requests']);
    }

    public function test_unsafe_thumbnail_is_omitted_without_losing_link_card(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $this->fake_html('<head><title>Article</title><meta property="og:image" content="https://127.0.0.1/preview.jpg"><meta name="twitter:image" content="http://93.184.216.34/preview.jpg"></head>');
        $html = (new Marklane_Markdown_Converter())->convert(self::URL)['html'];

        self::assertStringContainsString('class="marklane-link-card"', $html);
        self::assertStringNotContainsString('marklane-link-card__image', $html);
        self::assertCount(1, $GLOBALS['Marklane_test_http_requests']);
    }

    public function test_non_standalone_urls_do_not_request_metadata(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $url = self::URL;
        $markdown = "See $url\n\n[{$url}]({$url})\n\n<$url>\n\n- $url\n\n> $url\n\n```\n$url\n```\n\nText\n$url\n";
        $result = (new Marklane_Markdown_Converter())->convert($markdown);
        self::assertStringNotContainsString('marklane-link-card', $result['html']);
        self::assertEmpty($GLOBALS['Marklane_test_http_requests'] ?? array());
    }

    public function test_private_address_does_not_request_metadata(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $result = (new Marklane_Markdown_Converter())->convert("http://127.0.0.1/\n\nhttp://169.254.169.254/\n\nhttp://localhost/");
        self::assertStringNotContainsString('marklane-link-card', $result['html']);
        self::assertEmpty($GLOBALS['Marklane_test_http_requests'] ?? array());
    }

    public function test_failed_response_keeps_original_link_and_is_cached(): void
    {
        Marklane_Link_Cards::update_enabled(true);
        $this->fake_html('<title>Redirect</title>', 302);
        $converter = new Marklane_Markdown_Converter();
        $result = $converter->convert(self::URL);
        self::assertStringNotContainsString('marklane-link-card', $result['html']);
        self::assertStringContainsString('href="' . self::URL . '"', $result['html']);
        $converter->convert(self::URL);
        self::assertCount(1, $GLOBALS['Marklane_test_http_requests']);
    }
}
