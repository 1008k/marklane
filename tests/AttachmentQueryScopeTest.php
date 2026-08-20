<?php

final class AttachmentQueryScopeTest extends ImporterTestCase
{
    protected function tearDown(): void
    {
        unset(
            $GLOBALS['Marklane_test_get_posts_override'],
            $GLOBALS['Marklane_test_fifu_available']
        );

        parent::tearDown();
    }

    public function test_markdown_reuse_queries_only_text_attachment_mime_types(): void
    {
        $calls = array();
        $GLOBALS['Marklane_test_get_posts_override'] = static function (array $args) use (&$calls): array {
            $calls[] = $args;
            return array();
        };

        file_put_contents(
            $this->markdownPath,
            <<<'MD'
            ---
            title: Query Scope
            slug: query-scope
            postType: post
            ---
            # Query Scope

            Body
            MD
        );

        $result = $this->createImporter()->process(
            array(
                'name' => 'query-scope.md',
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => false,
                'allow_update' => false,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertTrue($result['success']);

        $attachment_queries = array_values(
            array_filter(
                $calls,
                static fn (array $args): bool => ($args['post_type'] ?? '') === 'attachment'
            )
        );

        self::assertNotEmpty($attachment_queries);
        foreach ($attachment_queries as $query) {
            self::assertSame(
                array('text/plain', 'text/markdown', 'text/x-markdown'),
                $query['post_mime_type'] ?? null
            );
        }
    }

    public function test_media_index_queries_only_image_attachments(): void
    {
        $calls = array();
        $GLOBALS['Marklane_test_fifu_available'] = false;
        $GLOBALS['Marklane_test_get_posts_override'] = static function (array $args) use (&$calls): array {
            $calls[] = $args;
            return array();
        };

        $resolver = new Marklane_Media_Resolver();
        $logger = new Marklane_Logger();

        try {
            $resolver->resolve_featured_image(
                'https://example.com/uploads/hero.jpg',
                '',
                $logger,
                false
            );
            self::fail('Expected unresolved featured image to fail.');
        } catch (Marklane_Frontmatter_Exception $exception) {
            self::assertStringContainsString('featuredImage', $exception->getMessage());
        }

        $attachment_queries = array_values(
            array_filter(
                $calls,
                static fn (array $args): bool => ($args['post_type'] ?? '') === 'attachment'
            )
        );

        self::assertCount(1, $attachment_queries);
        self::assertSame('image', $attachment_queries[0]['post_mime_type'] ?? null);
    }
}
