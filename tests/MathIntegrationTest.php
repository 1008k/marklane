<?php

use PHPUnit\Framework\TestCase;

final class MathIntegrationTest extends TestCase
{
    protected function tearDown(): void
    {
        unset(
            $GLOBALS['Marklane_test_options'],
            $GLOBALS['Marklane_test_enqueued_scripts'],
            $GLOBALS['Marklane_test_enqueued_styles']
        );

        remove_all_filters('marklane_enable_math');
    }

    public function test_it_detects_math_blocks_in_rendered_html(): void
    {
        $integration = new Marklane_Math_Integration();

        self::assertTrue(
            $integration->content_has_math('<div class="marklane-math">x = y</div>')
        );
        self::assertFalse(
            $integration->content_has_math('<div class="marklane-math-display">x = y</div>')
        );
        self::assertFalse(
            $integration->content_has_math('<div class="marklane-callout">x = y</div>')
        );
    }

    public function test_it_enqueues_assets_only_when_enabled_and_content_contains_math(): void
    {
        Marklane_Math_Integration::update_enabled(true);

        $runtime_dir = MARKLANE_PLUGIN_PATH . 'assets/vendor';
        $runtime_path = $runtime_dir . '/temml.min.js';
        $created_runtime_dir = !is_dir($runtime_dir);
        $created_runtime = !file_exists($runtime_path);

        if ($created_runtime_dir) {
            mkdir($runtime_dir, 0777, true);
        }
        if ($created_runtime) {
            file_put_contents($runtime_path, 'var temml = {};');
        }

        try {
            $integration = new Marklane_Math_Integration();
            $integration->track_math_usage_in_content('<div class="marklane-math">x = y</div>');
            $integration->enqueue_assets();

            self::assertArrayHasKey('marklane-math-renderer', $GLOBALS['Marklane_test_enqueued_styles']);
            self::assertSame(array(), $GLOBALS['Marklane_test_enqueued_styles']['marklane-math-renderer']['deps']);

            self::assertArrayHasKey('marklane-temml', $GLOBALS['Marklane_test_enqueued_scripts']);
            self::assertSame('defer', $GLOBALS['Marklane_test_enqueued_scripts']['marklane-temml']['strategy']);
            self::assertFalse($GLOBALS['Marklane_test_enqueued_scripts']['marklane-temml']['in_footer']);
            self::assertSame(
                'https://example.com/plugins/marklane/assets/vendor/temml.min.js',
                $GLOBALS['Marklane_test_enqueued_scripts']['marklane-temml']['src']
            );
            self::assertArrayHasKey('marklane-math-renderer', $GLOBALS['Marklane_test_enqueued_scripts']);
            self::assertSame('defer', $GLOBALS['Marklane_test_enqueued_scripts']['marklane-math-renderer']['strategy']);
            self::assertFalse($GLOBALS['Marklane_test_enqueued_scripts']['marklane-math-renderer']['in_footer']);
            self::assertSame(
                'https://example.com/plugins/marklane/assets/math-render.js',
                $GLOBALS['Marklane_test_enqueued_scripts']['marklane-math-renderer']['src']
            );
            self::assertSame(array('marklane-temml'), $GLOBALS['Marklane_test_enqueued_scripts']['marklane-math-renderer']['deps']);
        } finally {
            if ($created_runtime) {
                unlink($runtime_path);
            }
            if ($created_runtime_dir) {
                rmdir($runtime_dir);
            }
        }
    }

    public function test_it_skips_assets_when_disabled_or_no_math_exists(): void
    {
        $integration = new Marklane_Math_Integration();

        $integration->track_math_usage_in_content('<div class="marklane-math">x = y</div>');
        $integration->enqueue_assets();
        self::assertArrayNotHasKey('marklane-temml', $GLOBALS['Marklane_test_enqueued_scripts'] ?? array());

        Marklane_Math_Integration::update_enabled(true);
        $integration = new Marklane_Math_Integration();
        $integration->enqueue_assets();
        self::assertArrayNotHasKey('marklane-temml', $GLOBALS['Marklane_test_enqueued_scripts'] ?? array());
    }
}
