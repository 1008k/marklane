<?php

use PHPUnit\Framework\TestCase;

final class ExtendedMarkdownIntegrationTest extends TestCase
{
    protected function tearDown(): void
    {
        unset(
            $GLOBALS['Marklane_test_options'],
            $GLOBALS['Marklane_test_enqueued_scripts'],
            $GLOBALS['Marklane_test_enqueued_styles']
        );

        remove_all_filters('marklane_enable_extended_markdown');
    }

    public function test_it_enqueues_styles_only_when_enabled(): void
    {
        $integration = new Marklane_Extended_Markdown_Integration();

        $integration->enqueue_assets();
        self::assertArrayNotHasKey('marklane-extended-markdown', $GLOBALS['Marklane_test_enqueued_styles'] ?? array());
        self::assertArrayNotHasKey('marklane-extended-markdown', $GLOBALS['Marklane_test_enqueued_scripts'] ?? array());

        Marklane_Extended_Markdown_Integration::update_enabled(true);
        $integration->enqueue_assets();

        self::assertArrayHasKey('marklane-extended-markdown', $GLOBALS['Marklane_test_enqueued_styles']);
        self::assertSame(
            'https://example.com/plugins/marklane/assets/extended-markdown.css',
            $GLOBALS['Marklane_test_enqueued_styles']['marklane-extended-markdown']['src']
        );
        self::assertSame(array(), $GLOBALS['Marklane_test_enqueued_styles']['marklane-extended-markdown']['deps']);
        self::assertArrayHasKey('marklane-extended-markdown', $GLOBALS['Marklane_test_enqueued_scripts']);
        self::assertSame(
            'https://example.com/plugins/marklane/assets/extended-markdown.js',
            $GLOBALS['Marklane_test_enqueued_scripts']['marklane-extended-markdown']['src']
        );
        self::assertSame(array(), $GLOBALS['Marklane_test_enqueued_scripts']['marklane-extended-markdown']['deps']);
    }
}
