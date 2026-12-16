<?php

use PHPUnit\Framework\TestCase;

final class MermaidIntegrationTest extends TestCase
{
    protected function tearDown(): void
    {
        unset(
            $GLOBALS['Marklane_test_options'],
            $GLOBALS['Marklane_test_enqueued_scripts'],
            $GLOBALS['Marklane_test_enqueued_styles'],
            $GLOBALS['Marklane_test_registered_styles'],
            $GLOBALS['Marklane_test_inline_styles'],
            $GLOBALS['Marklane_test_inline_scripts'],
            $GLOBALS['post']
        );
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

    public function test_it_enqueues_bridge_only_when_needed(): void
    {
        Marklane_Mermaid_Integration::update_enabled(true);

        $runtime_dir = MARKLANE_PLUGIN_PATH . 'assets/vendor/mermaid';
        $runtime_path = $runtime_dir . '/mermaid.esm.min.js';
        $created_runtime_dir = false;
        $original_runtime = file_exists($runtime_path) ? file_get_contents($runtime_path) : null;

        if (!is_dir($runtime_dir)) {
            mkdir($runtime_dir, 0777, true);
            $created_runtime_dir = true;
        }
        file_put_contents($runtime_path, 'export default {};');

        try {
            $integration = new Marklane_Mermaid_Integration();
            $integration->track_mermaid_usage_in_content('<pre><code class="language-mermaid">graph TD;</code></pre>');
            $integration->enqueue_assets();

            self::assertArrayHasKey('marklane-mermaid-renderer', $GLOBALS['Marklane_test_enqueued_styles']);
            self::assertFalse($GLOBALS['Marklane_test_registered_styles']['marklane-mermaid-renderer']);
            $integration->enqueue_assets();
            self::assertSame(
                array('.marklane-mermaid foreignObject p { color: inherit; }'),
                $GLOBALS['Marklane_test_inline_styles']['marklane-mermaid-renderer']
            );
            self::assertArrayHasKey('marklane-mermaid-renderer', $GLOBALS['Marklane_test_enqueued_scripts']);
            self::assertSame('defer', $GLOBALS['Marklane_test_enqueued_scripts']['marklane-mermaid-renderer']['strategy']);
            self::assertFalse($GLOBALS['Marklane_test_enqueued_scripts']['marklane-mermaid-renderer']['in_footer']);
            self::assertSame(array(), $GLOBALS['Marklane_test_enqueued_scripts']['marklane-mermaid-renderer']['deps']);
            self::assertArrayNotHasKey(
                'marklane-mermaid-renderer',
                $GLOBALS['Marklane_test_inline_scripts'] ?? array()
            );
        } finally {
            if (is_string($original_runtime)) {
                file_put_contents($runtime_path, $original_runtime);
            } else {
                @unlink($runtime_path);
            }

            if ($created_runtime_dir) {
                @rmdir($runtime_dir);
            }
        }
    }

    public function test_it_skips_assets_when_disabled_or_no_mermaid_exists(): void
    {
        $integration = new Marklane_Mermaid_Integration();

        $integration->enqueue_assets();
        self::assertArrayNotHasKey('marklane-mermaid-renderer', $GLOBALS['Marklane_test_enqueued_scripts'] ?? array());
        self::assertArrayNotHasKey('marklane-mermaid-renderer', $GLOBALS['Marklane_test_enqueued_styles'] ?? array());
        self::assertArrayNotHasKey('marklane-mermaid-renderer', $GLOBALS['Marklane_test_inline_styles'] ?? array());

        Marklane_Mermaid_Integration::update_enabled(true);
        $integration->enqueue_assets();
        self::assertArrayNotHasKey('marklane-mermaid-renderer', $GLOBALS['Marklane_test_enqueued_scripts'] ?? array());
        self::assertArrayNotHasKey('marklane-mermaid-renderer', $GLOBALS['Marklane_test_enqueued_styles'] ?? array());
        self::assertArrayNotHasKey('marklane-mermaid-renderer', $GLOBALS['Marklane_test_inline_styles'] ?? array());
    }
}
