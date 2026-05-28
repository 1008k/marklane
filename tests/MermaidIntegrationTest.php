<?php

use PHPUnit\Framework\TestCase;

final class MermaidIntegrationTest extends TestCase
{
    protected function tearDown(): void
    {
        unset(
            $GLOBALS['Marklane_test_options'],
            $GLOBALS['Marklane_test_enqueued_scripts'],
            $GLOBALS['Marklane_test_inline_scripts'],
            $GLOBALS['post']
        );

        remove_all_filters('marklane_mermaid_script_src');
    }

    public function test_it_detects_mermaid_code_blocks_in_rendered_html(): void
    {
        $integration = new Marklane_Mermaid_Integration();

        self::assertTrue(
            $integration->content_has_mermaid('<pre><code class="language-mermaid">graph TD;</code></pre>')
        );
        self::assertFalse(
            $integration->content_has_mermaid('<pre><code class="language-php">echo "hello";</code></pre>')
        );
    }

    public function test_it_enqueues_assets_only_when_enabled_and_content_contains_mermaid(): void
    {
        Marklane_Mermaid_Integration::update_enabled(true);
        Marklane_Mermaid_Integration::update_script_url('https://example.com/mermaid.min.js');

        $integration = new Marklane_Mermaid_Integration();
        $integration->track_mermaid_usage_in_content('<pre><code class="language-mermaid">graph TD;</code></pre>');
        $integration->enqueue_assets();

        self::assertArrayHasKey('marklane-mermaid', $GLOBALS['Marklane_test_enqueued_scripts']);
        self::assertArrayHasKey('marklane-mermaid-renderer', $GLOBALS['Marklane_test_enqueued_scripts']);
        self::assertSame(
            'https://example.com/mermaid.min.js',
            $GLOBALS['Marklane_test_enqueued_scripts']['marklane-mermaid']['src']
        );
        self::assertNotEmpty($GLOBALS['Marklane_test_inline_scripts']['marklane-mermaid-renderer']);
    }

    public function test_it_skips_assets_when_disabled_or_no_mermaid_exists(): void
    {
        $integration = new Marklane_Mermaid_Integration();
        Marklane_Mermaid_Integration::update_script_url('https://example.com/mermaid.min.js');

        $integration->enqueue_assets();
        self::assertArrayNotHasKey('marklane-mermaid', $GLOBALS['Marklane_test_enqueued_scripts'] ?? array());

        Marklane_Mermaid_Integration::update_enabled(true);
        $integration->enqueue_assets();
        self::assertArrayNotHasKey('marklane-mermaid', $GLOBALS['Marklane_test_enqueued_scripts'] ?? array());
    }

    public function test_mermaid_script_source_can_be_replaced(): void
    {
        Marklane_Mermaid_Integration::update_enabled(true);
        Marklane_Mermaid_Integration::update_script_url('https://example.com/default-mermaid.min.js');
        add_filter('marklane_mermaid_script_src', static fn (): string => 'https://example.com/mermaid.min.js');

        $integration = new Marklane_Mermaid_Integration();
        $integration->track_mermaid_usage_in_content('<pre><code class="language-mermaid">graph TD;</code></pre>');
        $integration->enqueue_assets();

        self::assertSame(
            'https://example.com/mermaid.min.js',
            $GLOBALS['Marklane_test_enqueued_scripts']['marklane-mermaid']['src']
        );
    }

    public function test_filter_only_script_source_still_enqueues_assets(): void
    {
        Marklane_Mermaid_Integration::update_enabled(true);
        Marklane_Mermaid_Integration::update_script_url('');
        add_filter('marklane_mermaid_script_src', static fn (): string => 'https://example.com/filter-only-mermaid.min.js');

        $integration = new Marklane_Mermaid_Integration();
        $integration->track_mermaid_usage_in_content('<pre><code class="language-mermaid">graph TD;</code></pre>');
        $integration->enqueue_assets();

        self::assertSame(
            'https://example.com/filter-only-mermaid.min.js',
            $GLOBALS['Marklane_test_enqueued_scripts']['marklane-mermaid']['src']
        );
    }

    public function test_it_requires_a_non_empty_script_url(): void
    {
        Marklane_Mermaid_Integration::update_enabled(true);
        Marklane_Mermaid_Integration::update_script_url('');

        $integration = new Marklane_Mermaid_Integration();
        $integration->track_mermaid_usage_in_content('<pre><code class="language-mermaid">graph TD;</code></pre>');
        $integration->enqueue_assets();

        self::assertArrayNotHasKey('marklane-mermaid', $GLOBALS['Marklane_test_enqueued_scripts'] ?? array());
    }
}
