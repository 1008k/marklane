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


    public function test_bundled_mermaid_script_is_a_small_esm_loader(): void
    {
        $loader_path = MARKLANE_PLUGIN_PATH . 'assets/vendor/mermaid.min.js';
        $loader = file_get_contents($loader_path);

        self::assertIsString($loader);
        self::assertLessThan(10000, strlen($loader));
        self::assertStringContainsString('marklaneMermaidReady', $loader);
        self::assertStringContainsString('import(moduleUrl.href)', $loader);
        self::assertStringContainsString('mermaid.esm.min.mjs', $loader);
        self::assertStringContainsString('moduleUrl.host = window.location.host', $loader);
        self::assertStringContainsString('moduleUrl.search = loaderUrl.search', $loader);
    }

    public function test_it_detects_mermaid_code_blocks_in_rendered_html(): void
    {
        $integration = new Marklane_Mermaid_Integration();

        self::assertTrue(
            $integration->content_has_mermaid('<pre><code class="language-mermaid">graph TD;</code></pre>')
        );
        self::assertTrue(
            $integration->content_has_mermaid("<pre><code class='language-mermaid'>graph TD;</code></pre>")
        );
        self::assertTrue(
            $integration->content_has_mermaid('<pre class="wp-block-code language-mermaid"><code>graph TD;</code></pre>')
        );
        self::assertFalse(
            $integration->content_has_mermaid('<pre><code class="language-php">echo "hello";</code></pre>')
        );
    }

    public function test_it_enqueues_assets_only_when_enabled_and_content_contains_mermaid(): void
    {
        Marklane_Mermaid_Integration::update_enabled(true);

        $integration = new Marklane_Mermaid_Integration();
        $integration->track_mermaid_usage_in_content('<pre><code class="language-mermaid">graph TD;</code></pre>');
        $integration->enqueue_assets();

        self::assertArrayHasKey('marklane-mermaid', $GLOBALS['Marklane_test_enqueued_scripts']);
        self::assertArrayHasKey('marklane-mermaid-renderer', $GLOBALS['Marklane_test_enqueued_scripts']);
        self::assertSame(
            'https://example.com/plugins/marklane/assets/vendor/mermaid.min.js',
            $GLOBALS['Marklane_test_enqueued_scripts']['marklane-mermaid']['src']
        );
        self::assertArrayNotHasKey(
            'marklane-mermaid-renderer',
            $GLOBALS['Marklane_test_inline_scripts'] ?? array()
        );
    }

    public function test_it_skips_assets_when_disabled_or_no_mermaid_exists(): void
    {
        $integration = new Marklane_Mermaid_Integration();

        $integration->enqueue_assets();
        self::assertArrayNotHasKey('marklane-mermaid', $GLOBALS['Marklane_test_enqueued_scripts'] ?? array());

        Marklane_Mermaid_Integration::update_enabled(true);
        $integration->enqueue_assets();
        self::assertArrayNotHasKey('marklane-mermaid', $GLOBALS['Marklane_test_enqueued_scripts'] ?? array());
    }

    public function test_mermaid_script_source_can_be_replaced(): void
    {
        Marklane_Mermaid_Integration::update_enabled(true);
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
        add_filter('marklane_mermaid_script_src', static fn (): string => 'https://example.com/filter-only-mermaid.min.js');

        $integration = new Marklane_Mermaid_Integration();
        $integration->track_mermaid_usage_in_content('<pre><code class="language-mermaid">graph TD;</code></pre>');
        $integration->enqueue_assets();

        self::assertSame(
            'https://example.com/filter-only-mermaid.min.js',
            $GLOBALS['Marklane_test_enqueued_scripts']['marklane-mermaid']['src']
        );
    }

    public function test_it_requires_the_local_mermaid_asset_file(): void
    {
        Marklane_Mermaid_Integration::update_enabled(true);
        $local_asset = MARKLANE_PLUGIN_PATH . 'assets/vendor/mermaid.min.js';
        $temporary_asset = MARKLANE_PLUGIN_PATH . 'assets/vendor/mermaid.min.js.test-backup';

        rename($local_asset, $temporary_asset);

        try {
            $integration = new Marklane_Mermaid_Integration();
            $integration->track_mermaid_usage_in_content('<pre><code class="language-mermaid">graph TD;</code></pre>');
            $integration->enqueue_assets();

            self::assertArrayNotHasKey('marklane-mermaid', $GLOBALS['Marklane_test_enqueued_scripts'] ?? array());
        } finally {
            rename($temporary_asset, $local_asset);
        }
    }

    public function test_filter_override_still_works_without_the_local_mermaid_asset_file(): void
    {
        Marklane_Mermaid_Integration::update_enabled(true);
        add_filter('marklane_mermaid_script_src', static fn (): string => 'https://example.com/override-mermaid.min.js');

        $local_asset = MARKLANE_PLUGIN_PATH . 'assets/vendor/mermaid.min.js';
        $temporary_asset = MARKLANE_PLUGIN_PATH . 'assets/vendor/mermaid.min.js.test-backup';
        rename($local_asset, $temporary_asset);

        try {
            $integration = new Marklane_Mermaid_Integration();
            $integration->track_mermaid_usage_in_content('<pre><code class="language-mermaid">graph TD;</code></pre>');
            $integration->enqueue_assets();

            self::assertSame(
                'https://example.com/override-mermaid.min.js',
                $GLOBALS['Marklane_test_enqueued_scripts']['marklane-mermaid']['src']
            );
        } finally {
            rename($temporary_asset, $local_asset);
        }
    }
}
