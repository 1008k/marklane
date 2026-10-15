<?php

final class AuthorizationIntegrationTest extends ImporterTestCase
{
    public function test_dry_run_rejects_new_post_without_post_type_edit_capability(): void
    {
        file_put_contents(
            $this->markdownPath,
            "---\ntitle: Permission Test\nslug: permission-test\npostType: post\n---\nBody\n"
        );
        $GLOBALS['Marklane_test_capabilities']['edit_posts'] = false;

        $result = $this->createImporter()->process(
            array(
                'name' => 'permission-test.md',
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array('dry_run' => true)
        );

        self::assertFalse($result['success']);
        self::assertSame('error', $result['action']);
    }

    public function test_dry_run_rejects_publish_without_post_type_publish_capability(): void
    {
        file_put_contents(
            $this->markdownPath,
            "---\ntitle: Permission Test\nslug: permission-test\npostType: post\n---\nBody\n"
        );
        $GLOBALS['Marklane_test_capabilities']['publish_posts'] = false;

        $result = $this->createImporter()->process(
            array(
                'name' => 'permission-test.md',
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => true,
                'status_mode' => 'publish',
            )
        );

        self::assertFalse($result['success']);
        self::assertSame('error', $result['action']);
    }

    public function test_dry_run_rejects_existing_post_without_object_edit_capability(): void
    {
        $GLOBALS['Marklane_test_capabilities']['edit_post:21'] = false;

        $result = $this->createImporter()->process(
            array(
                'name' => 'sample-post.md',
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => true,
                'allow_update' => true,
            )
        );

        self::assertFalse($result['success']);
        self::assertSame('error', $result['action']);
        self::assertSame('Japanese Post', $GLOBALS['Marklane_test_posts'][21]->post_title);
    }

    public function test_dry_run_rejects_update_blocked_result_without_object_edit_capability(): void
    {
        $GLOBALS['Marklane_test_capabilities']['edit_post:21'] = false;

        $result = $this->createImporter()->process(
            array(
                'name' => 'sample-post.md',
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => true,
                'allow_update' => false,
            )
        );

        self::assertFalse($result['success']);
        self::assertSame('error', $result['action']);
        self::assertSame('You do not have permission to update this post.', $result['logs'][count($result['logs']) - 1]['message']);
    }

    public function test_no_change_result_requires_object_edit_capability(): void
    {
        $GLOBALS['Marklane_test_capabilities']['edit_post:21'] = false;
        $GLOBALS['Marklane_test_post_meta'][21]['_marklane_markdown_source_hash'] = hash(
            'sha256',
            (string) file_get_contents($this->markdownPath)
        );

        $result = $this->createImporter()->process(
            array(
                'name' => 'sample-post.md',
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => false,
                'allow_update' => true,
            )
        );

        self::assertFalse($result['success']);
        self::assertSame('error', $result['action']);
        self::assertSame('You do not have permission to update this post.', $result['logs'][count($result['logs']) - 1]['message']);
    }
}
