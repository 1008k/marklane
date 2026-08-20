<?php

final class MarkdownSizeLimitTest extends ImporterTestCase
{
    public function test_markdown_larger_than_configured_limit_is_rejected_before_parsing(): void
    {
        $seen_default_limit = 0;
        add_filter(
            'marklane_max_markdown_bytes',
            static function (int $max_bytes) use (&$seen_default_limit): int {
                $seen_default_limit = $max_bytes;
                return 32;
            }
        );

        $path = tempnam(sys_get_temp_dir(), 'mui-size');
        file_put_contents($path, str_repeat('a', 64));

        $result = $this->createImporter()->process(
            array(
                'name' => 'large.md',
                'tmp_name' => $path,
                'error' => UPLOAD_ERR_OK,
                'size' => 64,
            ),
            array('dry_run' => true)
        );

        self::assertSame(5 * 1024 * 1024, $seen_default_limit);
        self::assertFalse($result['success']);
        self::assertSame('error', $result['action']);
        self::assertSame(
            'The Markdown file exceeds the configured size limit.',
            $result['logs'][0]['message']
        );

        remove_all_filters('marklane_max_markdown_bytes');
        unlink($path);
    }
}
