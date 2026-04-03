<?php

final class ImporterTest extends ImporterTestCase
{
    public function test_dry_run_matches_existing_post_by_language_and_lists_translation_targets(): void
    {
        $result = $this->createImporter()->process(
            array(
                'name' => 'sample-post.md',
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => true,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertTrue($result['success']);
        self::assertSame('update', $result['action']);
        self::assertSame(21, $result['post_id']);
        self::assertSame('ja', $result['preview']['lang']);
        self::assertSame(21, $result['preview']['translation_targets']['ja']['post_id']);
        self::assertSame('matched_current', $result['preview']['translation_targets']['ja']['status']);
        self::assertSame(31, $result['preview']['translation_targets']['en']['post_id']);
        self::assertSame('matched', $result['preview']['translation_targets']['en']['status']);
    }

    public function test_update_reuses_existing_markdown_attachment_when_filename_matches(): void
    {
        $result = $this->createImporter()->process(
            array(
                'name' => 'sample-post.md',
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => false,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertTrue($result['success']);
        self::assertSame('update', $result['action']);
        self::assertSame(501, $result['attachment_id']);
        self::assertStringContainsString('Sample Post', (string) file_get_contents($this->existingAttachmentPath));
    }

    public function test_update_reuses_existing_markdown_attachment_even_when_uploaded_filename_differs(): void
    {
        $renamedPath = tempnam(sys_get_temp_dir(), 'mui');
        file_put_contents($renamedPath, (string) file_get_contents($this->markdownPath));

        $result = $this->createImporter()->process(
            array(
                'name' => 'sample-post-renamed.md',
                'tmp_name' => $renamedPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => false,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertTrue($result['success']);
        self::assertSame('update', $result['action']);
        self::assertSame(501, $result['attachment_id']);
        self::assertStringContainsString('Sample Post', (string) file_get_contents($this->existingAttachmentPath));

        unlink($renamedPath);
    }

    public function test_create_reuses_matching_attachment_from_media_library(): void
    {
        $createPath = tempnam(sys_get_temp_dir(), 'mui');
        file_put_contents(
            $createPath,
            <<<MD
            ---
            title: New Garden Log
            slug: new-garden-log
            category:
              - plugin
            excerpt: Example excerpt
            postType: post
            ---
            # Fresh Entry
            Body
            MD
        );

        $existingLibraryPath = sys_get_temp_dir() . '/new-garden-log.md';
        file_put_contents($existingLibraryPath, file_get_contents($createPath));
        $GLOBALS['mui_test_posts'][601] = new WP_Post(601, 'new-garden-log', 'attachment', 'new-garden-log', 'inherit');
        $GLOBALS['mui_test_attachment_paths'][601] = $existingLibraryPath;

        $result = $this->createImporter()->process(
            array(
                'name' => 'new-garden-log.md',
                'tmp_name' => $createPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => false,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertTrue($result['success']);
        self::assertSame('create', $result['action']);
        self::assertSame(601, $result['attachment_id']);

        unlink($createPath);
        unlink($existingLibraryPath);
    }

    public function test_create_reuses_matching_attachment_even_when_library_filename_was_renamed(): void
    {
        $createPath = tempnam(sys_get_temp_dir(), 'mui');
        file_put_contents(
            $createPath,
            <<<MD
            ---
            title: New Garden Log
            slug: new-garden-log
            category:
              - plugin
            excerpt: Example excerpt
            postType: post
            ---
            # Fresh Entry
            Body
            MD
        );

        $existingLibraryPath = sys_get_temp_dir() . '/new-garden-log-1.md';
        file_put_contents($existingLibraryPath, (string) file_get_contents($createPath));
        $GLOBALS['mui_test_posts'][602] = new WP_Post(602, 'new-garden-log-1', 'attachment', 'new-garden-log-1', 'inherit');
        $GLOBALS['mui_test_attachment_paths'][602] = $existingLibraryPath;

        $result = $this->createImporter()->process(
            array(
                'name' => 'new-garden-log.md',
                'tmp_name' => $createPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => false,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertTrue($result['success']);
        self::assertSame('create', $result['action']);
        self::assertSame(602, $result['attachment_id']);

        unlink($createPath);
        unlink($existingLibraryPath);
    }
}
