<?php

final class MediaFallbackPerformanceTest extends ImporterTestCase
{
    public function test_registered_media_library_fallback_avoids_recursive_upload_scan(): void
    {
        $sourceDir = $this->uploadBaseDir . '/drafts';
        mkdir($sourceDir, 0777, true);
        $sourcePath = $sourceDir . '/article.md';
        file_put_contents($sourcePath, "# Article\n");

        try {
            $resolver = new Marklane_Media_Resolver();
            $logger = new Marklane_Logger();

            $result = $resolver->resolve_markdown_image_references(
                '![Hero](./hero.jpg)',
                $sourcePath,
                $logger,
                true
            );

            self::assertSame('resolved', $result['resolved_images'][0]['status']);
            self::assertSame(701, $result['resolved_images'][0]['attachment_id']);

            $property = new ReflectionProperty(Marklane_Media_Resolver::class, 'upload_file_index');
            $property->setAccessible(true);
            self::assertNull(
                $property->getValue($resolver),
                'Registered Media Library fallback should resolve before building the recursive uploads index.'
            );
        } finally {
            if (file_exists($sourcePath)) {
                unlink($sourcePath);
            }
            if (is_dir($sourceDir)) {
                rmdir($sourceDir);
            }
        }
    }

    public function test_invalid_media_library_candidate_does_not_block_uploads_fallback(): void
    {
        $sourceDir = $this->uploadBaseDir . '/drafts';
        mkdir($sourceDir, 0777, true);
        $sourcePath = $sourceDir . '/article.md';
        file_put_contents($sourcePath, "# Article\n");
        $GLOBALS['Marklane_test_attachment_images'][701] = false;

        try {
            $resolver = new Marklane_Media_Resolver();
            $logger = new Marklane_Logger();

            $result = $resolver->resolve_markdown_image_references(
                '![Hero](./hero.jpg)',
                $sourcePath,
                $logger,
                true
            );

            self::assertSame('unregistered', $result['resolved_images'][0]['status']);

            $property = new ReflectionProperty(Marklane_Media_Resolver::class, 'upload_file_index');
            $property->setAccessible(true);
            self::assertIsArray(
                $property->getValue($resolver),
                'An invalid Media Library candidate must fall through to the uploads filesystem fallback.'
            );
        } finally {
            if (file_exists($sourcePath)) {
                unlink($sourcePath);
            }
            if (is_dir($sourceDir)) {
                rmdir($sourceDir);
            }
        }
    }
}
