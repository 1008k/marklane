<?php

final class AdminPageAuthorizationTest extends ImporterTestCase
{
    public function test_requested_attachment_requires_object_read_capability(): void
    {
        $GLOBALS['Marklane_test_capabilities']['read_post:501'] = false;
        $admin_page = new Marklane_Admin_Page($this->createImporter());
        $method = new ReflectionMethod($admin_page, 'get_requested_attachment');
        $method->setAccessible(true);

        $this->expectException(RuntimeException::class);
        $method->invoke($admin_page, 501);
    }

    public function test_import_request_converts_attachment_permission_failure_to_error_result(): void
    {
        $GLOBALS['Marklane_test_capabilities']['read_post:501'] = false;
        $admin_page = new Marklane_Admin_Page($this->createImporter());
        $method = new ReflectionMethod($admin_page, 'process_import_request');
        $method->setAccessible(true);
        $request = new Marklane_Admin_Request(
            array(
                'marklane_submit_import' => '1',
                'marklane_attachment_ids' => '501',
            ),
            array(),
            array('REQUEST_METHOD' => 'POST')
        );

        $result = $method->invoke($admin_page, $request);

        self::assertFalse($result['success']);
        self::assertSame('error', $result['action']);
        self::assertSame('You do not have permission to use this attachment.', $result['logs'][0]['message']);
    }
    public function test_truncated_upload_request_fails_before_importing_any_posts(): void
    {
        $page = new class($this->createImporter()) extends Marklane_Admin_Page {
            protected function get_max_file_uploads(): int
            {
                return 20;
            }
        };
        $method = new ReflectionMethod($page, 'process_import_request');
        $method->setAccessible(true);
        $request = new Marklane_Admin_Request(
            array('marklane_selected_upload_count' => '21'),
            array('marklane_markdown_file' => array(
                'name' => 'first.md',
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            )),
            array('REQUEST_METHOD' => 'POST')
        );

        $result = $method->invoke($page, $request);

        self::assertFalse($result['success']);
        self::assertSame('error', $result['action']);
        self::assertStringContainsString('You selected 21 files, but the server received only 1.', $result['logs'][0]['message']);
        self::assertStringContainsString('limit is currently 20', $result['logs'][0]['message']);
        self::assertStringContainsString('Reduce the selection', $result['logs'][0]['message']);
    }


    public function test_missing_media_library_selection_stops_before_import(): void
    {
        $page = new Marklane_Admin_Page($this->createImporter());
        $method = new ReflectionMethod($page, 'process_import_request');
        $method->setAccessible(true);
        $request = new Marklane_Admin_Request(
            array(
                'marklane_submit_import' => '1',
                'marklane_attachment_ids' => '501,999999',
            ),
            array(),
            array('REQUEST_METHOD' => 'POST')
        );

        $result = $method->invoke($page, $request);

        self::assertFalse($result['success']);
        self::assertSame('error', $result['action']);
        self::assertStringContainsString('Some selected Media Library files', $result['logs'][0]['message']);
    }

    public function test_failed_markdown_upload_is_preserved_for_per_file_error_report(): void
    {
        $page = new Marklane_Admin_Page($this->createImporter());
        $method = new ReflectionMethod($page, 'resolve_uploaded_files');
        $method->setAccessible(true);
        $failed = array('name' => 'failed.md', 'tmp_name' => '', 'error' => UPLOAD_ERR_PARTIAL);
        $files = $method->invoke($page, array($failed), array(), array());

        self::assertSame(array($failed), $files);
    }

}
