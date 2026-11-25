<?php

use PHPUnit\Framework\TestCase;

final class ExtendedMarkdownIntegrationTest extends TestCase
{
    protected function tearDown(): void
    {
        unset(
            $GLOBALS['Marklane_test_options'],
            $GLOBALS['Marklane_test_enqueued_scripts'],
            $GLOBALS['Marklane_test_enqueued_styles'],
            $GLOBALS['wp_query']
        );

        remove_all_filters('marklane_enable_extended_markdown');
    }

    public function test_it_detects_callouts_in_rendered_html(): void
    {
        $integration = new Marklane_Extended_Markdown_Integration();

        self::assertTrue(
            $integration->content_has_callout('<blockquote class="marklane-callout marklane-callout-note"><p>Note</p></blockquote>')
        );
        self::assertTrue(
            $integration->content_has_callout("<blockquote class='marklane-callout marklane-callout-note'><p>Note</p></blockquote>")
        );
        self::assertTrue(
            $integration->content_has_callout('<blockquote><p>[!WARNING] Careful</p><p>Body</p></blockquote>')
        );
        self::assertTrue(
            $integration->content_has_callout('<blockquote><p>[!SUCCESS] Nice</p><p>Body</p></blockquote>')
        );
        self::assertFalse(
            $integration->content_has_callout('<blockquote><p>Regular quote</p></blockquote>')
        );
        self::assertFalse(
            $integration->content_has_callout('<blockquote><p>[!UNKNOWN] Regular quote</p></blockquote>')
        );
        self::assertFalse(
            $integration->content_has_callout('<blockquote><p>Regular quote</p></blockquote><p>[!NOTE] Not a blockquote callout</p>')
        );
    }

    public function test_it_enqueues_assets_only_when_enabled_and_content_contains_callout(): void
    {
        $integration = new Marklane_Extended_Markdown_Integration();

        $integration->enqueue_assets();
        self::assertArrayNotHasKey('marklane-extended-markdown', $GLOBALS['Marklane_test_enqueued_styles'] ?? array());
        self::assertArrayNotHasKey('marklane-extended-markdown', $GLOBALS['Marklane_test_enqueued_scripts'] ?? array());

        Marklane_Extended_Markdown_Integration::update_enabled(true);
        $integration = new Marklane_Extended_Markdown_Integration();
        $integration->enqueue_assets();
        self::assertArrayNotHasKey('marklane-extended-markdown', $GLOBALS['Marklane_test_enqueued_styles'] ?? array());

        $integration->track_callout_usage_in_content('<blockquote class="marklane-callout marklane-callout-note"><p>Note</p></blockquote>');
        $integration->enqueue_assets();

        self::assertArrayHasKey('marklane-extended-markdown', $GLOBALS['Marklane_test_enqueued_styles']);
        self::assertSame(
            'https://example.com/plugins/marklane/assets/extended-markdown.css',
            $GLOBALS['Marklane_test_enqueued_styles']['marklane-extended-markdown']['src']
        );
        self::assertSame(array(), $GLOBALS['Marklane_test_enqueued_styles']['marklane-extended-markdown']['deps']);
        self::assertArrayHasKey('marklane-extended-markdown', $GLOBALS['Marklane_test_enqueued_scripts']);
        self::assertSame('defer', $GLOBALS['Marklane_test_enqueued_scripts']['marklane-extended-markdown']['strategy']);
        self::assertFalse($GLOBALS['Marklane_test_enqueued_scripts']['marklane-extended-markdown']['in_footer']);
        self::assertSame(
            'https://example.com/plugins/marklane/assets/extended-markdown.js',
            $GLOBALS['Marklane_test_enqueued_scripts']['marklane-extended-markdown']['src']
        );
        self::assertSame(array(), $GLOBALS['Marklane_test_enqueued_scripts']['marklane-extended-markdown']['deps']);
    }

    public function test_it_detects_callouts_from_main_query_posts(): void
    {
        Marklane_Extended_Markdown_Integration::update_enabled(true);
        $GLOBALS['wp_query'] = new WP_Query(array(
            new WP_Post(1, 'example', 'post', 'Example', 'publish', '<blockquote><p>[!NOTE] Heads up</p></blockquote>'),
        ));

        $integration = new Marklane_Extended_Markdown_Integration();
        $integration->detect_callouts_in_main_query();
        $integration->enqueue_assets();

        self::assertArrayHasKey('marklane-extended-markdown', $GLOBALS['Marklane_test_enqueued_styles']);
    }
}
