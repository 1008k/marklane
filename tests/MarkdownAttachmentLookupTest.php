<?php

final class MarkdownAttachmentLookupTest extends ImporterTestCase
{
    public function test_hash_meta_candidate_avoids_legacy_scan(): void
    {
        file_put_contents($this->existingAttachmentPath, (string) file_get_contents($this->markdownPath));
        $uploaded_hash = hash_file('sha256', $this->markdownPath);
        self::assertIsString($uploaded_hash);
        $GLOBALS['Marklane_test_post_meta'][501]['_marklane_markdown_file_hash'] = $uploaded_hash;
        $seen_args = array();
        $GLOBALS['Marklane_test_get_posts_override'] = static function (array $args) use (&$seen_args): array {
            $seen_args[] = $args;
            return array($GLOBALS['Marklane_test_posts'][501]);
        };

        try {
            $attachment_id = marklane_find_matching_markdown_attachment(
                array(
                    'name' => 'sample-post.md',
                    'tmp_name' => $this->markdownPath,
                )
            );

            self::assertSame(501, $attachment_id);
            self::assertCount(1, $seen_args);
            self::assertSame(5, $seen_args[0]['posts_per_page']);
            self::assertSame('_marklane_markdown_file_hash', $seen_args[0]['meta_key']);
            self::assertSame($uploaded_hash, $seen_args[0]['meta_value']);
        } finally {
            unset($GLOBALS['Marklane_test_get_posts_override']);
        }
    }

    public function test_legacy_scan_is_bounded_filterable_and_backfills_hash(): void
    {
        file_put_contents($this->existingAttachmentPath, (string) file_get_contents($this->markdownPath));
        unset($GLOBALS['Marklane_test_post_meta'][501]['_marklane_markdown_file_hash']);
        $uploaded_hash = hash_file('sha256', $this->markdownPath);
        self::assertIsString($uploaded_hash);
        $seen_args = array();
        $GLOBALS['Marklane_test_get_posts_override'] = static function (array $args) use (&$seen_args): array {
            $seen_args[] = $args;
            return count($seen_args) === 1
                ? array()
                : array($GLOBALS['Marklane_test_posts'][501]);
        };
        add_filter(
            'marklane_markdown_attachment_legacy_scan_limit',
            static fn (int $limit): int => 17
        );

        try {
            $attachment_id = marklane_find_matching_markdown_attachment(
                array(
                    'name' => 'sample-post.md',
                    'tmp_name' => $this->markdownPath,
                )
            );

            self::assertSame(501, $attachment_id);
            self::assertCount(2, $seen_args);
            self::assertSame(17, $seen_args[1]['posts_per_page']);
            self::assertSame('_marklane_markdown_file_hash', $seen_args[1]['meta_query'][0]['key']);
            self::assertSame('NOT EXISTS', $seen_args[1]['meta_query'][0]['compare']);
            self::assertSame(
                $uploaded_hash,
                $GLOBALS['Marklane_test_post_meta'][501]['_marklane_markdown_file_hash'] ?? null
            );
        } finally {
            unset($GLOBALS['Marklane_test_get_posts_override']);
            remove_all_filters('marklane_markdown_attachment_legacy_scan_limit');
        }
    }

    public function test_zero_legacy_scan_limit_skips_legacy_query(): void
    {
        $seen_args = array();
        $GLOBALS['Marklane_test_get_posts_override'] = static function (array $args) use (&$seen_args): array {
            $seen_args[] = $args;
            return array();
        };
        add_filter(
            'marklane_markdown_attachment_legacy_scan_limit',
            static fn (int $limit): int => 0
        );

        try {
            $attachment_id = marklane_find_matching_markdown_attachment(
                array(
                    'name' => 'sample-post.md',
                    'tmp_name' => $this->markdownPath,
                )
            );

            self::assertSame(0, $attachment_id);
            self::assertCount(1, $seen_args);
            self::assertArrayHasKey('meta_key', $seen_args[0]);
        } finally {
            unset($GLOBALS['Marklane_test_get_posts_override']);
            remove_all_filters('marklane_markdown_attachment_legacy_scan_limit');
        }
    }

    public function test_default_lookup_skips_attachment_without_read_permission(): void
    {
        file_put_contents($this->existingAttachmentPath, (string) file_get_contents($this->markdownPath));
        $uploaded_hash = hash_file('sha256', $this->markdownPath);
        self::assertIsString($uploaded_hash);
        $GLOBALS['Marklane_test_post_meta'][501]['_marklane_markdown_file_hash'] = $uploaded_hash;
        $GLOBALS['Marklane_test_capabilities']['read_post:501'] = false;
        $GLOBALS['Marklane_test_get_posts_override'] = static fn (array $args): array => array($GLOBALS['Marklane_test_posts'][501]);
        add_filter(
            'marklane_markdown_attachment_legacy_scan_limit',
            static fn (int $limit): int => 0
        );

        try {
            self::assertSame(
                0,
                marklane_find_matching_markdown_attachment(
                    array(
                        'name' => 'sample-post.md',
                        'tmp_name' => $this->markdownPath,
                    )
                )
            );
        } finally {
            unset(
                $GLOBALS['Marklane_test_get_posts_override'],
                $GLOBALS['Marklane_test_capabilities']['read_post:501']
            );
            remove_all_filters('marklane_markdown_attachment_legacy_scan_limit');
        }
    }

    public function test_new_markdown_attachment_stores_file_hash_meta(): void
    {
        file_put_contents(
            $this->markdownPath,
            <<<'MD'
            ---
            title: Hash Meta
            slug: hash-meta-new
            category:
              - plugin
            postType: post
            ---
            # Hash Meta
            MD
        );

        $result = $this->createImporter()->process(
            array(
                'name' => 'hash-meta-new.md',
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
        self::assertGreaterThan(0, $result['attachment_id']);
        $attachment_id = (int) $result['attachment_id'];
        $attachment_path = (string) ($GLOBALS['Marklane_test_attachment_paths'][$attachment_id] ?? '');
        self::assertNotSame('', $attachment_path);
        self::assertSame(
            hash_file('sha256', $attachment_path),
            $GLOBALS['Marklane_test_post_meta'][$attachment_id]['_marklane_markdown_file_hash'] ?? null
        );

        if ($attachment_path !== '' && file_exists($attachment_path)) {
            unlink($attachment_path);
        }
    }
}
