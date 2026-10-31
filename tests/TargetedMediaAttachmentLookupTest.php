<?php

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

final class TargetedMediaAttachmentLookupTest extends ImporterTestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_existing_attachment_path_uses_targeted_url_lookup_without_full_attachment_index(): void
    {
        if (!function_exists('attachment_url_to_postid')) {
            eval(<<<'PHP'
function attachment_url_to_postid(string $url): int
{
    $GLOBALS['Marklane_test_attachment_url_to_postid_calls'][] = $url;
    $upload_dir = wp_upload_dir();
    $base_dir = rtrim(str_replace('\\', '/', (string) ($upload_dir['basedir'] ?? '')), '/');
    $base_url = rtrim((string) ($upload_dir['baseurl'] ?? ''), '/');

    foreach ($GLOBALS['Marklane_test_attachment_paths'] ?? array() as $attachment_id => $path) {
        $normalized_path = str_replace('\\', '/', (string) $path);
        if ($base_dir === '' || $base_url === '' || !str_starts_with($normalized_path, $base_dir . '/')) {
            continue;
        }

        $relative_path = ltrim(substr($normalized_path, strlen($base_dir)), '/');
        $canonical_url = $base_url . '/' . implode(
            '/',
            array_map('rawurlencode', explode('/', $relative_path))
        );
        if ($canonical_url === $url) {
            return (int) $attachment_id;
        }
    }

    return 0;
}
PHP
            );
        }

        $GLOBALS['Marklane_test_attachment_url_to_postid_calls'] = array();
        $resolver = new Marklane_Media_Resolver();
        $logger = new Marklane_Logger();

        $result = $resolver->resolve_markdown_image_references(
            '![Hero](./hero.jpg)',
            $this->existingAttachmentPath,
            $logger,
            true
        );

        self::assertSame('resolved', $result['resolved_images'][0]['status']);
        self::assertSame(701, $result['resolved_images'][0]['attachment_id']);
        self::assertContains(
            'https://example.com/wp-content/uploads/hero.jpg',
            $GLOBALS['Marklane_test_attachment_url_to_postid_calls']
        );

        $property = new ReflectionProperty(Marklane_Media_Resolver::class, 'attachment_index');
        $property->setAccessible(true);
        self::assertNull(
            $property->getValue($resolver),
            'A canonical upload path should resolve without loading every image attachment.'
        );
    }

    public function test_basename_fallback_queries_only_candidate_attached_files(): void
    {
        $source_dir = $this->uploadBaseDir . '/drafts';
        mkdir($source_dir, 0777, true);
        $source_path = $source_dir . '/article.md';
        file_put_contents($source_path, "# Article\n");
        $seen_args = array();
        $GLOBALS['Marklane_test_get_posts_override'] = static function (array $args) use (&$seen_args): array {
            $seen_args[] = $args;
            return array($GLOBALS['Marklane_test_posts'][701]);
        };

        try {
            $resolver = new Marklane_Media_Resolver();
            $logger = new Marklane_Logger();
            $result = $resolver->resolve_markdown_image_references(
                '![Hero](./hero.jpg)',
                $source_path,
                $logger,
                true
            );

            self::assertSame('resolved', $result['resolved_images'][0]['status']);
            self::assertSame(701, $result['resolved_images'][0]['attachment_id']);
            self::assertNotEmpty($seen_args);
            self::assertSame('attachment', $seen_args[0]['post_type']);
            self::assertSame('image', $seen_args[0]['post_mime_type']);
            self::assertArrayHasKey('meta_query', $seen_args[0]);

            $meta_query = $seen_args[0]['meta_query'];
            self::assertSame('OR', $meta_query['relation']);
            $candidate_values = array_map(
                static fn (array $query): string => (string) ($query['value'] ?? ''),
                array_values(array_filter($meta_query, 'is_array'))
            );
            self::assertContains('hero.jpg', $candidate_values);
            self::assertContains('hero.webp', $candidate_values);

            $property = new ReflectionProperty(Marklane_Media_Resolver::class, 'attachment_index');
            $property->setAccessible(true);
            self::assertNull(
                $property->getValue($resolver),
                'A basename candidate query should not build the full attachment index when it finds a match.'
            );

            $upload_property = new ReflectionProperty(Marklane_Media_Resolver::class, 'upload_file_index');
            $upload_property->setAccessible(true);
            self::assertNull(
                $upload_property->getValue($resolver),
                'A Media Library match should still avoid the recursive uploads filesystem scan.'
            );
        } finally {
            unset($GLOBALS['Marklane_test_get_posts_override']);
            if (file_exists($source_path)) {
                unlink($source_path);
            }
            if (is_dir($source_dir)) {
                rmdir($source_dir);
            }
        }
    }

    public function test_filtered_attachment_url_keeps_legacy_index_fallback(): void
    {
        $GLOBALS['Marklane_test_attachment_urls'][701] = 'https://cdn.example.com/hero.jpg';
        $resolver = new Marklane_Media_Resolver();
        $logger = new Marklane_Logger();

        $result = $resolver->resolve_featured_image(
            'https://cdn.example.com/hero.jpg',
            '',
            $logger,
            false
        );

        self::assertSame('resolved', $result['status']);
        self::assertSame(701, $result['attachment_id']);

        $property = new ReflectionProperty(Marklane_Media_Resolver::class, 'attachment_index');
        $property->setAccessible(true);
        self::assertIsArray(
            $property->getValue($resolver),
            'Filtered or custom attachment URLs should retain the compatibility fallback.'
        );
    }
}
