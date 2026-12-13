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

        $integration->render_callouts('<blockquote class="marklane-callout marklane-callout-note"><p>Note</p></blockquote>');
        $integration->enqueue_assets();

        self::assertArrayHasKey('marklane-extended-markdown', $GLOBALS['Marklane_test_enqueued_styles']);
        self::assertSame(
            'https://example.com/plugins/marklane/assets/extended-markdown.css',
            $GLOBALS['Marklane_test_enqueued_styles']['marklane-extended-markdown']['src']
        );
        self::assertSame(array(), $GLOBALS['Marklane_test_enqueued_styles']['marklane-extended-markdown']['deps']);
        self::assertArrayNotHasKey('marklane-extended-markdown', $GLOBALS['Marklane_test_enqueued_scripts'] ?? array());
    }

    public function test_it_renders_titles_without_javascript_and_preserves_other_html(): void
    {
        Marklane_Extended_Markdown_Integration::update_enabled(true);
        $integration = new Marklane_Extended_Markdown_Integration();
        $prefix = "<figure data-x='1'><img src='test.png'></figure>";
        $suffix = '<p>Other &amp; unchanged</p>';
        $source = $prefix . '<blockquote class="marklane-callout marklane-callout-note"><p>Body</p></blockquote>' . $suffix;
        $html = $integration->render_callouts($source);
        self::assertSame($prefix . '<blockquote class="marklane-callout marklane-callout-note"><div class="marklane-callout__title">Note</div><p>Body</p></blockquote>' . $suffix, $html);
        self::assertSame($html, $integration->render_callouts($html));
    }

    public function test_it_renders_legacy_markers_and_preserves_custom_titles(): void
    {
        Marklane_Extended_Markdown_Integration::update_enabled(true);
        $integration = new Marklane_Extended_Markdown_Integration();
        $html = $integration->render_callouts('<blockquote><p>[!SUCCESS] 日本語<br>Body</p></blockquote>');
        self::assertStringContainsString('marklane-callout-tip', $html);
        self::assertStringContainsString('<span class="marklane-callout__accessible-type">Tip: </span>', $html);
        self::assertStringContainsString('日本語', $html);
        self::assertStringContainsString('<p>Body</p>', $html);
        self::assertStringNotContainsString('[!SUCCESS]', $html);
        self::assertSame($html, $integration->render_callouts($html));
    }

    public function test_it_renders_callouts_containing_html5_elements(): void
    {
        Marklane_Extended_Markdown_Integration::update_enabled(true);
        $integration = new Marklane_Extended_Markdown_Integration();
        $body = '<figure><img src="test.png"><figcaption>Caption</figcaption></figure><details><summary>More</summary><p>Body</p></details>';
        foreach (array(
            '<blockquote class="marklane-callout marklane-callout-note">' . $body . '</blockquote>',
            '<blockquote><p>[!NOTE]</p>' . $body . '</blockquote>',
        ) as $source) {
            $html = $integration->render_callouts($source);
            self::assertStringContainsString('<div class="marklane-callout__title">Note</div>', $html);
            self::assertStringContainsString($body, $html);
            self::assertStringNotContainsString('[!NOTE]', $html);
        }
    }

    public function test_it_preserves_fragments_with_html5_only_character_references(): void
    {
        Marklane_Extended_Markdown_Integration::update_enabled(true);
        $integration = new Marklane_Extended_Markdown_Integration();
        $ordinary = '<blockquote class="marklane-callout marklane-callout-note"><p>Normal &amp; safe</p></blockquote>';

        foreach (array(
            '<blockquote class="marklane-callout marklane-callout-note"><p>&hopf;</p></blockquote>',
            '<blockquote><p>[!NOTE]</p><p>&NotEqualTilde;</p></blockquote>',
            '<blockquote class="marklane-callout marklane-callout-note"><p title="&apos;">Text</p></blockquote>',
        ) as $source) {
            self::assertSame($source, $integration->render_callouts($source));
            self::assertSame(
                $source . '<blockquote class="marklane-callout marklane-callout-note"><div class="marklane-callout__title">Note</div><p>Normal &amp; safe</p></blockquote>',
                $integration->render_callouts($source . $ordinary)
            );
        }
    }

    public function test_it_leaves_disabled_unknown_and_commented_callouts_unchanged(): void
    {
        $integration = new Marklane_Extended_Markdown_Integration();
        $source = '<blockquote><p>[!NOTE] Body</p></blockquote>';
        self::assertSame($source, $integration->render_callouts($source));
        Marklane_Extended_Markdown_Integration::update_enabled(true);
        foreach (array(
            '<blockquote><p>[!UNKNOWN] Body</p></blockquote>',
            '<!-- ' . $source . ' -->',
            '<script>var x = "' . $source . '";</script>',
            '<blockquote><p>[!NOTE] Unclosed',
        ) as $html) {
            self::assertSame($html, $integration->render_callouts($html));
        }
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
